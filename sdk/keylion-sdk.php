<?php
/**
 * KeyLion client SDK. Copy this one file into a plugin you sell and register it:
 *
 *   require_once __DIR__ . '/keylion-sdk.php';
 *   keylion_sdk_register( array(
 *       'store_url'  => 'https://example.com',      // The store that runs KeyLion.
 *       'product_id' => 123,                         // Product or tier ID in that store.
 *       'file'       => __FILE__,                    // Main plugin file.
 *       'version'    => '1.0.0',
 *       'name'       => 'My Plugin',
 *       'public_key' => 'BASE64 KEY FROM KEYLION > SETTINGS',
 *       'menu'       => 'options-general.php',       // Where the license screen lives. Optional.
 *   ) );
 *
 * Then ask `keylion_sdk( 'my-plugin/my-plugin.php' )->is_valid()` before unlocking paid features.
 *
 * What it does: activates the key for this site, checks the license daily, offers updates through
 * the normal WordPress updater, and verifies that every answer was signed by your store.
 * What it never does: send anything before the customer enters a key, or hide any code.
 *
 * @package KeyLion_SDK
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'KeyLion_SDK_Client' ) ) :

	class KeyLion_SDK_Client {

		const SIGNATURE_WINDOW = 600; // Answers older than this many seconds are refused.

		/** @var array */
		private $cfg;
		/** @var string */
		private $basename;
		/** @var string */
		private $opt;

		/** @var string Why the last update lookup came back empty. Shown instead of a guess. */
		private $last_error = '';

		public function __construct( $cfg ) {
			$this->cfg      = wp_parse_args(
				$cfg,
				array(
					'store_url'  => '',
					'product_id' => 0,
					'file'       => '',
					'version'    => '0',
					'name'       => '',
					'public_key' => '',
					'menu'       => 'options-general.php',
					'grace_days' => 7,
					'free'       => false, // true: a free plugin, no license key; updates come from the Free Updates add-on.
				)
			);
			$this->basename = plugin_basename( $this->cfg['file'] );
			$this->opt      = 'keylion_sdk_' . md5( $this->basename );

			add_action( 'admin_menu', array( $this, 'menu' ) );
			add_action( 'admin_post_' . $this->action( 'activate' ), array( $this, 'handle_activate' ) );
			add_action( 'admin_post_' . $this->action( 'deactivate' ), array( $this, 'handle_deactivate' ) );
			add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject_update' ) );
			add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
			add_filter( 'upgrader_pre_download', array( $this, 'fresh_download' ), 10, 3 );
			// Fetch the file before WordPress enters maintenance mode (see stage_update()).
			add_action( 'wp_ajax_update-plugin', array( $this, 'stage_update' ), 1 );
			add_action( 'load-update.php', array( $this, 'stage_update' ), 1 );
			add_action( 'admin_init', array( $this, 'maybe_check' ) );
			// "Check again" on Dashboard > Updates, and release changes on a store that runs this plugin.
			add_action( 'load-update-core.php', array( $this, 'refresh_on_check_again' ), 1 );
			foreach ( array( 'keylion_release_published', 'keylion_release_current', 'keylion_release_deleted' ) as $hook ) {
				add_action( $hook, array( $this, 'forget_latest' ) );
			}
		}

		/* ---------------------------------------------------------------- state */

		private function state() {
			return wp_parse_args( get_option( $this->opt, array() ), array( 'key' => '', 'token' => '', 'status' => 'none', 'expires' => '', 'checked' => 0, 'ok_at' => 0 ) );
		}

		private function save( $state ) {
			update_option( $this->opt, $state, false );
		}

		private function action( $name ) {
			return 'keylion_sdk_' . $name . '_' . md5( $this->basename );
		}

		/** A free plugin has no license key: it asks the store's keyless free-version route. */
		public function is_free() {
			return ! empty( $this->cfg['free'] );
		}

		/** True while the license is active. Network trouble does not lock customers out inside the grace period. */
		public function is_valid() {
			if ( $this->is_free() ) {
				return true;
			}
			$s = $this->state();
			if ( 'active' !== $s['status'] ) {
				return false;
			}
			return ( time() - (int) $s['ok_at'] ) <= max( 1, (int) $this->cfg['grace_days'] ) * DAY_IN_SECONDS;
		}

		public function status() {
			return $this->state();
		}

		/* ------------------------------------------------------------- requests */

		/**
		 * Call the store and verify the answer's signature.
		 *
		 * @return array|WP_Error Decoded payload.
		 */
		private function call( $route, $params = array() ) {
			$nonce  = wp_generate_password( 24, false, false );
			$s      = $this->state();
			$body   = array_merge(
				array(
					'license_key' => $s['key'],
					'token'       => $s['token'],
					'site_url'    => home_url(),
					'product_id'  => (int) $this->cfg['product_id'],
					'version'     => $this->cfg['version'],
					'nonce'       => $nonce,
				),
				$params
			);
			if ( $this->is_free() ) { // Nothing about the site or a key is sent.
				$body  = array(
					'product_id' => (int) $this->cfg['product_id'],
					'version'    => $this->cfg['version'],
					'nonce'      => $nonce,
				);
				$route = 'free-' . $route;
			}
			$result = wp_remote_post(
				trailingslashit( $this->cfg['store_url'] ) . 'wp-json/keylion/v1/' . $route,
				array( 'timeout' => 15, 'body' => $body )
			);
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$raw = json_decode( wp_remote_retrieve_body( $result ), true );
			if ( is_array( $raw ) && empty( $raw['payload'] ) && ! empty( $raw['code'] ) && ! empty( $raw['message'] ) ) {
				// The store refused before it could sign (route off, HTTPS required, rate limited).
				return new WP_Error( 'keylion_server_' . sanitize_key( (string) $raw['code'] ), sanitize_text_field( (string) $raw['message'] ) );
			}
			if ( ! is_array( $raw ) || empty( $raw['payload'] ) || empty( $raw['signature'] ) ) {
				return new WP_Error(
					'keylion_unsigned',
					sprintf(
						/* translators: %d: HTTP status code */
						__( 'The license server sent an answer that could not be verified (HTTP %d).', 'keylion' ),
						(int) wp_remote_retrieve_response_code( $result )
					) . ( 503 === (int) wp_remote_retrieve_response_code( $result ) ? ' ' . __( 'The store site was in maintenance mode or unavailable. Try the update again in a minute.', 'keylion' ) : '' )
				);
			}
			if ( ! $this->verify( $raw['payload'], $raw['signature'] ) ) {
				return new WP_Error( 'keylion_bad_signature', __( 'The license server answer failed its signature check.', 'keylion' ) );
			}
			$data = json_decode( $raw['payload'], true );
			if ( ! is_array( $data ) || ! isset( $data['nonce'] ) || ! hash_equals( $nonce, (string) $data['nonce'] ) ) {
				return new WP_Error( 'keylion_replay', __( 'The license server answer did not match this request.', 'keylion' ) );
			}
			if ( empty( $data['signed_at'] ) || abs( time() - (int) $data['signed_at'] ) > self::SIGNATURE_WINDOW ) {
				return new WP_Error( 'keylion_stale', __( 'The license server answer is out of date. Check this site\'s clock.', 'keylion' ) );
			}
			return $data;
		}

		private function verify( $payload, $signature ) {
			$key = base64_decode( (string) $this->cfg['public_key'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			$sig = base64_decode( (string) $signature, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			if ( ! $key || ! $sig || ! function_exists( 'sodium_crypto_sign_verify_detached' ) || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $key ) || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $sig ) ) {
				return false;
			}
			return sodium_crypto_sign_verify_detached( $sig, (string) $payload, $key );
		}

		/** Signed request to the store with this plugin's key. Used by KeyLion Pro to list and fetch add-ons. */
		public function request( $route, $params = array() ) {
			return $this->call( $route, $params );
		}

		public function store_url() {
			return $this->cfg['store_url'];
		}

		/* ---------------------------------------------------------- license page */

		public function menu() {
			if ( $this->is_free() || empty( $this->cfg['menu'] ) ) {
				return; // The plugin shows the license form inside its own screen.
			}
			add_submenu_page(
				$this->cfg['menu'],
				$this->cfg['name'],
				$this->cfg['name'] . ' ' . __( 'License', 'keylion' ),
				'manage_options',
				'keylion-sdk-' . md5( $this->basename ),
				array( $this, 'render' )
			);
		}

		public function render() {
			$s      = $this->state();
			$active = 'active' === $s['status'];
			echo '<div class="wrap"><h1>' . esc_html( $this->cfg['name'] ) . ' &mdash; ' . esc_html__( 'License', 'keylion' ) . '</h1>';
			// Display only: the message code comes from our own redirect.
			if ( ! empty( $_GET['kl_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$type = ! empty( $_GET['kl_ok'] ) ? 'success' : 'error'; // phpcs:ignore WordPress.Security.NonceVerification
				echo '<div class="notice notice-' . esc_attr( $type ) . '"><p>' . esc_html( sanitize_text_field( rawurldecode( wp_unslash( $_GET['kl_msg'] ) ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><table class="form-table"><tbody>';
			echo '<tr><th scope="row">' . esc_html__( 'Status', 'keylion' ) . '</th><td>' . esc_html( $active ? __( 'Active', 'keylion' ) : ucfirst( $s['status'] ) ) . '</td></tr>';
			if ( $active && $s['expires'] ) {
				echo '<tr><th scope="row">' . esc_html__( 'Expires', 'keylion' ) . '</th><td>' . esc_html( 'lifetime' === $s['expires'] ? __( 'Lifetime', 'keylion' ) : wp_date( get_option( 'date_format' ), strtotime( $s['expires'] ) ) ) . '</td></tr>';
			}
			echo '<tr><th scope="row"><label for="kl-sdk-key">' . esc_html__( 'License key', 'keylion' ) . '</label></th><td>';
			if ( $active ) {
				echo '<code>' . esc_html( str_repeat( '•', 12 ) . substr( $s['key'], -4 ) ) . '</code>';
			} else {
				echo '<input type="text" id="kl-sdk-key" name="license_key" class="regular-text" autocomplete="off" required />';
			}
			echo '</td></tr></tbody></table>';
			echo '<input type="hidden" name="action" value="' . esc_attr( $this->action( $active ? 'deactivate' : 'activate' ) ) . '" />';
			wp_nonce_field( $this->action( $active ? 'deactivate' : 'activate' ) );
			submit_button( $active ? __( 'Deactivate on this site', 'keylion' ) : __( 'Activate', 'keylion' ), $active ? 'secondary' : 'primary' );
			echo '</form></div>';
		}

		/**
		 * The license form, for plugins that show it inside their own screen.
		 * $return is the admin address to come back to after activating or deactivating.
		 */
		public function form( $return = '' ) {
			$s      = $this->state();
			$active = 'active' === $s['status'];
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="kl-sdk-form">';
			echo '<p><strong>' . esc_html__( 'Status', 'keylion' ) . ':</strong> ' . esc_html( $active ? __( 'Active', 'keylion' ) : ucfirst( $s['status'] ) );
			if ( $active && $s['expires'] ) {
				echo ' &middot; ' . esc_html( 'lifetime' === $s['expires'] ? __( 'Lifetime', 'keylion' ) : sprintf( /* translators: %s: date */ __( 'Expires %s', 'keylion' ), wp_date( get_option( 'date_format' ), strtotime( $s['expires'] ) ) ) );
			}
			echo '</p>';
			if ( $active ) {
				echo '<p><strong>' . esc_html__( 'License key', 'keylion' ) . ':</strong> <code>' . esc_html( str_repeat( '•', 12 ) . substr( $s['key'], -4 ) ) . '</code></p>';
			} else {
				echo '<p><label for="kl-sdk-key-inline"><strong>' . esc_html__( 'License key', 'keylion' ) . '</strong></label></p>';
				echo '<p><input type="text" id="kl-sdk-key-inline" name="license_key" class="kl-input" autocomplete="off" required style="max-width:420px;width:100%" /></p>';
			}
			echo '<input type="hidden" name="action" value="' . esc_attr( $this->action( $active ? 'deactivate' : 'activate' ) ) . '" />';
			echo '<input type="hidden" name="kl_return" value="' . esc_url( $return ) . '" />';
			wp_nonce_field( $this->action( $active ? 'deactivate' : 'activate' ) );
			echo '<button type="submit" class="kl-btn ' . ( $active ? '' : 'kl-btn--primary' ) . '">' . esc_html( $active ? __( 'Deactivate on this site', 'keylion' ) : __( 'Activate', 'keylion' ) ) . '</button>';
			echo '</form>';
		}

		private function back( $ok, $message ) {
			// Nonce and capability were checked by the handler that called us.
			$return = isset( $_POST['kl_return'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['kl_return'] ) ), '' ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			if ( '' !== $return ) {
				wp_safe_redirect( add_query_arg( array( 'kl_ok' => $ok ? 1 : 0, 'kl_msg' => rawurlencode( $message ) ), $return ) );
				exit;
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'keylion-sdk-' . md5( $this->basename ), 'kl_ok' => $ok ? 1 : 0, 'kl_msg' => rawurlencode( $message ) ), admin_url( $this->cfg['menu'] ) ) );
			exit;
		}

		public function handle_activate() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to do this.', 'keylion' ), 403 );
			}
			check_admin_referer( $this->action( 'activate' ) );
			$key = isset( $_POST['license_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) ) : '';
			$s   = $this->state();
			$s['key'] = $key;
			$this->save( $s );
			$data = $this->call( 'activate', array( 'license_key' => $key, 'label' => get_bloginfo( 'name' ) ) );
			if ( is_wp_error( $data ) || empty( $data['success'] ) ) {
				$this->save( array_merge( $this->state(), array( 'key' => '', 'status' => 'none' ) ) );
				$this->back( false, is_wp_error( $data ) ? $data->get_error_message() : ( isset( $data['message'] ) ? $data['message'] : __( 'Activation failed.', 'keylion' ) ) );
			}
			$this->save(
				array(
					'key'     => $key,
					'token'   => (string) $data['token'],
					'status'  => 'active',
					'expires' => isset( $data['license']['expires'] ) ? (string) $data['license']['expires'] : '',
					'checked' => time(),
					'ok_at'   => time(),
				)
			);
			delete_site_transient( 'update_plugins' );
			$this->back( true, __( 'License activated.', 'keylion' ) );
		}

		public function handle_deactivate() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to do this.', 'keylion' ), 403 );
			}
			check_admin_referer( $this->action( 'deactivate' ) );
			$this->call( 'deactivate' ); // Best effort: the local state is cleared either way.
			$this->save( array() );
			$this->back( true, __( 'License deactivated on this site.', 'keylion' ) );
		}

		/* --------------------------------------------------------------- checks */

		/** Once every 12 hours, in the admin only, and only when the customer has entered a key. */
		public function maybe_check() {
			$s = $this->state();
			if ( '' === $s['key'] || ( time() - (int) $s['checked'] ) < 12 * HOUR_IN_SECONDS ) {
				return;
			}
			$s['checked'] = time();
			$data         = $this->call( 'check' );
			if ( is_wp_error( $data ) ) {
				$this->save( $s ); // Keep the old status; the grace period covers short outages.
				return;
			}
			if ( ! empty( $data['success'] ) ) {
				$s['status']  = 'active';
				$s['ok_at']   = time();
				$s['expires'] = isset( $data['license']['expires'] ) ? (string) $data['license']['expires'] : $s['expires'];
			} else {
				$s['status'] = isset( $data['license']['status'] ) ? (string) $data['license']['status'] : ( isset( $data['code'] ) ? (string) $data['code'] : 'inactive' );
				if ( in_array( $s['status'], array( 'not_active', 'bad_token' ), true ) ) {
					$s['status'] = 'inactive';
				}
			}
			$this->save( $s );
		}

		/* -------------------------------------------------------------- updates */

		/** WordPress's own "Check again" (Dashboard > Updates) must also drop our stored answer. */
		public function refresh_on_check_again() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress core's own "Check again" link carries no nonce.
			if ( isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ) ) {
				delete_site_transient( $this->opt . '_latest' );
			}
		}

		/** A release changed on a store that runs this plugin too: forget the old answer so the notice shows at once. */
		public function forget_latest() {
			delete_site_transient( $this->opt . '_latest' );
			delete_site_transient( 'update_plugins' );
		}

		private function latest() {
			$cache = get_site_transient( $this->opt . '_latest' );
			if ( is_array( $cache ) && isset( $cache['client_version'] ) && (string) $cache['client_version'] === (string) $this->cfg['version'] ) {
				return $cache;
			}
			$this->last_error = '';
			$s                = $this->state();
			if ( ! $this->is_free() && '' === $s['key'] ) {
				$this->last_error = __( 'No license key is saved on this site.', 'keylion' );
				return array();
			}
			if ( ! $this->is_free() && 'active' !== $s['status'] ) {
				/* translators: %s: license status */
				$this->last_error = sprintf( __( 'The license on this site is not active (status: %s).', 'keylion' ), $s['status'] );
				return array();
			}
			$data = $this->call( 'version' );
			if ( is_wp_error( $data ) ) {
				$this->last_error = $data->get_error_message();
				return array();
			}
			if ( empty( $data['success'] ) ) {
				$this->last_error = ! empty( $data['message'] ) ? (string) $data['message'] : ( ! empty( $data['code'] ) ? (string) $data['code'] : __( 'The license server refused the request.', 'keylion' ) );
				return array();
			}
			$data['client_version'] = (string) $this->cfg['version']; // The cached answer is only valid for this installed version.
			$wait = isset( $data['cache_minutes'] ) ? max( 5, min( 1440, (int) $data['cache_minutes'] ) ) : 15; // The store decides how long to wait.
			set_site_transient( $this->opt . '_latest', $data, $wait * MINUTE_IN_SECONDS );
			return $data;
		}

		public function inject_update( $transient ) {
			if ( ! is_object( $transient ) ) {
				return $transient;
			}
			$data = $this->latest();
			if ( empty( $data['version'] ) ) {
				return $transient;
			}
			$item = (object) array(
				'id'           => $this->basename,
				'slug'         => dirname( $this->basename ),
				'plugin'       => $this->basename,
				'new_version'  => $data['version'],
				'url'          => $this->cfg['store_url'],
				'package'      => ! empty( $data['download_url'] ) ? 'keylion-sdk://' . $this->basename : '',
				'tested'       => isset( $data['tested'] ) ? $data['tested'] : '',
				'requires'     => isset( $data['requires'] ) ? $data['requires'] : '',
				'requires_php' => isset( $data['requires_php'] ) ? $data['requires_php'] : '',
			);
			if ( version_compare( (string) $data['version'], (string) $this->cfg['version'], '>' ) ) {
				$transient->response[ $this->basename ] = $item;
			} else {
				$transient->no_update[ $this->basename ] = $item;
			}
			return $transient;
		}

		public function plugin_info( $result, $action, $args ) {
			if ( 'plugin_information' !== $action || empty( $args->slug ) || dirname( $this->basename ) !== $args->slug ) {
				return $result;
			}
			$data = $this->latest();
			if ( empty( $data['version'] ) ) {
				return $result;
			}
			return (object) array(
				'name'          => $this->cfg['name'],
				'slug'          => $args->slug,
				'version'       => $data['version'],
				'requires'      => isset( $data['requires'] ) ? $data['requires'] : '',
				'requires_php'  => isset( $data['requires_php'] ) ? $data['requires_php'] : '',
				'tested'        => isset( $data['tested'] ) ? $data['tested'] : '',
				'sections'      => array( 'changelog' => '<pre>' . esc_html( isset( $data['changelog'] ) ? $data['changelog'] : '' ) . '</pre>' ),
				'download_link' => '',
			);
		}

		/**
		 * Download links last 15 minutes, so a fresh one is requested at the moment WordPress installs the update.
		 * The file is checked against the signed SHA-256 before WordPress touches it.
		 */
		public function fresh_download( $reply, $package, $upgrader ) {
			if ( 'keylion-sdk://' . $this->basename !== $package ) {
				return $reply;
			}
			$staged = get_site_transient( $this->opt . '_staged' );
			delete_site_transient( $this->opt . '_staged' );
			if ( is_array( $staged ) && ! empty( $staged['file'] ) && is_readable( $staged['file'] ) && hash_equals( (string) $staged['checksum'], hash_file( 'sha256', $staged['file'] ) ) ) {
				return $staged['file']; // Fetched and verified before maintenance mode began.
			}
			delete_site_transient( $this->opt . '_latest' );
			$data = $this->latest();
			if ( empty( $data['download_url'] ) || empty( $data['checksum'] ) ) {
				if ( '' !== $this->last_error ) {
					$why = $this->last_error;
				} elseif ( ! empty( $data['message'] ) ) {
					$why = (string) $data['message'];
				} elseif ( ! empty( $data['download_url'] ) ) {
					$why = __( 'The store has no checksum saved for this release.', 'keylion' );
				} else {
					$why = __( 'Your license does not include this update.', 'keylion' );
				}
				/* translators: %s: reason the update could not be downloaded */
				return new WP_Error( 'keylion_no_download', sprintf( __( 'Could not get the update: %s', 'keylion' ), $why ) );
			}
			return $this->download_verified( $data );
		}

		/** Download the release and check it against the signed SHA-256. Returns the temp file or a WP_Error. */
		private function download_verified( $data ) {
			if ( ! function_exists( 'download_url' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$file = download_url( $data['download_url'], 300 );
			if ( is_wp_error( $file ) ) {
				return $file;
			}
			if ( ! hash_equals( (string) $data['checksum'], hash_file( 'sha256', $file ) ) ) {
				wp_delete_file( $file );
				return new WP_Error( 'keylion_checksum', __( 'The downloaded update did not match its checksum and was discarded.', 'keylion' ) );
			}
			return $file;
		}

		/** Is the current admin request an update of THIS plugin, sent by someone allowed to do it? */
		private function update_requested() {
			if ( ! current_user_can( 'update_plugins' ) ) {
				return false;
			}
			// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
			if ( wp_doing_ajax() ) {
				$plugin = isset( $_REQUEST['plugin'] ) ? wp_unslash( $_REQUEST['plugin'] ) : '';
				return $this->basename === $plugin && isset( $_REQUEST['_ajax_nonce'] ) && wp_verify_nonce( wp_unslash( $_REQUEST['_ajax_nonce'] ), 'updates' );
			}
			$action = isset( $_REQUEST['action'] ) ? wp_unslash( $_REQUEST['action'] ) : '';
			$nonce  = isset( $_REQUEST['_wpnonce'] ) ? wp_unslash( $_REQUEST['_wpnonce'] ) : '';
			if ( 'upgrade-plugin' === $action ) {
				$plugin = isset( $_REQUEST['plugin'] ) ? wp_unslash( $_REQUEST['plugin'] ) : '';
				return $this->basename === $plugin && wp_verify_nonce( $nonce, 'upgrade-plugin_' . $this->basename );
			}
			if ( 'update-selected' === $action ) {
				$checked = isset( $_REQUEST['plugins'] ) ? explode( ',', (string) wp_unslash( $_REQUEST['plugins'] ) ) : ( isset( $_POST['checked'] ) ? (array) wp_unslash( $_POST['checked'] ) : array() );
				return in_array( $this->basename, $checked, true ) && ( wp_verify_nonce( $nonce, 'bulk-update-plugins' ) || wp_verify_nonce( $nonce, 'bulk-plugins' ) );
			}
			// phpcs:enable
			return false;
		}

		/**
		 * Runs at the very start of an update request, before WordPress turns maintenance mode on.
		 * On a site that is also the store, maintenance mode would block the store's own REST route
		 * and download link, so the signed link is fetched and the file downloaded and verified here.
		 */
		public function stage_update() {
			if ( ! $this->update_requested() ) {
				return;
			}
			delete_site_transient( $this->opt . '_staged' );
			delete_site_transient( $this->opt . '_latest' );
			$data = $this->latest();
			if ( empty( $data['download_url'] ) || empty( $data['checksum'] ) ) {
				return; // fresh_download() reports the reason.
			}
			$file = $this->download_verified( $data );
			if ( is_wp_error( $file ) ) {
				return;
			}
			set_site_transient( $this->opt . '_staged', array( 'file' => $file, 'checksum' => (string) $data['checksum'] ), 15 * MINUTE_IN_SECONDS );
		}
	}

endif;

if ( ! function_exists( 'keylion_sdk_register' ) ) {
	/** Register a product. Returns the client. */
	function keylion_sdk_register( $cfg ) {
		global $keylion_sdk_clients;
		$client                                  = new KeyLion_SDK_Client( $cfg );
		$keylion_sdk_clients                     = is_array( $keylion_sdk_clients ) ? $keylion_sdk_clients : array();
		$keylion_sdk_clients[ plugin_basename( $cfg['file'] ) ] = $client;
		return $client;
	}

	/** The client of a registered plugin, by plugin basename. */
	function keylion_sdk( $basename ) {
		global $keylion_sdk_clients;
		return isset( $keylion_sdk_clients[ $basename ] ) ? $keylion_sdk_clients[ $basename ] : null;
	}
}
