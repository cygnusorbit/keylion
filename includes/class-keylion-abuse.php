<?php
/**
 * Abuse detection: rate limit by address, and flag keys that look shared.
 *
 * Flagging never blocks a customer by itself. It marks the key so the shop owner can look at it
 * and, with one click, disable it or clear the flag.
 *
 * @package KeyLion
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_Abuse {

	const IP_LIMIT  = 30;   // Failed calls allowed from one address...
	const IP_WINDOW = 900;  // ...in this many seconds.

	public static function boot() {
		add_action( 'keylion_daily', array( __CLASS__, 'scan' ) );
	}

	private static function ip_key() {
		return 'keylion_fail_' . md5( KeyLion_Logger::ip() );
	}

	public static function ip_blocked() {
		return (int) get_transient( self::ip_key() ) >= (int) apply_filters( 'keylion_ip_fail_limit', self::IP_LIMIT );
	}

	/** Count a failed call against the caller's address and, when known, against the key. */
	public static function record_failure( $license_id, $route, $code ) {
		$key = self::ip_key();
		set_transient( $key, (int) get_transient( $key ) + 1, self::IP_WINDOW );
		if ( $license_id ) {
			self::evaluate( (int) $license_id );
		}
	}

	/** Look at one license and flag it when it passes either threshold. */
	public static function evaluate( $license_id ) {
		global $wpdb;
		if ( ! KeyLion_Settings::on( 'abuse_detection' ) ) {
			return false;
		}
		$license = KeyLion_Licenses::get( $license_id );
		if ( ! $license || $license['flagged'] ) {
			return false;
		}
		// Judged against the sites this license allows. Unlimited (0) has no limit to pass.
		$limit = (int) $license['activation_limit'];
		if ( $limit < 1 ) {
			return false;
		}
		$fail_limit = max( 3, (int) KeyLion_Settings::get( 'abuse_fail_threshold', 20 ) );
		$counted    = KeyLion_Settings::on( 'ignore_staging' ) ? ' AND is_staging = 0' : '';

		$sites = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT site_url) FROM ' . KeyLion_DB::t( 'activations' ) . ' WHERE license_id = %d AND last_check_at >= %s' . $counted, (int) $license_id, gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		$fails = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . KeyLion_DB::t( 'logs' ) . " WHERE license_id = %d AND type = 'security' AND message LIKE %s AND created_at >= %s", (int) $license_id, 'API failure: limit_reached%', gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB

		$reason = '';
		if ( $sites > $limit ) {
			/* translators: 1: sites seen, 2: sites allowed. */
			$reason = sprintf( __( 'Seen on %1$d sites, license allows %2$d', 'keylion' ), $sites, $limit );
		} elseif ( $fails >= $fail_limit ) {
			/* translators: %d: number of attempts. */
			$reason = sprintf( __( '%d attempts over the site limit in 24 hours', 'keylion' ), $fails );
		}
		if ( '' === $reason ) {
			return false;
		}
		KeyLion_Licenses::update( $license_id, array( 'flagged' => 1 ) );
		KeyLion_Logger::log( 'warning', 'security', 'License flagged: ' . $reason, array(), $license_id );
		do_action( 'keylion_license_flagged', (int) $license_id, $reason );
		return true;
	}

	/** Daily sweep over licenses that were active recently. */
	public static function scan() {
		global $wpdb;
		if ( ! KeyLion_Settings::on( 'abuse_detection' ) ) {
			return;
		}
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT license_id FROM ' . KeyLion_DB::t( 'activations' ) . ' WHERE last_check_at >= %s LIMIT 2000', gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		foreach ( (array) $ids as $id ) {
			self::evaluate( (int) $id );
		}
	}
}
