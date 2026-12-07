<?php
/**
 * REST API used by the client SDK: keylion/v1.
 *
 * Every answer is signed (see KeyLion_Crypto::sign_response) and echoes the caller's nonce so a
 * recorded answer cannot be replayed for a different request.
 *
 * @package KeyLion
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_Rest {

	const NS = 'keylion/v1';

	public static function boot() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		$post = array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true', // Public by design: callers prove themselves with a license key.
		);
		register_rest_route( self::NS, '/activate', $post + array( 'callback' => array( __CLASS__, 'activate' ) ) );
		register_rest_route( self::NS, '/deactivate', $post + array( 'callback' => array( __CLASS__, 'deactivate' ) ) );
		register_rest_route( self::NS, '/check', $post + array( 'callback' => array( __CLASS__, 'check' ) ) );
		register_rest_route( self::NS, '/version', $post + array( 'callback' => array( __CLASS__, 'version' ) ) );
		register_rest_route(
			self::NS,
			'/download',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true', // The signed, expiring token is the credential.
				'callback'            => array( __CLASS__, 'download' ),
			)
		);
		register_rest_route(
			self::NS,
			'/public-key',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					return rest_ensure_response( array( 'algorithm' => 'ed25519', 'public_key' => KeyLion_Crypto::public_key() ) );
				},
			)
		);
	}

	/* ---------------------------------------------------------------- guards */

	private static function is_local() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true )
			|| ( function_exists( 'wp_get_environment_type' ) && in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) );
	}

	/** Returns a WP_Error when the call must be refused before any work is done. */
	private static function gate( $route ) {
		if ( ! KeyLion_Settings::on( 'route_' . $route ) ) {
			return new WP_Error( 'route_disabled', __( 'This endpoint is turned off.', 'keylion' ), array( 'status' => 404 ) );
		}
		if ( KeyLion_Settings::on( 'https_only' ) && ! is_ssl() && ! self::is_local() ) {
			return new WP_Error( 'https_required', __( 'HTTPS is required.', 'keylion' ), array( 'status' => 403 ) );
		}
		if ( KeyLion_Abuse::ip_blocked() ) {
			return new WP_Error( 'rate_limited', __( 'Too many failed attempts. Try again later.', 'keylion' ), array( 'status' => 429 ) );
		}
		return true;
	}

	private static function param( $request, $name ) {
		$value = $request->get_param( $name );
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/** Reply with a signed body. $nonce is echoed back inside the signed payload. */
	private static function reply( array $data, $request, $status = 200 ) {
		$nonce = substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', self::param( $request, 'nonce' ) ), 0, 64 );
		if ( '' !== $nonce ) {
			$data['nonce'] = $nonce;
		}
		$response = new WP_REST_Response( KeyLion_Crypto::sign_response( $data ), $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	private static function fail( $request, $route, $code, $message, $license_id = 0, $started = 0 ) {
		KeyLion_Abuse::record_failure( $license_id, $route, $code );
		KeyLion_Logger::log( 'warning', 'security', 'API failure: ' . $code, array( 'route' => $route ), $license_id, $route, self::ms( $started ) );
		return self::reply( array( 'success' => false, 'code' => $code, 'message' => $message ), $request, 'rate_limited' === $code ? 429 : 400 );
	}

	private static function ms( $started ) {
		return $started ? (int) round( ( microtime( true ) - $started ) * 1000 ) : 0;
	}

	/**
	 * Find the license for a request and make sure it belongs to the product asked about.
	 *
	 * @return array|WP_Error License row.
	 */
	private static function license_for( $request ) {
		$license = KeyLion_Licenses::find_by_key( self::param( $request, 'license_key' ) );
		if ( ! $license ) {
			return new WP_Error( 'invalid_key', __( 'That license key was not found.', 'keylion' ) );
		}
		$asked = (int) self::param( $request, 'product_id' );
		if ( $asked ) {
			$owned = array( (int) $license['product_id'], (int) $license['variation_id'] );
			if ( ! in_array( $asked, $owned, true ) && ! in_array( $asked, self::covered_ids( $license ), true ) ) {
				return new WP_Error( 'wrong_product', apply_filters( 'keylion_denied_message', __( 'This key is for a different product.', 'keylion' ), $license, null ) );
			}
		}
		return $license;
	}

	/** Product IDs a key also covers (an all-access pass), from the "Covered add-ons" setting of its tier. */
	private static function covered_ids( $license ) {
		$settings = KeyLion_Products::get_settings( $license['variation_id'] ? $license['variation_id'] : $license['product_id'] );
		$ids = array_map( 'intval', (array) $settings['covers'] );
		return array_values( array_unique( array_map( 'intval', (array) apply_filters( 'keylion_license_covers', $ids, $license ) ) ) );
	}

	/** Add-ons a key covers that have software and a published version, for the Pro add-on list. */
	private static function covered_addons( $license ) {
		$out = array();
		foreach ( self::covered_ids( $license ) as $id ) {
			$settings = KeyLion_Products::get_settings( $id );
			$product  = wc_get_product( $id );
			$version  = KeyLion_Releases::current_version( $id );
			if ( ! $product || empty( $settings['software_slug'] ) || ! $version ) {
				continue;
			}
			$out[] = array(
				'product_id' => $id,
				'name'       => wp_strip_all_tags( $product->get_name() ),
				'slug'       => $settings['software_slug'],
				'version'    => $version['version'],
			);
		}
		return $out;
	}

	/** The activation made by this site, if the caller's token matches it. */
	private static function authed_activation( $license, $request ) {
		global $wpdb;
		$site = KeyLion_Licenses::normalize_url( self::param( $request, 'site_url' ) );
		if ( '' === $site ) {
			return new WP_Error( 'invalid_site', __( 'A valid site address is needed.', 'keylion' ) );
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'activations' ) . ' WHERE license_id = %d AND site_url = %s', (int) $license['id'], $site ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			return new WP_Error( 'not_active', __( 'This site is not activated.', 'keylion' ) );
		}
		if ( 'suspended' === $row['status'] ) {
			return new WP_Error( 'suspended', __( 'This site has been suspended.', 'keylion' ) );
		}
		if ( 'active' !== $row['status'] ) {
			return new WP_Error( 'not_active', __( 'This site is not activated.', 'keylion' ) );
		}
		if ( ! KeyLion_Licenses::token_matches( $row, self::param( $request, 'token' ) ) ) {
			return new WP_Error( 'bad_token', __( 'Please activate this site again.', 'keylion' ) );
		}
		return $row;
	}

	/* ---------------------------------------------------------------- routes */

	public static function activate( $request ) {
		$started = microtime( true );
		$gate    = self::gate( 'activate' );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$license = self::license_for( $request );
		if ( is_wp_error( $license ) ) {
			return self::fail( $request, 'activate', $license->get_error_code(), $license->get_error_message(), 0, $started );
		}
		$result = KeyLion_Licenses::activate(
			$license,
			self::param( $request, 'site_url' ),
			array(
				'label'   => self::param( $request, 'label' ),
				'version' => self::param( $request, 'version' ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return self::fail( $request, 'activate', $result->get_error_code(), $result->get_error_message(), $license['id'], $started );
		}
		$fresh = KeyLion_Licenses::get( $license['id'] );
		KeyLion_Abuse::evaluate( $license['id'] );
		KeyLion_Logger::log( 'info', 'api', 'activate ok', array(), $license['id'], 'activate', self::ms( $started ) );
		return self::reply(
			array(
				'success' => true,
				'token'   => $result['token'],
				'license' => KeyLion_Licenses::summary( $fresh ),
			),
			$request
		);
	}

	public static function deactivate( $request ) {
		$started = microtime( true );
		$gate    = self::gate( 'deactivate' );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$license = self::license_for( $request );
		if ( is_wp_error( $license ) ) {
			return self::fail( $request, 'deactivate', $license->get_error_code(), $license->get_error_message(), 0, $started );
		}
		$activation = self::authed_activation( $license, $request );
		if ( is_wp_error( $activation ) ) {
			return self::fail( $request, 'deactivate', $activation->get_error_code(), $activation->get_error_message(), $license['id'], $started );
		}
		KeyLion_Licenses::remove_activation( $license, $activation );
		KeyLion_Logger::log( 'info', 'api', 'deactivate ok', array(), $license['id'], 'deactivate', self::ms( $started ) );
		return self::reply( array( 'success' => true ), $request );
	}

	public static function check( $request ) {
		$started = microtime( true );
		$gate    = self::gate( 'check' );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$license = self::license_for( $request );
		if ( is_wp_error( $license ) ) {
			return self::fail( $request, 'check', $license->get_error_code(), $license->get_error_message(), 0, $started );
		}
		$activation = self::authed_activation( $license, $request );
		if ( is_wp_error( $activation ) ) {
			return self::fail( $request, 'check', $activation->get_error_code(), $activation->get_error_message(), $license['id'], $started );
		}
		KeyLion_Licenses::touch( $activation['id'], self::param( $request, 'version' ) );
		$summary = KeyLion_Licenses::summary( $license );
		KeyLion_Logger::log( 'debug', 'api', 'check ok', array(), $license['id'], 'check', self::ms( $started ) );
		return self::reply(
			array(
				'success' => KeyLion_Licenses::is_valid( $license ),
				'license' => $summary,
				'grace'   => max( 0, (int) KeyLion_Settings::get( 'grace_days', 0 ) ),
				'addons'  => KeyLion_Licenses::is_valid( $license ) ? self::covered_addons( $license ) : array(),
			),
			$request
		);
	}

	/** Update check: latest version, plus a signed download link when the license may receive it. */
	public static function version( $request ) {
		$started = microtime( true );
		$gate    = self::gate( 'version' );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$license = self::license_for( $request );
		if ( is_wp_error( $license ) ) {
			return self::fail( $request, 'version', $license->get_error_code(), $license->get_error_message(), 0, $started );
		}
		$activation = self::authed_activation( $license, $request );
		if ( is_wp_error( $activation ) ) {
			return self::fail( $request, 'version', $activation->get_error_code(), $activation->get_error_message(), $license['id'], $started );
		}
		KeyLion_Licenses::touch( $activation['id'], self::param( $request, 'version' ) );

		$asked   = (int) self::param( $request, 'product_id' );
		$target  = ( $asked && in_array( $asked, self::covered_ids( $license ), true ) ) ? $asked : (int) $license['product_id'];
		$current = method_exists( 'KeyLion_Releases', 'current_version' ) ? KeyLion_Releases::current_version( $target ) : null;
		// An add-on may offer this license a different version (for example a beta it opted in to).
		$current = apply_filters( 'keylion_update_release', $current, $target, $license, $activation );
		if ( ! $current ) {
			return self::reply( array( 'success' => true, 'update' => false, 'license' => KeyLion_Licenses::summary( $license ) ), $request );
		}

		$settings = KeyLion_Products::get_settings( $target !== (int) $license['product_id'] ? $target : ( $license['variation_id'] ? $license['variation_id'] : $license['product_id'] ) );
		$data     = array(
			'success'      => true,
			'update'       => version_compare( $current['version'], self::param( $request, 'version' ), '>' ),
			'version'      => $current['version'],
			'slug'         => $settings['software_slug'],
			'requires'     => $current['requires_wp'],
			'requires_php' => $current['requires_php'],
			'tested'       => $current['tested_wp'],
			'changelog'    => wp_kses_post( (string) $current['changelog'] ),
			'checksum'     => $current['checksum'],
			'cache_minutes' => KeyLion_Releases::update_wait(),
			'license'      => KeyLion_Licenses::summary( $license ),
		);
		if ( KeyLion_Releases::may_download( $license, $current ) ) {
			$data['download_url'] = KeyLion_Releases::download_url( $current, $license, $activation );
		} else {
			$data['download_url'] = '';
			$data['message']      = apply_filters( 'keylion_denied_message', __( 'Your license no longer includes updates.', 'keylion' ), $license, $current );
		}
		KeyLion_Logger::log( 'debug', 'api', 'version ok', array(), $license['id'], 'version', self::ms( $started ) );
		return self::reply( $data, $request );
	}

	public static function download( $request ) {
		$gate = self::gate( 'download' );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		if ( ! method_exists( 'KeyLion_Releases', 'serve' ) ) {
			return new WP_Error( 'not_available', __( 'Downloads are not available.', 'keylion' ), array( 'status' => 404 ) );
		}
		// serve() streams the file and exits on success; on failure it returns a WP_Error.
		$result = KeyLion_Releases::serve( self::param( $request, 'token' ), KeyLion_Licenses::normalize_url( self::param( $request, 'site_url' ) ) );
		KeyLion_Abuse::record_failure( 0, 'download', $result->get_error_code() );
		return $result;
	}
}
