<?php
/**
 * My Account tab: a customer's keys, status, expiry and sites, with self-service site removal.
 *
 * @package KeyLion
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_Account {

	const ENDPOINT = 'keylion-licenses';

	public static function boot() {
		// Settings carry translated labels, so read them on init, not plugins_loaded.
		add_action( 'init', array( __CLASS__, 'setup' ), 5 );
	}

	public static function setup() {
		if ( ! KeyLion_Settings::on( 'account_tab' ) ) {
			return;
		}
		add_action( 'init', array( __CLASS__, 'add_endpoint' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ), 0 );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'menu_item' ), 20 );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'render' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( __CLASS__, 'title' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_keylion_account_remove', array( __CLASS__, 'handle_remove' ) );
	}

	public static function add_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
		if ( get_option( 'keylion_endpoint_flushed' ) !== KEYLION_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'keylion_endpoint_flushed', KEYLION_VERSION, false );
		}
	}

	public static function query_vars( $vars ) {
		$vars[] = self::ENDPOINT;
		return $vars;
	}

	public static function title() {
		return KeyLion_Settings::get( 'account_tab_title', __( 'License Keys', 'keylion' ) );
	}

	/** Put the tab just before "Log out". */
	public static function menu_item( $items ) {
		$title  = self::title();
		$logout = isset( $items['customer-logout'] ) ? array( 'customer-logout' => $items['customer-logout'] ) : array();
		unset( $items['customer-logout'] );
		$items[ self::ENDPOINT ] = $title;
		return $items + $logout;
	}

	public static function assets() {
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return;
		}
		wp_enqueue_style( 'keylion-theme', KEYLION_URL . 'assets/css/keylion-theme.css', array(), KEYLION_VERSION );
		wp_enqueue_style( 'keylion-account', KEYLION_URL . 'assets/css/account.css', array( 'keylion-theme' ), KEYLION_VERSION );
		wp_enqueue_script( 'keylion-ui', KEYLION_URL . 'assets/js/admin.js', array(), KEYLION_VERSION, true );
	}

	private static function owns( $license, $user ) {
		return $license && $user && ( (int) $license['customer_id'] === (int) $user->ID || ( $license['email'] && 0 === strcasecmp( $license['email'], $user->user_email ) ) );
	}

	public static function render() {
		$user = wp_get_current_user();
		echo '<div class="kl-account">';
		if ( ! empty( $_GET['kl_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="kl-notice kl-notice--ok">' . esc_html__( 'The site was removed. You can use that slot again.', 'keylion' ) . '</div>';
		}
		if ( ! empty( $_GET['kl_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="kl-notice kl-notice--error">' . esc_html__( 'That could not be done.', 'keylion' ) . '</div>';
		}
		$rows = KeyLion_Licenses::for_customer( $user->ID, $user->user_email );
		if ( ! $rows ) {
			echo '<div class="kl-empty">' . esc_html__( 'You do not have any license keys yet.', 'keylion' ) . '</div></div>';
			return;
		}
		$self = KeyLion_Settings::on( 'self_service' );
		foreach ( $rows as $row ) {
			$status = KeyLion_Licenses::effective_status( $row );
			$limit  = (int) $row['activation_limit'];
			echo '<div class="kl-card"><div class="kl-account__head"><h3 class="kl-account__name">' . esc_html( KeyLion_Orders::line_name( $row ) ) . '</h3>';
			echo KeyLion_UI::badge( $status, ucfirst( $status ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<p>';
			KeyLion_UI::key( KeyLion_Licenses::key_of( $row ), KeyLion_Settings::on( 'obscure_keys' ) );
			echo '</p><div class="kl-account__meta">';
			echo '<span>' . esc_html__( 'Expires', 'keylion' ) . ': <strong>' . esc_html( $row['expires_at'] ? get_date_from_gmt( $row['expires_at'], get_option( 'date_format' ) ) : __( 'Lifetime', 'keylion' ) ) . '</strong></span>';
			echo '<span>' . esc_html__( 'Sites', 'keylion' ) . ': <strong>' . esc_html( KeyLion_Licenses::slots_used( $row['id'] ) . ' / ' . ( $limit ? $limit : __( 'Unlimited', 'keylion' ) ) ) . '</strong></span>';
			if ( $row['order_id'] ) {
				echo '<span>' . esc_html__( 'Order', 'keylion' ) . ': <strong>#' . (int) $row['order_id'] . '</strong></span>';
			}
			echo '</div>';
			$sites = array_filter(
				(array) KeyLion_Licenses::activations( $row['id'] ),
				static function ( $a ) {
					return 'active' === $a['status'] || 'suspended' === $a['status'];
				}
			);
			if ( $sites ) {
				echo '<ul class="kl-account__sites">';
				foreach ( $sites as $site ) {
					echo '<li><span>' . esc_html( $site['site_url'] ) . ( $site['is_staging'] ? ' ' . KeyLion_UI::badge( 'info', __( 'Staging', 'keylion' ) ) : '' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
					if ( $self ) {
						$url = wp_nonce_url( add_query_arg( array( 'action' => 'keylion_account_remove', 'activation' => (int) $site['id'] ), admin_url( 'admin-post.php' ) ), 'keylion_account_remove_' . (int) $site['id'], '_kl_nonce' );
						echo '<a class="kl-btn kl-btn--sm kl-btn--danger" data-kl-confirm="' . esc_attr__( 'Remove this site from your license?', 'keylion' ) . '" href="' . esc_url( $url ) . '">' . esc_html__( 'Remove', 'keylion' ) . '</a>';
					}
					echo '</li>';
				}
				echo '</ul>';
			}
			do_action( 'keylion_account_license', $row );
			echo '</div>';
		}
		echo '</div>';
	}

	public static function handle_remove() {
		$id         = isset( $_GET['activation'] ) ? (int) $_GET['activation'] : 0;
		$back       = wc_get_account_endpoint_url( self::ENDPOINT );
		$activation = KeyLion_Licenses::activation( $id );
		if ( ! is_user_logged_in() || ! isset( $_GET['_kl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_kl_nonce'] ) ), 'keylion_account_remove_' . $id ) ) {
			wp_safe_redirect( add_query_arg( 'kl_error', 1, $back ) );
			exit;
		}
		$license = $activation ? KeyLion_Licenses::get( $activation['license_id'] ) : null;
		if ( ! KeyLion_Settings::on( 'self_service' ) || ! self::owns( $license, wp_get_current_user() ) ) {
			wp_safe_redirect( add_query_arg( 'kl_error', 1, $back ) );
			exit;
		}
		KeyLion_Licenses::remove_activation( $license, $activation );
		wp_safe_redirect( add_query_arg( 'kl_notice', 1, $back ) );
		exit;
	}
}
