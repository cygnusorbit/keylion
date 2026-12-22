<?php
/**
 * Groups the KeyLion product list by WooCommerce product category, with collapsible groups.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Product_Groups {

	public static function boot() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
	}

	public static function assets() {
		if ( ! isset( $_GET['page'] ) || 'keylion-products' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		wp_enqueue_style( 'keylion-product-groups', KEYLION_URL . 'assets/css/product-groups.css', array( 'keylion-admin' ), KEYLION_VERSION );
		wp_enqueue_script( 'keylion-product-groups', KEYLION_URL . 'assets/js/product-groups.js', array(), KEYLION_VERSION, true );
	}

	/**
	 * Each product goes in one group: its first category A to Z. No category goes last.
	 *
	 * @param array[] $rows Rows from KeyLion_Products::managed().
	 * @return array[] List of array( 'key', 'name', 'rows' ).
	 */
	public static function group( $rows ) {
		$groups  = array();
		$none    = array(
			'key'  => 'none',
			'name' => __( 'Uncategorized', 'keylion' ),
			'rows' => array(),
		);
		foreach ( $rows as $row ) {
			$terms = get_the_terms( (int) $row['product_id'], 'product_cat' );
			$named = array();
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				// WooCommerce's placeholder only: a real category stays, even when it is the store default.
				if ( 'uncategorized' !== $term->slug ) {
					$named[ (int) $term->term_id ] = $term->name;
				}
			}
			if ( ! $named ) {
				$none['rows'][] = $row;
				continue;
			}
			natcasesort( $named );
			$id = (int) key( $named );
			if ( ! isset( $groups[ $id ] ) ) {
				$groups[ $id ] = array(
					'key'  => (string) $id,
					'name' => reset( $named ),
					'rows' => array(),
				);
			}
			$groups[ $id ]['rows'][] = $row;
		}
		uasort(
			$groups,
			static function ( $a, $b ) {
				return strnatcasecmp( $a['name'], $b['name'] );
			}
		);
		$groups = array_values( $groups );
		if ( $none['rows'] ) {
			$groups[] = $none;
		}
		return $groups;
	}

	/** Opens a group: its own tbody with a header button. The caller prints the rows and </tbody>. */
	public static function open( $group, $columns ) {
		echo '<tbody class="kl-group" data-kl-group="' . esc_attr( $group['key'] ) . '">';
		echo '<tr class="kl-group__head"><th colspan="' . (int) $columns . '"><button type="button" class="kl-group__btn" aria-expanded="true">';
		echo '<span class="kl-group__arrow" aria-hidden="true"></span>' . esc_html( $group['name'] );
		echo ' <span class="kl-group__count">' . esc_html( number_format_i18n( count( $group['rows'] ) ) ) . '</span></button></th></tr>';
	}
}
