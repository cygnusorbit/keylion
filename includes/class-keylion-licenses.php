<?php
/**
 * License service: issue, look up, validate, activate, deactivate.
 * Every other module (orders, REST, account, admin) goes through this class.
 *
 * Statuses: inactive (never activated), active (on at least one site), expired, disabled.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Licenses {

	public static function boot() {
		add_action( 'keylion_daily', array( __CLASS__, 'sync_expired' ) );
		if ( is_admin() && KeyLion_Plugin::load_class( 'KeyLion_Licenses_Admin' ) ) {
			KeyLion_Licenses_Admin::boot();
		}
	}

	/* ---------------------------------------------------------------- helpers */

	/** Run a callback while holding a database lock, so two requests cannot race. */
	private static function with_lock( $name, $callback ) {
		global $wpdb;
		$lock = 'keylion_' . substr( md5( $name ), 0, 24 );
		$got  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ); // phpcs:ignore WordPress.DB
		try {
			return call_user_func( $callback );
		} finally {
			if ( $got ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB
			}
		}
	}

	/** A site address reduced to host, port and path so http, https, www and a trailing slash do not matter. */
	public static function normalize_url( $url ) {
		$url = strtolower( trim( (string) $url ) );
		if ( '' === $url ) {
			return '';
		}
		if ( false === strpos( $url, '://' ) ) {
			$url = 'http://' . $url;
		}
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return '';
		}
		$host = preg_replace( '/^www\./', '', $parts['host'] );
		$port = ( isset( $parts['port'] ) && ! in_array( (int) $parts['port'], array( 80, 443 ), true ) ) ? ':' . (int) $parts['port'] : '';
		$path = isset( $parts['path'] ) ? rtrim( $parts['path'], '/' ) : '';
		return substr( $host . $port . $path, 0, 190 );
	}

	/** True for local, development and staging addresses. */
	public static function is_staging_url( $normalized ) {
		$host = strtolower( preg_replace( '/:\d+$/', '', explode( '/', (string) $normalized )[0] ) );
		if ( '' === $host ) {
			return false;
		}
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return true;
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) && ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return true;
		}
		$suffixes = apply_filters(
			'keylion_staging_suffixes',
			array( '.local', '.localhost', '.test', '.example', '.invalid', '.dev.cc', '.tempurl.host', '.instawp.xyz', '.kinsta.cloud', '.cloudwaysapps.com', '.flywheelsites.com', '.wpstagecoach.com', '.myftpupload.com', '.ddev.site', '.lndo.site' )
		);
		foreach ( $suffixes as $suffix ) {
			if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
				return true;
			}
		}
		$first = explode( '.', $host )[0];
		if ( in_array( $first, array( 'staging', 'stage', 'dev', 'test', 'testing', 'qa', 'sandbox', 'demo', 'preview' ), true ) ) {
			return true;
		}
		return (bool) preg_match( '/^(staging|stage|dev|test|qa)-/', $first );
	}

	/**
	 * Expiry datetime (UTC) from product settings, or null for a lifetime key.
	 * Settings: length_type lifetime|period|date, length_value, length_unit day|week|month|year, length_date.
	 */
	public static function expiry_for( $settings, $from = null ) {
		$type = isset( $settings['length_type'] ) ? $settings['length_type'] : 'period';
		if ( 'lifetime' === $type ) {
			return null;
		}
		if ( 'date' === $type && ! empty( $settings['length_date'] ) ) {
			$ts = strtotime( $settings['length_date'] . ' 23:59:59 UTC' );
			return $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : null;
		}
		$value = isset( $settings['length_value'] ) ? max( 1, (int) $settings['length_value'] ) : 1;
		$unit  = ( isset( $settings['length_unit'] ) && in_array( $settings['length_unit'], array( 'day', 'week', 'month', 'year' ), true ) ) ? $settings['length_unit'] : 'year';
		$from  = $from ? (int) $from : time();
		return gmdate( 'Y-m-d H:i:s', (int) strtotime( '+' . $value . ' ' . $unit, $from ) );
	}

	/* ------------------------------------------------------------------ reads */

	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'licenses' ) . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $row ? $row : null;
	}

	public static function find_by_key( $key ) {
		global $wpdb;
		$key = trim( (string) $key );
		if ( '' === $key || strlen( $key ) > 200 ) {
			return null;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'licenses' ) . ' WHERE key_hash = %s', KeyLion_Crypto::hash_key( $key ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		foreach ( (array) $rows as $row ) {
			if ( hash_equals( KeyLion_Crypto::decrypt( $row['key_enc'] ), $key ) ) {
				return $row;
			}
		}
		return null;
	}

	/** The clear-text key of a license row. */
	public static function key_of( $row ) {
		return KeyLion_Crypto::decrypt( isset( $row['key_enc'] ) ? $row['key_enc'] : '' );
	}

	public static function for_order( $order_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'licenses' ) . ' WHERE order_id = %d ORDER BY id ASC', (int) $order_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	public static function for_customer( $user_id, $email = '' ) {
		global $wpdb;
		$table = KeyLion_DB::t( 'licenses' );
		if ( $user_id && $email ) {
			$sql = $wpdb->prepare( "SELECT * FROM {$table} WHERE customer_id = %d OR email = %s ORDER BY id DESC", (int) $user_id, $email ); // phpcs:ignore WordPress.DB
		} elseif ( $user_id ) {
			$sql = $wpdb->prepare( "SELECT * FROM {$table} WHERE customer_id = %d ORDER BY id DESC", (int) $user_id ); // phpcs:ignore WordPress.DB
		} else {
			return array();
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	public static function activations( $license_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'activations' ) . ' WHERE license_id = %d ORDER BY activated_at ASC', (int) $license_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	public static function activation( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'activations' ) . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $row ? $row : null;
	}

	/** Sites that use up a slot. Staging sites are free when that setting is on. */
	public static function slots_used( $license_id ) {
		global $wpdb;
		$sql = 'SELECT COUNT(*) FROM ' . KeyLion_DB::t( 'activations' ) . " WHERE license_id = %d AND status IN ('active','deactivated','suspended')";
		if ( KeyLion_Settings::on( 'ignore_staging' ) ) {
			$sql .= ' AND is_staging = 0';
		}
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, (int) $license_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Status as it is right now, including expiry and the grace period. */
	public static function effective_status( $row ) {
		$stored = isset( $row['status'] ) ? $row['status'] : 'inactive';
		if ( 'disabled' === $stored ) {
			return 'disabled';
		}
		if ( ! empty( $row['expires_at'] ) ) {
			$ts    = strtotime( $row['expires_at'] . ' UTC' );
			$grace = max( 0, (int) KeyLion_Settings::get( 'grace_days', 0 ) ) * DAY_IN_SECONDS;
			if ( $ts && ( $ts + $grace ) < time() ) {
				return 'expired';
			}
		}
		return 'expired' === $stored ? 'inactive' : $stored;
	}

	public static function is_valid( $row ) {
		return $row && in_array( self::effective_status( $row ), array( 'inactive', 'active' ), true );
	}

	/** Short, safe description of a license for API answers and admin screens. */
	public static function summary( $row ) {
		return array(
			'status'      => self::effective_status( $row ),
			'expires'     => empty( $row['expires_at'] ) ? 'lifetime' : gmdate( 'c', strtotime( $row['expires_at'] . ' UTC' ) ),
			'limit'       => (int) $row['activation_limit'],
			'sites_used'  => self::slots_used( $row['id'] ),
			'product_id'  => (int) ( $row['variation_id'] ? $row['variation_id'] : $row['product_id'] ),
			'customer'    => $row['email'],
		);
	}

	public static function stats() {
		global $wpdb;
		$l   = KeyLion_DB::t( 'licenses' );
		$a   = KeyLion_DB::t( 'activations' );
		$now = KeyLion_DB::now();
		$in30 = gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS );
		return array(
			'active'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$l} WHERE status IN ('inactive','active') AND (expires_at IS NULL OR expires_at > '" . esc_sql( $now ) . "')" ), // phpcs:ignore WordPress.DB
			'activations' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$a} WHERE status = 'active'" ), // phpcs:ignore WordPress.DB
			'expiring'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$l} WHERE status IN ('inactive','active') AND expires_at > '" . esc_sql( $now ) . "' AND expires_at <= '" . esc_sql( $in30 ) . "'" ), // phpcs:ignore WordPress.DB
			'flagged'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$l} WHERE flagged = 1 AND status <> 'disabled'" ), // phpcs:ignore WordPress.DB
		);
	}

	/* ----------------------------------------------------------------- writes */

	/**
	 * Create a license.
	 *
	 * With an order_item_id the (order_item_id, seq) pair is unique in the database, so when two
	 * requests race for the same order line only one insert wins and the other gets 0.
	 *
	 * @param array $args key, order_id, order_item_id, seq, product_id, variation_id, customer_id, email,
	 *                    activation_limit, expires_at, settings, type, parent_id, status.
	 * @return int|WP_Error New id, 0 when the order line already has this key, or an error.
	 */
	public static function create( $args ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'key'              => '',
				'format'           => array(),
				'order_id'         => 0,
				'order_item_id'    => null,
				'seq'              => 1,
				'product_id'       => 0,
				'variation_id'     => 0,
				'customer_id'      => 0,
				'email'            => '',
				'activation_limit' => 1,
				'expires_at'       => null,
				'settings'         => array(),
				'type'             => 'single',
				'parent_id'        => 0,
				'status'           => 'inactive',
			)
		);

		$key = trim( (string) $args['key'] );
		if ( '' === $key ) {
			for ( $try = 0; $try < 8; $try++ ) {
				$candidate = KeyLion_Generators::generate( $args['format'] );
				if ( ! self::find_by_key( $candidate ) ) {
					$key = $candidate;
					break;
				}
			}
			if ( '' === $key ) {
				return new WP_Error( 'keylion_keygen', __( 'Could not generate a unique key.', 'keylion' ) );
			}
		}

		$now  = KeyLion_DB::now();
		$data = array(
			'key_hash'         => KeyLion_Crypto::hash_key( $key ),
			'key_enc'          => KeyLion_Crypto::encrypt( $key ),
			'key_hint'         => substr( $key, -4 ),
			'order_id'         => (int) $args['order_id'],
			'order_item_id'    => null === $args['order_item_id'] ? null : (int) $args['order_item_id'],
			'seq'              => max( 1, (int) $args['seq'] ),
			'product_id'       => (int) $args['product_id'],
			'variation_id'     => (int) $args['variation_id'],
			'customer_id'      => (int) $args['customer_id'],
			'email'            => sanitize_email( $args['email'] ),
			'status'           => $args['status'],
			'type'             => sanitize_key( $args['type'] ),
			'parent_id'        => (int) $args['parent_id'],
			'activation_limit' => max( 0, (int) $args['activation_limit'] ),
			'expires_at'       => $args['expires_at'],
			'flagged'          => 0,
			'settings'         => wp_json_encode( $args['settings'] ),
			'created_at'       => $now,
			'updated_at'       => $now,
		);

		$wpdb->suppress_errors( true );
		$ok = $wpdb->insert( KeyLion_DB::t( 'licenses' ), $data ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( false );

		if ( false === $ok ) {
			if ( false !== stripos( (string) $wpdb->last_error, 'duplicate' ) ) {
				return 0; // Another request already issued this key for this order line.
			}
			KeyLion_Logger::log( 'error', 'error', 'License insert failed: ' . $wpdb->last_error );
			return new WP_Error( 'keylion_db', __( 'Could not save the license.', 'keylion' ) );
		}

		$id = (int) $wpdb->insert_id;
		KeyLion_Logger::log( 'info', 'activity', 'License issued', array( 'order_id' => (int) $args['order_id'], 'product_id' => (int) $args['product_id'] ), $id );
		do_action( 'keylion_license_created', $id, $data );
		return $id;
	}

	public static function update( $id, $fields ) {
		global $wpdb;
		$allowed = array( 'status', 'activation_limit', 'expires_at', 'email', 'customer_id', 'flagged', 'settings', 'product_id', 'variation_id' );
		$data    = array_intersect_key( $fields, array_flip( $allowed ) );
		if ( ! $data ) {
			return false;
		}
		$data['updated_at'] = KeyLion_DB::now();
		$ok = $wpdb->update( KeyLion_DB::t( 'licenses' ), $data, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
		do_action( 'keylion_license_updated', (int) $id, $data );
		return false !== $ok;
	}

	/** Disable (void) a license and everything it owns. Child keys of a bundle follow the parent. */
	public static function set_status( $id, $status, $reason = '' ) {
		if ( ! in_array( $status, array( 'inactive', 'active', 'expired', 'disabled' ), true ) ) {
			return false;
		}
		self::update( $id, array( 'status' => $status ) );
		global $wpdb;
		$children = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . KeyLion_DB::t( 'licenses' ) . ' WHERE parent_id = %d', (int) $id ) ); // phpcs:ignore WordPress.DB
		foreach ( (array) $children as $child_id ) {
			self::update( (int) $child_id, array( 'status' => $status ) );
		}
		KeyLion_Logger::log( 'info', 'activity', 'License status set to ' . $status . ( $reason ? ' (' . $reason . ')' : '' ), array(), $id );
		return true;
	}

	public static function delete( $id ) {
		global $wpdb;
		$license = self::get( (int) $id );
		$wpdb->delete( KeyLion_DB::t( 'activations' ), array( 'license_id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		$wpdb->delete( KeyLion_DB::t( 'licenses' ), array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		KeyLion_Logger::log( 'info', 'activity', 'License deleted', array(
			'license'      => (int) $id,
			'product_id'   => $license ? (int) $license['product_id'] : 0,
			'variation_id' => $license ? (int) $license['variation_id'] : 0,
		) );
	}

	/** Daily: record expired keys so reports and queries match what customers see. */
	public static function sync_expired() {
		global $wpdb;
		$grace = max( 0, (int) KeyLion_Settings::get( 'grace_days', 0 ) );
		$limit = gmdate( 'Y-m-d H:i:s', time() - $grace * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . KeyLion_DB::t( 'licenses' ) . " SET status = 'expired', updated_at = %s WHERE status IN ('inactive','active') AND expires_at IS NOT NULL AND expires_at < %s", KeyLion_DB::now(), $limit ) ); // phpcs:ignore WordPress.DB
	}

	/** Push a license's expiry forward (renewal). The new term starts at the old expiry if it is still in the future. */
	public static function renew( $id, $settings = null ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return false;
		}
		$settings = null === $settings ? json_decode( (string) $row['settings'], true ) : $settings;
		$from     = ( ! empty( $row['expires_at'] ) && strtotime( $row['expires_at'] . ' UTC' ) > time() ) ? strtotime( $row['expires_at'] . ' UTC' ) : time();
		$expires  = self::expiry_for( is_array( $settings ) ? $settings : array(), $from );
		self::update( $id, array( 'expires_at' => $expires, 'status' => 'disabled' === $row['status'] ? 'disabled' : 'inactive' ) );
		KeyLion_Logger::log( 'info', 'activity', 'License renewed', array( 'expires' => $expires ), $id );
		return true;
	}

	/* ------------------------------------------------------------ activations */

	/**
	 * Activate a license on a site.
	 *
	 * @param array  $license  License row.
	 * @param string $site_url Site address.
	 * @param array  $args     label, version.
	 * @return array|WP_Error  activation, token, slots_used, limit.
	 */
	public static function activate( $license, $site_url, $args = array() ) {
		global $wpdb;
		$args = wp_parse_args( $args, array( 'label' => '', 'version' => '' ) );
		$site = self::normalize_url( $site_url );
		if ( '' === $site ) {
			return new WP_Error( 'invalid_site', __( 'A valid site address is needed.', 'keylion' ) );
		}
		$status = self::effective_status( $license );
		if ( 'disabled' === $status ) {
			return new WP_Error( 'disabled', __( 'This license has been disabled.', 'keylion' ) );
		}
		if ( 'expired' === $status ) {
			return new WP_Error( 'expired', __( 'This license has expired.', 'keylion' ) );
		}

		return self::with_lock(
			'activate-' . (int) $license['id'],
			static function () use ( $wpdb, $license, $site, $args ) {
				$table    = KeyLion_DB::t( 'activations' );
				$staging  = KeyLion_Licenses::is_staging_url( $site ) ? 1 : 0;
				$token    = KeyLion_Crypto::token();
				$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE license_id = %d AND site_url = %s", (int) $license['id'], $site ), ARRAY_A ); // phpcs:ignore WordPress.DB

				if ( $existing && 'suspended' === $existing['status'] ) {
					return new WP_Error( 'suspended', __( 'This site has been suspended.', 'keylion' ) );
				}

				if ( $existing ) {
					$wpdb->update( // phpcs:ignore WordPress.DB
						$table,
						array(
							'status'           => 'active',
							'token_hash'       => KeyLion_Crypto::hash_token( $token ),
							'ip'               => KeyLion_Logger::ip(),
							'software_version' => substr( (string) $args['version'], 0, 32 ),
							'last_check_at'    => KeyLion_DB::now(),
						),
						array( 'id' => (int) $existing['id'] )
					);
					$activation_id = (int) $existing['id'];
				} else {
					$limit = (int) $license['activation_limit'];
					$free  = $staging && KeyLion_Settings::on( 'ignore_staging' );
					if ( ! $free && $limit > 0 && KeyLion_Licenses::slots_used( $license['id'] ) >= $limit ) {
						KeyLion_Logger::log( 'warning', 'security', 'Activation refused: limit reached', array( 'site' => $site ), $license['id'] );
						return new WP_Error( 'limit_reached', __( 'This license has reached its activation limit.', 'keylion' ) );
					}
					$wpdb->insert( // phpcs:ignore WordPress.DB
						$table,
						array(
							'license_id'       => (int) $license['id'],
							'site_url'         => $site,
							'label'            => substr( sanitize_text_field( $args['label'] ), 0, 190 ),
							'token_hash'       => KeyLion_Crypto::hash_token( $token ),
							'ip'               => KeyLion_Logger::ip(),
							'status'           => 'active',
							'is_staging'       => $staging,
							'software_version' => substr( (string) $args['version'], 0, 32 ),
							'activated_at'     => KeyLion_DB::now(),
							'last_check_at'    => KeyLion_DB::now(),
						)
					);
					$activation_id = (int) $wpdb->insert_id;
				}

				KeyLion_Licenses::update( $license['id'], array( 'status' => 'active' ) );
				KeyLion_Logger::log( 'info', 'activity', 'License activated', array( 'site' => $site ), $license['id'] );
				do_action( 'keylion_license_activated', (int) $license['id'], $site );

				return array(
					'activation' => KeyLion_Licenses::activation( $activation_id ),
					'token'      => $token,
					'slots_used' => KeyLion_Licenses::slots_used( $license['id'] ),
					'limit'      => (int) $license['activation_limit'],
				);
			}
		);
	}

	/** Deactivate one site. Frees its slot unless the "frees slot" setting is off. */
	public static function deactivate( $license, $site_url ) {
		global $wpdb;
		$site = self::normalize_url( $site_url );
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'activations' ) . ' WHERE license_id = %d AND site_url = %s', (int) $license['id'], $site ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			return new WP_Error( 'not_active', __( 'This site is not activated.', 'keylion' ) );
		}
		return self::remove_activation( $license, $row );
	}

	/** Remove an activation row (used by the API, My Account and the admin). */
	public static function remove_activation( $license, $activation ) {
		global $wpdb;
		if ( KeyLion_Settings::on( 'deactivate_frees_slot' ) ) {
			$wpdb->delete( KeyLion_DB::t( 'activations' ), array( 'id' => (int) $activation['id'] ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		} else {
			$wpdb->update( KeyLion_DB::t( 'activations' ), array( 'status' => 'deactivated' ), array( 'id' => (int) $activation['id'] ) ); // phpcs:ignore WordPress.DB
		}
		$left = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . KeyLion_DB::t( 'activations' ) . " WHERE license_id = %d AND status = 'active'", (int) $license['id'] ) ); // phpcs:ignore WordPress.DB
		if ( 0 === $left && 'disabled' !== $license['status'] ) {
			self::update( $license['id'], array( 'status' => 'inactive' ) );
		}
		KeyLion_Logger::log( 'info', 'activity', 'Site removed', array( 'site' => $activation['site_url'] ), $license['id'] );
		do_action( 'keylion_license_deactivated', (int) $license['id'], $activation['site_url'] );
		return true;
	}

	public static function set_activation_status( $activation_id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, array( 'active', 'suspended' ), true ) ) {
			return false;
		}
		return false !== $wpdb->update( KeyLion_DB::t( 'activations' ), array( 'status' => $status ), array( 'id' => (int) $activation_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Note that a site checked in (update check or license check). */
	public static function touch( $activation_id, $version = '' ) {
		global $wpdb;
		$data = array( 'last_check_at' => KeyLion_DB::now() );
		if ( '' !== $version ) {
			$data['software_version'] = substr( (string) $version, 0, 32 );
		}
		$wpdb->update( KeyLion_DB::t( 'activations' ), $data, array( 'id' => (int) $activation_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Verify the token an activation was given, in constant time. */
	public static function token_matches( $activation, $token ) {
		return $activation && '' !== (string) $token && hash_equals( (string) $activation['token_hash'], KeyLion_Crypto::hash_token( $token ) );
	}
}
