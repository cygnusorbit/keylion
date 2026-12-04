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
		$sites_limit = max( 2, (int) KeyLion_Settings::get( 'abuse_site_threshold', 10 ) );
		$fail_limit  = max( 3, (int) KeyLion_Settings::get( 'abuse_fail_threshold', 20 ) );

		$sites = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT site_url) FROM ' . KeyLion_DB::t( 'activations' ) . ' WHERE license_id = %d AND last_check_at >= %s', (int) $license_id, gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		$fails = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . KeyLion_DB::t( 'logs' ) . " WHERE license_id = %d AND type = 'security' AND message LIKE %s AND created_at >= %s", (int) $license_id, 'API failure%', gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB

		$reason = '';
		if ( $sites >= $sites_limit ) {
			/* translators: %d: number of sites. */
			$reason = sprintf( __( 'Seen from %d different sites in 7 days', 'keylion' ), $sites );
		} elseif ( $fails >= $fail_limit ) {
			/* translators: %d: number of failures. */
			$reason = sprintf( __( '%d failed attempts in 24 hours', 'keylion' ), $fails );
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
