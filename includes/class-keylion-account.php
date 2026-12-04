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
		echo '<div class="kl-account-licenses">';
		if ( ! empty( $_GET['kl_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wc_print_notice( __( 'The site was removed. You can use that slot again.', 'keylion' ), 'success' );
		}
		if ( ! empty( $_GET['kl_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wc_print_notice( __( 'That could not be done.', 'keylion' ), 'error' );
		}
		$rows = KeyLion_Licenses::for_customer( $user->ID, $user->user_email );
		if ( ! $rows ) {
			echo '<div class="woocommerce-message woocommerce-message--info woocommerce-Message woocommerce-Message--info woocommerce-info">';
			echo '<a class="woocommerce-Button button" href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">' . esc_html__( 'Browse products', 'keylion' ) . '</a> ';
			echo esc_html__( 'You do not have any license keys yet.', 'keylion' ) . '</div></div>';
			return;
		}
		$self = KeyLion_Settings::on( 'self_service' );
		echo '<table class="woocommerce-table woocommerce-table--license-keys shop_table shop_table_responsive"><thead><tr>';
		echo '<th class="license-product"><span class="nobr">' . esc_html__( 'Product', 'keylion' ) . '</span></th>';
		echo '<th class="license-key"><span class="nobr">' . esc_html__( 'License key', 'keylion' ) . '</span></th>';
		echo '<th class="license-status"><span class="nobr">' . esc_html__( 'Status', 'keylion' ) . '</span></th>';
		echo '<th class="license-expires"><span class="nobr">' . esc_html__( 'Expires', 'keylion' ) . '</span></th>';
		echo '<th class="license-sites"><span class="nobr">' . esc_html__( 'Sites', 'keylion' ) . '</span></th>';
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$status = KeyLion_Licenses::effective_status( $row );
			$limit  = (int) $row['activation_limit'];
			echo '<tr>';
			echo '<td class="license-product" data-title="' . esc_attr__( 'Product', 'keylion' ) . '">' . esc_html( KeyLion_Orders::line_name( $row ) );
			if ( $row['order_id'] ) {
				/* translators: %d: order number. */
				echo '<br><small>' . esc_html( sprintf( __( 'Order #%d', 'keylion' ), (int) $row['order_id'] ) ) . '</small>';
			}
			echo '</td>';
			echo '<td class="license-key" data-title="' . esc_attr__( 'License key', 'keylion' ) . '">';
			KeyLion_UI::key( KeyLion_Licenses::key_of( $row ), KeyLion_Settings::on( 'obscure_keys' ), true );
			echo '</td>';
			echo '<td class="license-status" data-title="' . esc_attr__( 'Status', 'keylion' ) . '">' . esc_html( ucfirst( $status ) ) . '</td>';
			echo '<td class="license-expires" data-title="' . esc_attr__( 'Expires', 'keylion' ) . '">' . esc_html( $row['expires_at'] ? get_date_from_gmt( $row['expires_at'], get_option( 'date_format' ) ) : __( 'Lifetime', 'keylion' ) ) . '</td>';
			echo '<td class="license-sites" data-title="' . esc_attr__( 'Sites', 'keylion' ) . '">' . esc_html( KeyLion_Licenses::slots_used( $row['id'] ) . ' / ' . ( $limit ? $limit : __( 'Unlimited', 'keylion' ) ) ) . '</td>';
			echo '</tr>';

			$sites = array_filter(
				(array) KeyLion_Licenses::activations( $row['id'] ),
				static function ( $a ) {
					return 'active' === $a['status'] || 'suspended' === $a['status'];
				}
			);
			if ( $sites ) {
				echo '<tr class="license-sites-row"><td colspan="5" data-title="' . esc_attr__( 'Activated sites', 'keylion' ) . '"><ul class="kl-account__sites">';
				foreach ( $sites as $site ) {
					echo '<li><span>' . esc_html( $site['site_url'] ) . ( $site['is_staging'] ? ' (' . esc_html__( 'Staging', 'keylion' ) . ')' : '' ) . '</span>';
					if ( $self ) {
						$url = wp_nonce_url( add_query_arg( array( 'action' => 'keylion_account_remove', 'activation' => (int) $site['id'] ), admin_url( 'admin-post.php' ) ), 'keylion_account_remove_' . (int) $site['id'], '_kl_nonce' );
						echo '<a class="woocommerce-button wp-element-button button" data-kl-confirm="' . esc_attr__( 'Remove this site from your license?', 'keylion' ) . '" href="' . esc_url( $url ) . '">' . esc_html__( 'Remove', 'keylion' ) . '</a>';
					}
					echo '</li>';
				}
				echo '</ul></td></tr>';
			}

			// Add-ons (renewals, all-access) print their own extras for a license here.
			ob_start();
			do_action( 'keylion_account_license', $row );
			$extra = trim( (string) ob_get_clean() );
			if ( '' !== $extra ) {
				echo '<tr class="license-extra-row"><td colspan="5">' . $extra . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
		}
		echo '</tbody></table></div>';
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
