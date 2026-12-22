<?php
/**
 * KeyLion products: license settings stored by product (or variation) id, kept in step with WooCommerce.
 *
 * The WooCommerce product stays the source of truth for price, tax, checkout and orders. KeyLion keeps
 * the license settings in its own table and listens to WooCommerce hooks so edits made on either side agree.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Products {

	public static function boot() {
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'on_variation_saved' ), 20, 2 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_post_deleted' ) );
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'filter_purchasable' ), 20, 2 );
		add_filter( 'keylion_health_checks', array( __CLASS__, 'health_check' ) );
		if ( is_admin() && KeyLion_Plugin::load_class( 'KeyLion_Products_Admin' ) ) {
			KeyLion_Products_Admin::boot();
		}
	}

	/** Defaults for a product. "inherit" means use the store-wide setting. */
	public static function defaults() {
		return array(
			'enabled'                => 1,
			'key_source'             => 'generate',
			'generator_id'           => 0,
			'keys_per_purchase'      => 1,
			'activation_limit'       => 1,
			'staging'                => 'inherit',
			'length_type'            => 'period',
			'length_value'           => 1,
			'length_unit'            => 'year',
			'length_date'            => '',
			'grace_days'             => '',
			'downloads_after_expiry' => 'inherit',
			'software_type'          => 'plugin',
			'software_slug'          => '',
			'requires_wp'            => '',
			'requires_php'           => '',
			'tested_wp'              => '',
			'covers'                 => array(),
		);
	}

	public static function sanitize_settings( $raw ) {
		$d   = self::defaults();
		$raw = is_array( $raw ) ? $raw : array();
		$in  = static function ( $value, $allowed, $fallback ) {
			return in_array( $value, $allowed, true ) ? $value : $fallback;
		};
		$get = static function ( $key ) use ( $raw, $d ) {
			return isset( $raw[ $key ] ) ? $raw[ $key ] : $d[ $key ];
		};
		$covers = array();
		if ( isset( $raw['covers'] ) && is_array( $raw['covers'] ) ) {
			foreach ( $raw['covers'] as $product_id => $on ) {
				if ( ! empty( $on ) && absint( $product_id ) ) {
					$covers[] = absint( $product_id );
				}
			}
		}
		$date = (string) $get( 'length_date' );
		return array(
			'enabled'                => isset( $raw['enabled'] ) ? ( empty( $raw['enabled'] ) ? 0 : 1 ) : $d['enabled'],
			'key_source'             => $in( $get( 'key_source' ), array( 'generate', 'stock', 'both' ), 'generate' ),
			'generator_id'           => absint( $get( 'generator_id' ) ),
			'keys_per_purchase'      => min( 100, max( 1, (int) $get( 'keys_per_purchase' ) ) ),
			'activation_limit'       => min( 100000, max( 0, (int) $get( 'activation_limit' ) ) ),
			'staging'                => $in( $get( 'staging' ), array( 'inherit', 'yes', 'no' ), 'inherit' ),
			'length_type'            => $in( $get( 'length_type' ), array( 'period', 'lifetime', 'date' ), 'period' ),
			'length_value'           => min( 999, max( 1, (int) $get( 'length_value' ) ) ),
			'length_unit'            => $in( $get( 'length_unit' ), array( 'day', 'week', 'month', 'year' ), 'year' ),
			'length_date'            => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '',
			'grace_days'             => '' === (string) $get( 'grace_days' ) ? '' : min( 365, max( 0, (int) $get( 'grace_days' ) ) ),
			'downloads_after_expiry' => $in( $get( 'downloads_after_expiry' ), array( 'inherit', 'yes', 'no' ), 'inherit' ),
			'software_type'          => $in( $get( 'software_type' ), array( 'plugin', 'theme', 'other' ), 'plugin' ),
			'software_slug'          => substr( preg_replace( '/[^A-Za-z0-9_\/\.\-]/', '', (string) $get( 'software_slug' ) ), 0, 120 ),
			'requires_wp'            => preg_replace( '/[^0-9.]/', '', (string) $get( 'requires_wp' ) ),
			'requires_php'           => preg_replace( '/[^0-9.]/', '', (string) $get( 'requires_php' ) ),
			'tested_wp'              => preg_replace( '/[^0-9.]/', '', (string) $get( 'tested_wp' ) ),
			'covers'                 => $covers,
		);
	}

	/* ------------------------------------------------------------------ rows */

	public static function row( $product_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'products' ) . ' WHERE product_id = %d', (int) $product_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $row ? $row : null;
	}

	private static function parent_of( $product_id ) {
		$product = wc_get_product( $product_id );
		return ( $product && $product->is_type( 'variation' ) ) ? (int) $product->get_parent_id() : 0;
	}

	/**
	 * The original-language ID of a product or variation. With WPML a translation has its own ID, but
	 * license settings and keys belong to the original. Without WPML the ID is returned unchanged.
	 */
	public static function original_id( $product_id ) {
		$product_id = (int) $product_id;
		if ( ! $product_id || ! has_filter( 'wpml_object_id' ) ) {
			return $product_id;
		}
		$type    = get_post_type( $product_id );
		$default = apply_filters( 'wpml_default_language', null );
		if ( ! $type || ! $default ) {
			return $product_id;
		}
		$original = apply_filters( 'wpml_object_id', $product_id, $type, true, $default );
		return $original ? (int) $original : $product_id;
	}

	/**
	 * Effective settings for a product or variation. A variation falls back to its parent's settings.
	 * A product KeyLion does not manage comes back with enabled = 0.
	 */
	public static function get_settings( $product_id ) {
		$product_id = self::original_id( $product_id );
		$row        = self::row( $product_id );
		$parent     = $row ? (int) $row['parent_id'] : self::parent_of( $product_id );
		$base       = self::defaults();
		$found      = false;

		if ( $parent ) {
			$prow = self::row( $parent );
			if ( $prow && 'archived' !== $prow['status'] ) {
				$found = true;
				$base  = array_merge( $base, (array) json_decode( (string) $prow['settings'], true ) );
			}
		}
		if ( $row ) {
			$found = true;
			$base  = array_merge( $base, (array) json_decode( (string) $row['settings'], true ) );
		}
		// Covered add-ons are set on the product only; a tier has no field for them.
		if ( $parent && ! empty( $prow ) && 'archived' !== $prow['status'] ) {
			$saved          = (array) json_decode( (string) $prow['settings'], true );
			$base['covers'] = isset( $saved['covers'] ) ? (array) $saved['covers'] : array();
		}
		if ( ! $found ) {
			$base['enabled'] = 0;
		}
		return $base;
	}

	public static function is_licensed( $product_id ) {
		$settings = self::get_settings( $product_id );
		return ! empty( $settings['enabled'] );
	}

	public static function save_settings( $product_id, $settings, $parent_id = 0, $status = 'active' ) {
		global $wpdb;
		$table = KeyLion_DB::t( 'products' );
		$data  = array(
			'parent_id'  => (int) $parent_id,
			'settings'   => wp_json_encode( $settings ),
			'status'     => $status,
			'updated_at' => KeyLion_DB::now(),
		);
		if ( self::row( $product_id ) ) {
			$wpdb->update( $table, $data, array( 'product_id' => (int) $product_id ) ); // phpcs:ignore WordPress.DB
		} else {
			$data['product_id'] = (int) $product_id;
			$wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB
		}
	}

	public static function set_status( $product_id, $status ) {
		global $wpdb;
		$wpdb->update( KeyLion_DB::t( 'products' ), array( 'status' => $status, 'updated_at' => KeyLion_DB::now() ), array( 'product_id' => (int) $product_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Parent rows (products the owner manages in KeyLion). */
	public static function managed() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . KeyLion_DB::t( 'products' ) . " WHERE parent_id = 0 AND status <> 'archived' ORDER BY updated_at DESC", ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/** Variation rows of a parent. */
	public static function tiers_of( $parent_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'products' ) . ' WHERE parent_id = %d', (int) $parent_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	/** Variations that exist in WooCommerce but have no license settings yet. */
	public static function tiers_needing_settings() {
		$missing = array();
		foreach ( self::managed() as $row ) {
			$product = wc_get_product( $row['product_id'] );
			if ( ! $product || ! $product->is_type( 'variable' ) ) {
				continue;
			}
			foreach ( $product->get_children() as $vid ) {
				$vrow = self::row( $vid );
				if ( ! $vrow || 'needs_settings' === $vrow['status'] ) {
					$missing[] = (int) $vid;
				}
			}
		}
		return $missing;
	}

	/* ------------------------------------------------------------ WC hooks */

	/** A variation was added or changed in WooCommerce. New ones wait for license settings. */
	public static function on_variation_saved( $variation_id, $index = 0 ) {
		$variation_id = (int) $variation_id;
		$parent       = self::parent_of( $variation_id );
		$prow         = $parent ? self::row( $parent ) : null;
		if ( ! $prow || 'archived' === $prow['status'] ) {
			return;
		}
		$settings = (array) json_decode( (string) $prow['settings'], true );
		if ( empty( $settings['enabled'] ) ) {
			return;
		}
		if ( ! self::row( $variation_id ) ) {
			self::save_settings( $variation_id, array(), $parent, 'needs_settings' );
			KeyLion_Logger::log( 'warning', 'activity', 'New tier needs license settings', array( 'variation' => $variation_id ) );
		}
	}

	/** A product or variation was deleted: keep its row (archived) so sold keys keep their saved settings. */
	public static function on_post_deleted( $post_id ) {
		$type = get_post_type( $post_id );
		if ( 'product' !== $type && 'product_variation' !== $type ) {
			return;
		}
		if ( self::row( $post_id ) ) {
			self::set_status( $post_id, 'archived' );
		}
	}

	/** Do not sell a tier until it has license settings, so no order ships without a key. */
	public static function filter_purchasable( $purchasable, $product ) {
		if ( ! $purchasable || ! is_object( $product ) || ! $product->is_type( 'variation' ) ) {
			return $purchasable;
		}
		$prow = self::row( self::original_id( $product->get_parent_id() ) );
		if ( ! $prow || 'archived' === $prow['status'] ) {
			return $purchasable;
		}
		$parent_settings = (array) json_decode( (string) $prow['settings'], true );
		if ( empty( $parent_settings['enabled'] ) ) {
			return $purchasable;
		}
		$row = self::row( self::original_id( $product->get_id() ) );
		if ( ! $row || in_array( $row['status'], array( 'needs_settings', 'archived' ), true ) ) {
			return false;
		}
		return $purchasable;
	}

	public static function health_check( $checks ) {
		$missing = self::tiers_needing_settings();
		if ( $missing ) {
			$checks[] = array(
				'ok'    => false,
				'label' => sprintf(
					/* translators: %d: number of tiers */
					_n( '%d tier has no license settings and cannot be sold', '%d tiers have no license settings and cannot be sold', count( $missing ), 'keylion' ),
					count( $missing )
				),
				'help'  => __( 'Open the product in KeyLion and save it.', 'keylion' ),
			);
		}
		return $checks;
	}
}
