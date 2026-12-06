<?php
/**
 * Orders: issue keys when an order is paid, void them on refund or cancel, and show them to the customer.
 *
 * Issuing is idempotent. Every key is claimed with a unique (order item, sequence) pair, so running this
 * twice, or two requests at once, can never give an order line a duplicate key or leave it without one.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Orders {

	public static function boot() {
		// Priority 5 runs before WooCommerce sends its emails (priority 10), so the keys exist when the email is built.
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'on_paid' ), 5, 2 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'on_paid' ), 5, 2 );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'on_refunded' ), 10, 2 );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'on_cancelled' ), 10, 2 );
		add_action( 'woocommerce_order_status_failed', array( __CLASS__, 'on_cancelled' ), 10, 2 );
		add_action( 'woocommerce_order_partially_refunded', array( __CLASS__, 'on_partial_refund' ), 10, 2 );

		add_action( 'woocommerce_email_before_order_table', array( __CLASS__, 'email_before' ), 10, 4 );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'email_after' ), 10, 4 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'render_thankyou' ), 5 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'render_order_details' ) );
	}

	/* ------------------------------------------------------------- issuing */

	public static function on_paid( $order_id, $order = null ) {
		$order = $order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$status   = $order->get_status();
		$delivery = KeyLion_Settings::get( 'delivery_status', 'completed' );
		if ( 'completed' === $delivery && 'completed' !== $status ) {
			return;
		}
		self::issue_for_order( $order );
	}

	/**
	 * Make sure every licensed line of the order has its keys.
	 *
	 * @param WC_Order $order Order.
	 * @return int[] Ids of licenses created by this call.
	 */
	public static function issue_for_order( $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}
		if ( ! $order || ! in_array( $order->get_status(), array( 'processing', 'completed' ), true ) ) {
			return array();
		}

		self::reenable_for_order( $order );

		$created = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			// Add-ons can claim a line, for example a renewal that extends an existing key.
			if ( apply_filters( 'keylion_skip_issue_line', false, $item, $order ) ) {
				continue;
			}
			$product_id   = (int) $item->get_product_id();
			$variation_id = (int) $item->get_variation_id();
			$product_id   = KeyLion_Products::original_id( $product_id );
			$variation_id = KeyLion_Products::original_id( $variation_id );
			$lookup_id    = $variation_id ? $variation_id : $product_id;
			$settings     = KeyLion_Products::get_settings( $lookup_id );
			if ( empty( $settings['enabled'] ) ) {
				continue;
			}
			$total = max( 1, (int) $item->get_quantity() ) * max( 1, (int) $settings['keys_per_purchase'] );
			for ( $seq = 1; $seq <= $total; $seq++ ) {
				$id = self::issue_one( $order, (int) $item_id, $seq, $product_id, $variation_id, $settings );
				if ( $id > 0 ) {
					$created[] = $id;
				}
			}
		}

		if ( $created ) {
			if ( KeyLion_Settings::on( 'order_notes' ) ) {
				$order->add_order_note( self::note_text( $created ) );
			}
			KeyLion_Logger::log( 'info', 'order', sprintf( 'Issued %d key(s) for order %s', count( $created ), $order->get_order_number() ), array( 'order' => $order->get_id() ) );
			do_action( 'keylion_order_licenses_issued', $order, $created );
		}
		return $created;
	}

	private static function note_text( $ids ) {
		$lines = array( __( 'KeyLion issued license keys:', 'keylion' ) );
		foreach ( $ids as $id ) {
			$row = KeyLion_Licenses::get( $id );
			if ( $row ) {
				$lines[] = KeyLion_Licenses::key_of( $row );
			}
		}
		return implode( "\n", $lines );
	}

	/** Create (or find) the key for one order line and sequence number. Returns the new id, or 0 when it already exists. */
	private static function issue_one( $order, $item_id, $seq, $product_id, $variation_id, $settings ) {
		global $wpdb;
		$exists = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . KeyLion_DB::t( 'licenses' ) . ' WHERE order_item_id = %d AND seq = %d', $item_id, $seq ) ); // phpcs:ignore WordPress.DB
		if ( $exists ) {
			return 0;
		}
		$email = $order->get_billing_email();
		$base  = array(
			'order_id'         => $order->get_id(),
			'order_item_id'    => $item_id,
			'seq'              => $seq,
			'product_id'       => $product_id,
			'variation_id'     => $variation_id,
			'customer_id'      => $order->get_customer_id(),
			'email'            => $email,
			'activation_limit' => (int) $settings['activation_limit'],
			'expires_at'       => KeyLion_Licenses::expiry_for( $settings ),
			'settings'         => $settings,
		);

		if ( in_array( $settings['key_source'], array( 'stock', 'both' ), true ) ) {
			$claimed = self::claim_stock( $base );
			if ( $claimed ) {
				return $claimed;
			}
			if ( 'stock' === $settings['key_source'] ) {
				KeyLion_Logger::log( 'error', 'order', 'Out of imported keys', array( 'product' => $product_id, 'order' => $order->get_id() ) );
				do_action( 'keylion_out_of_stock', $product_id, $order );
				return 0;
			}
		}

		$base['format'] = KeyLion_Generators::format_for( $settings['generator_id'] );
		$id             = KeyLion_Licenses::create( $base );
		if ( is_wp_error( $id ) ) {
			KeyLion_Logger::log( 'error', 'order', 'Could not issue a key: ' . $id->get_error_message(), array( 'order' => $order->get_id() ) );
			return 0;
		}
		return (int) $id;
	}

	/** Take one imported key for this product. The unique (order item, seq) pair makes the claim atomic. */
	private static function claim_stock( $base ) {
		global $wpdb;
		$table = KeyLion_DB::t( 'licenses' );
		$ids   = array_filter( array( (int) $base['variation_id'], (int) $base['product_id'] ) );
		foreach ( $ids as $product_key ) {
			$wpdb->suppress_errors( true );
			$updated = $wpdb->query( // phpcs:ignore WordPress.DB
				$wpdb->prepare(
					"UPDATE {$table} SET type = 'single', order_id = %d, order_item_id = %d, seq = %d, customer_id = %d, email = %s, activation_limit = %d, expires_at = %s, settings = %s, status = 'inactive', updated_at = %s WHERE type = 'stock' AND product_id = %d AND order_item_id IS NULL ORDER BY id ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL
					$base['order_id'],
					$base['order_item_id'],
					$base['seq'],
					$base['customer_id'],
					$base['email'],
					$base['activation_limit'],
					$base['expires_at'],
					wp_json_encode( $base['settings'] ),
					KeyLion_DB::now(),
					$product_key
				)
			);
			$wpdb->suppress_errors( false );
			if ( 1 === (int) $updated ) {
				$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE order_item_id = %d AND seq = %d", $base['order_item_id'], $base['seq'] ) ); // phpcs:ignore WordPress.DB
				if ( $id ) {
					KeyLion_Logger::log( 'info', 'activity', 'Imported key assigned', array( 'order' => $base['order_id'] ), $id );
					return $id;
				}
			}
		}
		return 0;
	}

	/* ------------------------------------------------------------- revoking */

	private static function mark_disabled( $row, $reason ) {
		$settings                    = (array) json_decode( (string) $row['settings'], true );
		$settings['_disabled_reason'] = $reason;
		KeyLion_Licenses::update( $row['id'], array( 'settings' => wp_json_encode( $settings ) ) );
		KeyLion_Licenses::set_status( $row['id'], 'disabled', $reason );
	}

	public static function on_refunded( $order_id, $order = null ) {
		if ( ! KeyLion_Settings::on( 'revoke_refund' ) ) {
			return;
		}
		foreach ( KeyLion_Licenses::for_order( $order_id ) as $row ) {
			if ( 'disabled' !== $row['status'] ) {
				self::mark_disabled( $row, 'order' );
			}
		}
	}

	public static function on_cancelled( $order_id, $order = null ) {
		if ( ! KeyLion_Settings::on( 'revoke_cancel' ) ) {
			return;
		}
		foreach ( KeyLion_Licenses::for_order( $order_id ) as $row ) {
			if ( 'disabled' !== $row['status'] ) {
				self::mark_disabled( $row, 'order' );
			}
		}
	}

	/** A refund of some lines: void the newest keys of each refunded line, one per refunded unit. */
	public static function on_partial_refund( $order_id, $refund_id ) {
		if ( ! KeyLion_Settings::on( 'revoke_partial' ) ) {
			return;
		}
		$refund = wc_get_order( $refund_id );
		if ( ! $refund ) {
			return;
		}
		$all = KeyLion_Licenses::for_order( $order_id );
		foreach ( $refund->get_items() as $refund_item ) {
			$item_id = (int) $refund_item->get_meta( '_refunded_item_id' );
			$qty     = abs( (int) $refund_item->get_quantity() );
			if ( ! $item_id || $qty < 1 ) {
				continue;
			}
			$lines = array_filter(
				$all,
				static function ( $row ) use ( $item_id ) {
					return (int) $row['order_item_id'] === $item_id && 'disabled' !== $row['status'];
				}
			);
			usort(
				$lines,
				static function ( $a, $b ) {
					return (int) $b['seq'] <=> (int) $a['seq'];
				}
			);
			$settings = ! empty( $lines ) ? (array) json_decode( (string) $lines[0]['settings'], true ) : array();
			$per      = isset( $settings['keys_per_purchase'] ) ? max( 1, (int) $settings['keys_per_purchase'] ) : 1;
			foreach ( array_slice( $lines, 0, $qty * $per ) as $row ) {
				self::mark_disabled( $row, 'order' );
			}
		}
	}

	/** An order that was cancelled or refunded and then paid again gets its keys back (only keys we voided). */
	private static function reenable_for_order( $order ) {
		foreach ( KeyLion_Licenses::for_order( $order->get_id() ) as $row ) {
			if ( 'disabled' !== $row['status'] ) {
				continue;
			}
			$settings = (array) json_decode( (string) $row['settings'], true );
			if ( isset( $settings['_disabled_reason'] ) && 'order' === $settings['_disabled_reason'] ) {
				unset( $settings['_disabled_reason'] );
				KeyLion_Licenses::update( $row['id'], array( 'settings' => wp_json_encode( $settings ) ) );
				KeyLion_Licenses::set_status( $row['id'], 'inactive', 'order paid again' );
			}
		}
	}

	/* -------------------------------------------------------- showing keys */

	/** Name of the product a license belongs to, for lists. */
	public static function line_name( $row ) {
		$id      = $row['variation_id'] ? $row['variation_id'] : $row['product_id'];
		$product = $id ? wc_get_product( $id ) : false;
		return $product ? wp_strip_all_tags( $product->get_name() ) : '';
	}

	/**
	 * Print the keys of an order. Used by emails, the thank-you page and order details.
	 *
	 * @param WC_Order $order      Order.
	 * @param bool     $plain_text Plain text (email) or HTML.
	 */
	public static function render_keys( $order, $plain_text = false ) {
		$rows = KeyLion_Licenses::for_order( $order->get_id() );
		if ( ! $rows ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html( strtoupper( __( 'Your license keys', 'keylion' ) ) ) . "\n\n";
			foreach ( $rows as $row ) {
				$expires = $row['expires_at'] ? get_date_from_gmt( $row['expires_at'], get_option( 'date_format' ) ) : __( 'Lifetime', 'keylion' );
				echo esc_html( self::line_name( $row ) . ': ' . KeyLion_Licenses::key_of( $row ) . ' (' . $expires . ')' ) . "\n";
			}
			echo "\n";
			return;
		}
		echo '<div class="kl-account" style="margin:0 0 24px;"><h2 style="margin:0 0 8px;font-size:18px;">' . esc_html__( 'Your license keys', 'keylion' ) . '</h2>';
		echo '<table cellspacing="0" cellpadding="6" style="width:100%;border:1px solid #e7e2d8;border-collapse:collapse;" border="1"><tbody>';
		foreach ( $rows as $row ) {
			$expires = $row['expires_at'] ? get_date_from_gmt( $row['expires_at'], get_option( 'date_format' ) ) : __( 'Lifetime', 'keylion' );
			echo '<tr><td style="text-align:left;">' . esc_html( self::line_name( $row ) ) . '</td>';
			echo '<td style="text-align:left;"><code style="font-family:monospace;font-size:14px;">' . esc_html( KeyLion_Licenses::key_of( $row ) ) . '</code></td>';
			echo '<td style="text-align:left;">' . esc_html( $expires ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function email_wants_keys( $email, $sent_to_admin ) {
		if ( $sent_to_admin || ! is_object( $email ) ) {
			return false;
		}
		return in_array( $email->id, array( 'customer_completed_order', 'customer_processing_order', 'customer_invoice', 'customer_on_hold_order' ), true );
	}

	public static function email_before( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( 'before' === KeyLion_Settings::get( 'email_position', 'before' ) && self::email_wants_keys( $email, $sent_to_admin ) ) {
			self::render_keys( $order, $plain_text );
		}
	}

	public static function email_after( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( 'after' === KeyLion_Settings::get( 'email_position', 'before' ) && self::email_wants_keys( $email, $sent_to_admin ) ) {
			self::render_keys( $order, $plain_text );
		}
	}

	public static function render_thankyou( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order && KeyLion_Licenses::for_order( $order->get_id() ) ) {
			self::render_keys( $order );
		}
	}

	public static function render_order_details( $order ) {
		if ( $order && KeyLion_Licenses::for_order( $order->get_id() ) && ! did_action( 'woocommerce_thankyou' ) ) {
			self::render_keys( $order );
		}
	}
}
