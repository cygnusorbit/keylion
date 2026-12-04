<?php
/**
 * Tools: import stock keys, export licenses to CSV, issue keys for past orders.
 *
 * @package KeyLion
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_Tools {

	const MAX_IMPORT = 5000;

	public static function boot() {
		if ( ! is_admin() ) {
			return;
		}
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'messages' ) );
		foreach ( array( 'tools_preview', 'tools_import', 'tools_cancel', 'tools_export', 'tools_backfill' ) as $action ) {
			add_action( 'admin_post_keylion_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	public static function register_page( $pages ) {
		$pages['tools'] = array(
			'title' => __( 'Tools', 'keylion' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 60,
		);
		return $pages;
	}

	public static function messages( $m ) {
		$n                  = isset( $_GET['n'] ) ? (int) $_GET['n'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		/* translators: %d: number of keys. */
		$m['tools_imported'] = sprintf( _n( '%d key imported.', '%d keys imported.', $n, 'keylion' ), $n );
		/* translators: %d: number of orders. */
		$m['tools_backfill'] = sprintf( _n( '%d order checked and updated.', '%d orders checked and updated.', $n, 'keylion' ), $n );
		$m['tools_cancel']   = __( 'Import cancelled.', 'keylion' );
		return $m;
	}

	/** Products and tiers a key can be assigned to: id => label. */
	private static function targets() {
		$out = array();
		foreach ( KeyLion_Products::managed() as $row ) {
			$tiers = KeyLion_Products::tiers_of( $row['product_id'] );
			$list  = $tiers ? wp_list_pluck( $tiers, 'product_id' ) : array( $row['product_id'] );
			foreach ( $list as $id ) {
				$product = wc_get_product( $id );
				if ( $product ) {
					$out[ (int) $id ] = wp_strip_all_tags( $product->get_formatted_name() );
				}
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ page */

	public static function render_page() {
		$targets = self::targets();
		$token   = isset( $_GET['preview'] ) ? sanitize_key( wp_unslash( $_GET['preview'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$preview = $token ? get_transient( 'keylion_import_' . $token ) : false;

		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Import keys you already have', 'keylion' ) . '</h2>';
		if ( ! $targets ) {
			KeyLion_UI::empty_state( __( 'Add a product first.', 'keylion' ) );
		} else {
			echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			KeyLion_Admin::nonce_fields( 'tools_preview' );
			KeyLion_UI::select( 'target', '', $targets, __( 'Assign to', 'keylion' ), __( 'Imported keys are handed out one by one as orders come in.', 'keylion' ) );
			KeyLion_UI::textarea( 'keys', '', __( 'Keys, one per line', 'keylion' ), __( 'Or upload a .csv or .txt file below. For CSV the first column is the key.', 'keylion' ) );
			echo '<div class="kl-field"><input type="file" name="keys_file" accept=".csv,.txt,text/csv,text/plain" /></div>';
			echo '<button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Preview import', 'keylion' ) . '</button></form>';
		}
		echo '</div>';

		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Export', 'keylion' ) . '</h2>';
		echo '<p class="kl-muted">' . esc_html__( 'Downloads every license as a CSV, including the keys. Keep the file private.', 'keylion' ) . '</p>';
		echo '<a class="kl-btn" href="' . esc_url( KeyLion_Admin::action_url( 'tools_export' ) ) . '">' . esc_html__( 'Export licenses (CSV)', 'keylion' ) . '</a></div>';

		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Past orders', 'keylion' ) . '</h2>';
		echo '<p class="kl-muted">' . esc_html__( 'Issue keys for paid orders placed before KeyLion was set up. Orders that already have keys are skipped. Up to 100 orders per run.', 'keylion' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'tools_backfill' );
		echo '<button type="submit" class="kl-btn" data-kl-confirm="' . esc_attr__( 'Create keys for past paid orders? Customers are not emailed.', 'keylion' ) . '">' . esc_html__( 'Issue keys for past orders', 'keylion' ) . '</button></form></div>';

		if ( is_array( $preview ) ) {
			KeyLion_UI::modal_start( 'kl-import-preview', __( 'Review the import', 'keylion' ), true );
			echo '<table class="kl-table"><tbody>';
			echo '<tr><th>' . esc_html__( 'Assign to', 'keylion' ) . '</th><td>' . esc_html( isset( $targets[ $preview['target'] ] ) ? $targets[ $preview['target'] ] : '#' . $preview['target'] ) . '</td></tr>';
			echo '<tr><th>' . esc_html__( 'Ready to import', 'keylion' ) . '</th><td><strong>' . (int) count( $preview['keys'] ) . '</strong></td></tr>';
			echo '<tr><th>' . esc_html__( 'Skipped (already exist)', 'keylion' ) . '</th><td>' . (int) $preview['dupes'] . '</td></tr>';
			echo '<tr><th>' . esc_html__( 'Skipped (invalid)', 'keylion' ) . '</th><td>' . (int) $preview['invalid'] . '</td></tr></tbody></table>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			KeyLion_Admin::nonce_fields( 'tools_import' );
			echo '<input type="hidden" name="preview" value="' . esc_attr( $token ) . '" /><div class="kl-modal__actions">';
			if ( $preview['keys'] ) {
				echo '<button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Import', 'keylion' ) . '</button>';
			}
			echo '<a class="kl-btn" href="' . esc_url( KeyLion_Admin::action_url( 'tools_cancel', array( 'preview' => $token ) ) ) . '">' . esc_html__( 'Cancel', 'keylion' ) . '</a></div></form>';
			KeyLion_UI::modal_end();
		}
	}

	/* -------------------------------------------------------------- handlers */

	public static function handle_tools_preview() {
		KeyLion_Admin::verify( 'tools_preview' );
		$target = isset( $_POST['target'] ) ? (int) $_POST['target'] : 0;
		if ( ! $target || ! wc_get_product( $target ) ) {
			KeyLion_Admin::redirect( 'tools', array( 'kl_error' => __( 'Choose a product to assign the keys to.', 'keylion' ) ) );
		}
		$text = isset( $_POST['keys'] ) ? sanitize_textarea_field( wp_unslash( $_POST['keys'] ) ) : '';
		if ( ! empty( $_FILES['keys_file']['tmp_name'] ) && is_uploaded_file( $_FILES['keys_file']['tmp_name'] ) && (int) $_FILES['keys_file']['size'] < 2 * MB_IN_BYTES ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$text .= "\n" . sanitize_textarea_field( (string) file_get_contents( $_FILES['keys_file']['tmp_name'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.Security.ValidatedSanitizedInput
		}
		$keys    = array();
		$seen    = array();
		$dupes   = 0;
		$invalid = 0;
		$allow   = KeyLion_Settings::on( 'allow_duplicates' );
		foreach ( preg_split( '/\r\n|\r|\n/', preg_replace( '/^\xEF\xBB\xBF/', '', $text ) ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$cols = str_getcsv( $line );
			$key  = trim( (string) $cols[0] );
			if ( strlen( $key ) < 4 || strlen( $key ) > 190 || preg_match( '/\s/', $key ) ) {
				++$invalid;
				continue;
			}
			if ( isset( $seen[ $key ] ) || ( ! $allow && KeyLion_Licenses::find_by_key( $key ) ) ) {
				++$dupes;
				continue;
			}
			$seen[ $key ] = true;
			$keys[]       = $key;
			if ( count( $keys ) >= self::MAX_IMPORT ) {
				break;
			}
		}
		$token = strtolower( wp_generate_password( 20, false, false ) );
		set_transient( 'keylion_import_' . $token, array( 'target' => $target, 'keys' => $keys, 'dupes' => $dupes, 'invalid' => $invalid ), HOUR_IN_SECONDS );
		KeyLion_Admin::redirect( 'tools', array( 'preview' => $token ) );
	}

	public static function handle_tools_import() {
		KeyLion_Admin::verify( 'tools_import' );
		$token   = isset( $_POST['preview'] ) ? sanitize_key( wp_unslash( $_POST['preview'] ) ) : '';
		$preview = get_transient( 'keylion_import_' . $token );
		delete_transient( 'keylion_import_' . $token );
		if ( ! is_array( $preview ) ) {
			KeyLion_Admin::redirect( 'tools', array( 'kl_error' => __( 'That import expired. Please start again.', 'keylion' ) ) );
		}
		$count = 0;
		foreach ( $preview['keys'] as $key ) {
			$id = KeyLion_Licenses::create(
				array(
					'key'        => $key,
					'type'       => 'stock',
					'product_id' => (int) $preview['target'],
					'status'     => 'inactive',
				)
			);
			if ( $id && ! is_wp_error( $id ) ) {
				++$count;
			}
		}
		KeyLion_Logger::log( 'info', 'activity', 'Keys imported', array( 'count' => $count, 'product' => (int) $preview['target'] ) );
		KeyLion_Admin::redirect( 'tools', array( 'kl_notice' => 'tools_imported', 'n' => $count ) );
	}

	public static function handle_tools_cancel() {
		KeyLion_Admin::verify( 'tools_cancel' );
		delete_transient( 'keylion_import_' . ( isset( $_GET['preview'] ) ? sanitize_key( wp_unslash( $_GET['preview'] ) ) : '' ) );
		KeyLion_Admin::redirect( 'tools', array( 'kl_notice' => 'tools_cancel' ) );
	}

	/** Stop spreadsheets running a cell as a formula. */
	private static function cell( $value ) {
		$value = (string) $value;
		return ( '' !== $value && false !== strpos( '=+-@', $value[0] ) ) ? "'" . $value : $value;
	}

	public static function handle_tools_export() {
		KeyLion_Admin::verify( 'tools_export' );
		global $wpdb;
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="keylion-licenses-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, array( 'key', 'status', 'type', 'product_id', 'variation_id', 'order_id', 'email', 'activation_limit', 'sites_used', 'expires_at_utc', 'created_at_utc' ) );
		$last = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'licenses' ) . ' WHERE id > %d ORDER BY id ASC LIMIT 500', $last ), ARRAY_A ); // phpcs:ignore WordPress.DB
			foreach ( (array) $rows as $row ) {
				$last = (int) $row['id'];
				fputcsv(
					$out,
					array(
						self::cell( KeyLion_Licenses::key_of( $row ) ),
						KeyLion_Licenses::effective_status( $row ),
						$row['type'],
						$row['product_id'],
						$row['variation_id'],
						$row['order_id'],
						self::cell( $row['email'] ),
						$row['activation_limit'],
						KeyLion_Licenses::slots_used( $row['id'] ),
						$row['expires_at'],
						$row['created_at'],
					)
				);
			}
		} while ( $rows && count( $rows ) === 500 );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	public static function handle_tools_backfill() {
		KeyLion_Admin::verify( 'tools_backfill' );
		$orders = wc_get_orders(
			array(
				'status'  => array( 'processing', 'completed' ),
				'limit'   => 100,
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'objects',
			)
		);
		$n = 0;
		foreach ( $orders as $order ) {
			if ( KeyLion_Licenses::for_order( $order->get_id() ) ) {
				continue;
			}
			KeyLion_Orders::issue_for_order( $order );
			++$n;
		}
		KeyLion_Logger::log( 'info', 'activity', 'Past orders processed', array( 'count' => $n ) );
		KeyLion_Admin::redirect( 'tools', array( 'kl_notice' => 'tools_backfill', 'n' => $n ) );
	}
}
