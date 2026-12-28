<?php
/**
 * Add-ons preview shown while KeyLion Pro is not active: a PRO badge on the menu and a page
 * listing the separate add-on plugins. It contains no add-on code and locks nothing.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class KeyLion_Promo_Addons {

	public static function boot() {
		self::block_addons();
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'lock_pages' ), 1000 );
		add_action( 'admin_head', array( __CLASS__, 'badge_style' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
	}

	/**
	 * Stops the Pro add-ons from starting while KeyLion Pro is not active. This runs before
	 * keylion_loaded fires, which is where each add-on boots.
	 * Member Content is left out on purpose: blocking it would make members-only content public.
	 */
	private static function block_addons() {
		if ( ! KeyLion_Promo::enabled() ) {
			return;
		}
		foreach ( array( 'AA', 'BT', 'ES', 'RE', 'RN', 'RP', 'UP', 'WH' ) as $code ) {
			remove_action( 'keylion_loaded', array( 'KeyLion_' . $code, 'boot' ) );
		}
	}

	public static function register_page( $pages ) {
		if ( KeyLion_Promo::enabled() && ! isset( $pages['addons'] ) ) {
			$pages['addons'] = array(
				'title' => __( 'Add-ons', 'keylion' ),
				'cb'    => array( __CLASS__, 'render' ),
				'order' => 50,
			);
		}
		return $pages;
	}

	/** Page slugs of the Pro add-ons. */
	public static function locked_slugs() {
		return array_map(
			static function ( $folder ) {
				return substr( $folder, strlen( 'keylion-' ) );
			},
			array_keys( self::addons() )
		);
	}

	public static function lock_pages( $pages ) {
		if ( ! KeyLion_Promo::enabled() ) {
			return $pages;
		}
		foreach ( self::locked_slugs() as $slug ) {
			if ( isset( $pages[ $slug ] ) ) {
				$pages[ $slug ]['cb'] = array( __CLASS__, 'render' );
			}
		}
		return $pages;
	}

	/** True on the Add-ons page and on any add-on screen. */
	public static function is_preview_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read only.
		return 'keylion-addons' === $page || ( 0 === strpos( $page, 'keylion-' ) && in_array( substr( $page, strlen( 'keylion-' ) ), self::locked_slugs(), true ) );
	}

	public static function badge_style() {
		if ( ! KeyLion_Promo::enabled() ) {
			return;
		}
		echo '<style id="keylion-pro-badge">'
			. '#adminmenu .wp-submenu a[href$="page=keylion-addons"]::after,.kl-nav a[href$="page=keylion-addons"]::after,.kl-side-link[href$="page=keylion-addons"] .kl-side-link__title::after'
			. '{content:"PRO";display:inline-block;margin-inline-start:6px;padding:1px 5px;border-radius:4px;background:#f26b21;color:#fff;font-size:10px;font-weight:700;line-height:14px;letter-spacing:.04em;vertical-align:middle}'
			. '</style>';
	}

	public static function assets() {
		if ( self::is_preview_screen() && KeyLion_Promo::enabled() ) {
			wp_enqueue_style( 'keylion-promo-addons', KEYLION_URL . 'assets/css/promo-addons.css', array( 'keylion-admin' ), KEYLION_VERSION );
		}
	}

	private static function addons() {
		return array(
			'keylion-renewals'       => array( __( 'Renewals', 'keylion' ), __( 'Reminder emails, one-click renewal links and WooCommerce Subscriptions sync.', 'keylion' ) ),
			'keylion-upgrades'       => array( __( 'Upgrades', 'keylion' ), __( 'Let customers pay to move a license up to a bigger tier.', 'keylion' ) ),
			'keylion-all-access'     => array( __( 'All Access', 'keylion' ), __( 'Sell one master key that unlocks many products.', 'keylion' ) ),
			'keylion-reports'        => array( __( 'Reports', 'keylion' ), __( 'Sales, renewals, version adoption and quiet sites on one page.', 'keylion' ) ),
			'keylion-webhooks'       => array( __( 'Webhooks', 'keylion' ), __( 'Send signed messages to your own URL when license events happen.', 'keylion' ) ),
			'keylion-release-emails' => array( __( 'Release Emails', 'keylion' ), __( 'Email license holders when you publish a new version.', 'keylion' ) ),
			'keylion-member-content' => array( __( 'Member Content', 'keylion' ), __( 'Show pages or parts of a page only to license holders.', 'keylion' ) ),
			'keylion-betas'          => array( __( 'Betas', 'keylion' ), __( 'Let customers opt in to beta versions.', 'keylion' ) ),
			'keylion-edd-sync'       => array( __( 'EDD Sync', 'keylion' ), __( 'Copy licenses from Easy Digital Downloads, keeping the same keys.', 'keylion' ) ),
		);
	}

	public static function render() {
		$url    = apply_filters( 'keylion_promo_url', KeyLion_Promo::URL );

		echo '<div class="kl-pro-preview">';

		// Decorative backdrop: plain shapes only, nothing to click or read.
		echo '<div class="kl-pro-preview__blur" aria-hidden="true">';
		echo str_repeat( '<div class="kl-pro-preview__ghost"><i></i><i></i><i></i><b></b></div>', 9 ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
		echo '</div>';

		echo '<div class="kl-pro-preview__panel">';
		echo '<h2>' . esc_html__( 'KeyLion Pro add-ons', 'keylion' ) . '</h2>';
		echo '<p>' . esc_html__( 'Optional add-on plugins that extend KeyLion. The free features you have now keep working without them.', 'keylion' ) . '</p>';
		echo '<ul class="kl-pro-preview__list">';
		foreach ( self::addons() as $addon ) {
			echo '<li><h3>' . esc_html( $addon[0] ) . ' <span class="kl-pro-preview__tag">' . 'PRO' . '</span></h3><p>' . esc_html( $addon[1] ) . '</p></li>';
		}
		echo '</ul>';
		echo '<a class="kl-pro-preview__cta" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Upgrade to PRO', 'keylion' ) . '</a>';
		echo '</div></div>';
	}
}
