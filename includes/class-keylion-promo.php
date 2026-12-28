<?php
/**
 * KeyLion Pro promotion: top banner, dashboard slider and menu link.
 * Nothing here shows while KeyLion Pro is active.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class KeyLion_Promo {

	const URL         = 'https://1hotdesigns.com/product/keylion-pro/';
	const META        = 'keylion_promo_hidden';
	const RESHOW_DAYS = 14;

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu_link' ), 99 );
		add_action( 'admin_head', array( __CLASS__, 'menu_style' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		add_action( 'keylion_before_notices', array( __CLASS__, 'banner' ) );
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'wrap_dashboard' ), 99 );
		add_action( 'admin_post_keylion_promo_dismiss', array( __CLASS__, 'handle_dismiss' ) );
	}

	/** True only while KeyLion Pro is not active. */
	public static function enabled() {
		$pro = defined( 'KEYLION_PRO_VERSION' ) || class_exists( 'KeyLion_Pro', false );
		return (bool) apply_filters( 'keylion_show_promo', ! $pro );
	}

	private static function url() {
		return apply_filters( 'keylion_promo_url', self::URL );
	}

	private static function hidden( $slot ) {
		$hidden = get_user_meta( get_current_user_id(), self::META, true );
		return is_array( $hidden ) && ! empty( $hidden[ $slot ] ) && time() - (int) $hidden[ $slot ] < self::RESHOW_DAYS * DAY_IN_SECONDS;
	}

	private static function close_link( $slot, $class ) {
		echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( KeyLion_Admin::action_url( 'promo_dismiss', array( 'slot' => $slot ) ) ) . '" aria-label="' . esc_attr__( 'Hide this promotion', 'keylion' ) . '">&times;</a>';
	}

	public static function handle_dismiss() {
		KeyLion_Admin::verify( 'promo_dismiss' );
		$slot   = isset( $_GET['slot'] ) ? sanitize_key( wp_unslash( $_GET['slot'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked in verify().
		$hidden = get_user_meta( get_current_user_id(), self::META, true );
		$hidden = is_array( $hidden ) ? $hidden : array();
		if ( in_array( $slot, array( 'banner', 'slider' ), true ) ) {
			$hidden[ $slot ] = time();
			update_user_meta( get_current_user_id(), self::META, $hidden );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : KeyLion_Admin::url() );
		exit;
	}

	public static function menu_link() {
		global $submenu;
		if ( self::enabled() && isset( $submenu['keylion'] ) ) {
			$submenu['keylion'][] = array( '<span class="kl-promo-menu">' . esc_html__( 'Upgrade to PRO', 'keylion' ) . '</span>', KeyLion_Admin::cap(), esc_url( self::url() ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}

	public static function menu_style() {
		if ( self::enabled() ) {
			echo '<style>#adminmenu .kl-promo-menu { color: #f26b21; font-weight: 700; }</style>';
		}
	}

	public static function assets() {
		if ( ! KeyLion_Admin::is_keylion_screen() || ! self::enabled() ) {
			return;
		}
		wp_enqueue_style( 'keylion-promo', KEYLION_URL . 'assets/css/promo.css', array( 'keylion-admin' ), KEYLION_VERSION );
		wp_enqueue_script( 'keylion-promo', KEYLION_URL . 'assets/js/promo.js', array(), KEYLION_VERSION, true );
		wp_localize_script( 'keylion-promo', 'keylionPromo', array(
			'url'   => esc_url_raw( self::url() ),
			'label' => __( 'Upgrade to PRO', 'keylion' ),
			'locked' => class_exists( 'KeyLion_Promo_Addons', false ) ? KeyLion_Promo_Addons::locked_slugs() : array(),
		) );
	}

	public static function banner() {
		if ( ! self::enabled() || self::hidden( 'banner' ) || ( class_exists( 'KeyLion_Promo_Addons', false ) && KeyLion_Promo_Addons::is_preview_screen() ) ) {
			return;
		}
		echo '<div class="kl-promo-bar"><span>' . esc_html__( 'Unlock renewals, upgrades, reports and more with KeyLion Pro.', 'keylion' ) . '</span>';
		echo '<a class="kl-promo-btn" href="' . esc_url( self::url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Go Pro', 'keylion' ) . '</a>';
		self::close_link( 'banner', 'kl-promo-x' );
		echo '</div>';
	}

	/** Puts the slider beside the dashboard without touching the dashboard's own code. */
	public static function wrap_dashboard( $pages ) {
		if ( empty( $pages['dashboard']['cb'] ) || ! self::enabled() || self::hidden( 'slider' ) ) {
			return $pages;
		}
		$content                  = $pages['dashboard']['cb'];
		$pages['dashboard']['cb'] = static function () use ( $content ) {
			echo '<div class="kl-promo-layout"><div class="kl-promo-layout__main">';
			call_user_func( $content );
			echo '</div>';
			KeyLion_Promo::slider();
			echo '</div>';
		};
		return $pages;
	}

	private static function slides() {
		return apply_filters( 'keylion_promo_slides', array(
			array( __( 'Earn more from every license', 'keylion' ), __( 'Renewal reminders, one-click renewal links and paid tier upgrades.', 'keylion' ), array( __( 'Renewals', 'keylion' ), __( 'Upgrades', 'keylion' ), __( 'All-access passes', 'keylion' ) ) ),
			array( __( 'Know what is happening', 'keylion' ), __( 'Sales, renewals and version adoption on one page, with signed webhooks.', 'keylion' ), array( __( 'Reports', 'keylion' ), __( 'Webhooks', 'keylion' ), __( 'EDD Sync', 'keylion' ) ) ),
			array( __( 'Look after your customers', 'keylion' ), __( 'Email new releases, offer betas and show content to license holders only.', 'keylion' ), array( __( 'Release emails', 'keylion' ), __( 'Betas', 'keylion' ), __( 'Member content', 'keylion' ) ) ),
		) );
	}

	public static function slider() {
		$slides = self::slides();
		echo '<aside class="kl-promo-slider" data-kl-slider="5000" aria-label="KeyLion Pro">';
		self::close_link( 'slider', 'kl-promo-x kl-promo-x--card' );
		foreach ( $slides as $i => $slide ) {
			echo '<div class="kl-promo-slide"' . ( $i ? ' hidden="hidden"' : '' ) . '><span class="kl-promo-slide__tag">KeyLion PRO</span>';
			echo '<h2>' . esc_html( $slide[0] ) . '</h2><p>' . esc_html( $slide[1] ) . '</p><ul>';
			foreach ( $slide[2] as $item ) {
				echo '<li>' . esc_html( $item ) . '</li>';
			}
			echo '</ul></div>';
		}
		echo '<a class="kl-promo-slide__cta" href="' . esc_url( self::url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Upgrade to PRO', 'keylion' ) . ' &rarr;</a>';
		echo '<div class="kl-promo-nav"><button type="button" data-kl-slide="-1" aria-label="' . esc_attr__( 'Previous', 'keylion' ) . '">&lsaquo;</button><span class="kl-promo-dots"></span><button type="button" data-kl-slide="1" aria-label="' . esc_attr__( 'Next', 'keylion' ) . '">&rsaquo;</button></div>';
		echo '</aside>';
	}
}
