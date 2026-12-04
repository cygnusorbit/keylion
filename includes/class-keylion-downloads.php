<?php
/**
 * My Account > Software downloads: the release zips a customer's licenses may download.
 *
 * A download goes through an admin-post handler that checks the login, a nonce, that the license belongs to the
 * customer, that the version belongs to a product the license covers, and the same rules as update downloads.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Downloads {

	const ENDPOINT = 'keylion-downloads';

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'setup' ), 5 );
	}

	public static function setup() {
		// Independent of the Software tab: a store may hide the default tab without adding ours.
		if ( KeyLion_Settings::on( 'account_hide_wc_downloads' ) ) {
			add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'hide_wc_tab' ), 30 );
		}
		if ( ! KeyLion_Settings::on( 'account_downloads' ) ) {
			return;
		}
		add_action( 'init', array( __CLASS__, 'add_endpoint' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ), 0 );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'menu_item' ), 25 );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'render' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( __CLASS__, 'title' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_keylion_account_download', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_keylion_account_download', array( __CLASS__, 'handle' ) );
	}

	/** Remove WooCommerce's own Downloads entry from the My Account menu (the page itself still exists). */
	public static function hide_wc_tab( $items ) {
		unset( $items['downloads'] );
		return $items;
	}

	public static function add_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
		if ( get_option( 'keylion_dl_endpoint_flushed' ) !== KEYLION_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'keylion_dl_endpoint_flushed', KEYLION_VERSION, false );
		}
	}

	public static function query_vars( $vars ) {
		$vars[] = self::ENDPOINT;
		return $vars;
	}

	public static function title() {
		return KeyLion_Settings::get( 'account_downloads_title', __( 'Software', 'keylion' ) );
	}

	/** Put the tab just before "Log out", after the license keys tab. */
	public static function menu_item( $items ) {
		$out = array();
		foreach ( $items as $key => $label ) {
			if ( 'customer-logout' === $key ) {
				$out[ self::ENDPOINT ] = self::title();
			}
			$out[ $key ] = $label;
		}
		if ( ! isset( $out[ self::ENDPOINT ] ) ) {
			$out[ self::ENDPOINT ] = self::title();
		}
		return $out;
	}

	public static function assets() {
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return;
		}
		wp_enqueue_style( 'keylion-theme', KEYLION_URL . 'assets/css/keylion-theme.css', array(), KEYLION_VERSION );
		wp_enqueue_style( 'keylion-account', KEYLION_URL . 'assets/css/account.css', array( 'keylion-theme' ), KEYLION_VERSION );
		wp_enqueue_script( 'keylion-ui', KEYLION_URL . 'assets/js/admin.js', array(), KEYLION_VERSION, true );
	}

	/* ------------------------------------------------------------------ data */

	private static function owns( $license, $user ) {
		return $license && $user && ( (int) $license['customer_id'] === (int) $user->ID || ( $license['email'] && 0 === strcasecmp( $license['email'], $user->user_email ) ) );
	}

	/** Products a license can download: its own product plus anything its tier covers (an all-access pass). */
	private static function product_ids( $license ) {
		$settings = KeyLion_Products::get_settings( $license['variation_id'] ? $license['variation_id'] : $license['product_id'] );
		$ids      = array_map( 'intval', (array) $settings['covers'] );
		$ids[]    = (int) $license['product_id'];
		$ids      = array_values( array_unique( array_filter( array_map( 'intval', (array) apply_filters( 'keylion_license_covers', $ids, $license ) ) ) ) );
		return $ids;
	}

	/** One entry per product that has a published version; a license that may download it wins. */
	private static function entries( $user ) {
		$out = array();
		foreach ( (array) KeyLion_Licenses::for_customer( $user->ID, $user->user_email ) as $license ) {
			foreach ( self::product_ids( $license ) as $pid ) {
				$version = KeyLion_Releases::current_version( $pid );
				if ( ! $version ) {
					continue;
				}
				$allowed = KeyLion_Releases::may_download( $license, $version );
				if ( ! isset( $out[ $pid ] ) || ( ! $out[ $pid ]['allowed'] && $allowed ) ) {
					$out[ $pid ] = array(
						'product_id' => $pid,
						'license'    => $license,
						'version'    => $version,
						'allowed'    => $allowed,
					);
				}
			}
		}
		return $out;
	}

	private static function link( $license, $version ) {
		$url = add_query_arg(
			array(
				'action'  => 'keylion_account_download',
				'license' => (int) $license['id'],
				'version' => (int) $version['id'],
			),
			admin_url( 'admin-post.php' )
		);
		return wp_nonce_url( $url, 'keylion_account_dl_' . (int) $license['id'] . '_' . (int) $version['id'], '_kl_nonce' );
	}

	private static function product_name( $pid ) {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $pid ) : null;
		return $product ? wp_strip_all_tags( $product->get_name() ) : '#' . (int) $pid;
	}

	/* ---------------------------------------------------------------- render */

	/** Uses WooCommerce's own table, notice and button classes so the theme styles it like the other account pages. */
	public static function render() {
		$user = wp_get_current_user();
		if ( ! empty( $_GET['kl_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wc_print_notice( __( 'That download is not available.', 'keylion' ), 'error' );
		}
		$entries = self::entries( $user );
		if ( ! $entries ) {
			echo '<div class="woocommerce-message woocommerce-message--info woocommerce-Message woocommerce-Message--info woocommerce-info">';
			echo '<a class="woocommerce-Button button" href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">' . esc_html__( 'Browse products', 'keylion' ) . '</a> ';
			echo esc_html__( 'There are no software downloads for your licenses yet.', 'keylion' ) . '</div>';
			return;
		}
		echo '<table class="woocommerce-table woocommerce-table--software-downloads shop_table shop_table_responsive"><thead><tr>';
		echo '<th class="download-product"><span class="nobr">' . esc_html__( 'Product', 'keylion' ) . '</span></th>';
		echo '<th class="download-version"><span class="nobr">' . esc_html__( 'Version', 'keylion' ) . '</span></th>';
		echo '<th class="download-released"><span class="nobr">' . esc_html__( 'Released', 'keylion' ) . '</span></th>';
		echo '<th class="download-file"><span class="nobr">' . esc_html__( 'Download', 'keylion' ) . '</span></th>';
		echo '</tr></thead><tbody>';
		foreach ( $entries as $entry ) {
			$name = self::product_name( $entry['product_id'] );
			self::row( $name, $entry['license'], $entry['version'], $entry['allowed'], true );
			foreach ( (array) KeyLion_Releases::history( $entry['product_id'] ) as $row ) {
				if ( (int) $row['id'] !== (int) $entry['version']['id'] && KeyLion_Releases::may_download( $entry['license'], $row ) ) {
					self::row( $name, $entry['license'], $row, true, false );
				}
			}
		}
		echo '</tbody></table>';
	}

	private static function row( $name, $license, $v, $allowed, $current ) {
		echo '<tr>';
		echo '<td class="download-product" data-title="' . esc_attr__( 'Product', 'keylion' ) . '">' . esc_html( $name ) . '</td>';
		echo '<td class="download-version" data-title="' . esc_attr__( 'Version', 'keylion' ) . '">' . esc_html( $v['version'] ) . '</td>';
		echo '<td class="download-released" data-title="' . esc_attr__( 'Released', 'keylion' ) . '">' . esc_html( get_date_from_gmt( $v['uploaded_at'], get_option( 'date_format' ) ) ) . '</td>';
		echo '<td class="download-file" data-title="' . esc_attr__( 'Download', 'keylion' ) . '">';
		if ( $allowed ) {
			echo '<a href="' . esc_url( self::link( $license, $v ) ) . '" class="woocommerce-MyAccount-downloads-file woocommerce-button wp-element-button button' . ( $current ? ' alt' : '' ) . '">' . esc_html__( 'Download', 'keylion' ) . '</a>';
		} else {
			echo '<span>' . esc_html__( 'Not available for this license', 'keylion' ) . '</span>';
		}
		echo '</td></tr>';
	}

	/* --------------------------------------------------------------- download */

	public static function handle() {
		$lid  = isset( $_GET['license'] ) ? (int) $_GET['license'] : 0;
		$vid  = isset( $_GET['version'] ) ? (int) $_GET['version'] : 0;
		$back = wc_get_account_endpoint_url( self::ENDPOINT );
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( $back ) );
			exit;
		}
		if ( ! isset( $_GET['_kl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_kl_nonce'] ) ), 'keylion_account_dl_' . $lid . '_' . $vid ) ) {
			wp_safe_redirect( add_query_arg( 'kl_error', 1, $back ) );
			exit;
		}
		$license = KeyLion_Licenses::get( $lid );
		$version = KeyLion_Releases::get( $vid );
		if ( ! self::owns( $license, wp_get_current_user() ) || ! $version || ! in_array( (int) $version['product_id'], self::product_ids( $license ), true ) || ! KeyLion_Releases::may_download( $license, $version ) ) {
			wp_safe_redirect( add_query_arg( 'kl_error', 1, $back ) );
			exit;
		}
		KeyLion_Logger::log( 'info', 'activity', 'Download ' . $version['version'], array( 'via' => 'account' ), $license['id'], 'download' );
		KeyLion_Releases::send( $version, $license ); // Streams and exits; returns only when the file is missing.
		wp_safe_redirect( add_query_arg( 'kl_error', 1, $back ) );
		exit;
	}
}
