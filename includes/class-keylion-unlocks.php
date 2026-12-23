<?php
/**
 * "What this key also unlocks": products grouped by WooCommerce category, collapsible.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Unlocks {

	public static function boot() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
	}

	public static function assets() {
		if ( ! isset( $_GET['page'] ) || 'keylion-product' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		wp_enqueue_style( 'keylion-unlocks', KEYLION_URL . 'assets/css/unlocks.css', array( 'keylion-admin' ), KEYLION_VERSION );
		wp_enqueue_script( 'keylion-unlocks', KEYLION_URL . 'assets/js/unlocks.js', array(), KEYLION_VERSION, true );
	}

	/**
	 * @param array $products Product id => name.
	 * @param array $covers   Selected product ids.
	 */
	public static function render( $products, $covers ) {
		$covers = array_map( 'intval', (array) $covers );
		$rows   = array();
		foreach ( array_keys( $products ) as $id ) {
			$rows[] = array( 'product_id' => $id );
		}
		foreach ( KeyLion_Product_Groups::group( $rows ) as $group ) {
			$ids      = array_map( 'intval', wp_list_pluck( $group['rows'], 'product_id' ) );
			$selected = count( array_intersect( $ids, $covers ) );
			$open     = $selected > 0;
			$body     = 'kl-unlocks-' . sanitize_html_class( $group['key'] );
			/* translators: %s: category name. */
			$all = sprintf( __( 'Select all in %s', 'keylion' ), $group['name'] );

			echo '<div class="kl-unlocks" data-kl-unlocks="1"><div class="kl-unlocks__head">';
			echo '<button type="button" class="kl-unlocks__btn" aria-expanded="' . ( $open ? 'true' : 'false' ) . '" aria-controls="' . esc_attr( $body ) . '">';
			echo '<span class="kl-unlocks__arrow" aria-hidden="true"></span>' . esc_html( $group['name'] );
			echo ' <span class="kl-unlocks__count">' . (int) $selected . ' / ' . (int) count( $ids ) . '</span></button>';
			// No name attribute: this switch only drives the ones below and is never submitted.
			echo '<label class="kl-toggle"><input type="checkbox" role="switch" data-kl-unlocks-all="1" aria-label="' . esc_attr( $all ) . '"' . checked( $selected, count( $ids ), false ) . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<span class="kl-toggle__track" aria-hidden="true"><span class="kl-toggle__thumb"></span></span>';
			echo '<span class="kl-toggle__text"><span class="kl-toggle__label">' . esc_html__( 'All', 'keylion' ) . '</span></span></label></div>';

			echo '<div class="kl-unlocks__body" id="' . esc_attr( $body ) . '"' . ( $open ? '' : ' hidden="hidden"' ) . '>';
			foreach ( $ids as $id ) {
				KeyLion_UI::toggle( 's[covers][' . $id . ']', in_array( $id, $covers, true ), $products[ $id ] );
			}
			echo '</div></div>';
		}
	}
}
