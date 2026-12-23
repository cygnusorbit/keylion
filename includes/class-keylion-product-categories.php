<?php
/**
 * WooCommerce product categories on the KeyLion product screen: pick existing ones or add a new one.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Product_Categories {

	/** @param WC_Product|false $product Product being edited, false for a new one. */
	public static function field( $product ) {
		$terms   = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		$options = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			// WooCommerce's placeholder category is assigned by WooCommerce itself.
			if ( 'uncategorized' === $term->slug ) {
				continue;
			}
			$path = array( $term->name );
			foreach ( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) as $parent_id ) {
				$parent = get_term( $parent_id, 'product_cat' );
				if ( $parent && ! is_wp_error( $parent ) ) {
					array_unshift( $path, $parent->name );
				}
			}
			$options[ (int) $term->term_id ] = implode( ' › ', $path );
		}
		natcasesort( $options );

		if ( $options ) {
			echo '<input type="hidden" name="p[cats_shown]" value="1" />';
			KeyLion_UI::multiselect(
				__( 'Categories', 'keylion' ),
				$options,
				$product ? $product->get_category_ids() : array(),
				'p[cats][%d]',
				array( 'add' => __( 'Add category', 'keylion' ) )
			);
		}
		if ( current_user_can( 'manage_product_terms' ) ) {
			KeyLion_UI::input( 'p[new_cat]', '', __( 'New category', 'keylion' ), __( 'Optional. It is created when you save the product.', 'keylion' ) );
		}
	}

	/**
	 * Set the chosen categories on the product before it is saved.
	 *
	 * @param WC_Product $product Product being saved.
	 * @param array      $p       Unslashed product fields from the form.
	 * @throws Exception When a new category cannot be created.
	 */
	public static function apply( $product, $p ) {
		$new = isset( $p['new_cat'] ) ? trim( sanitize_text_field( $p['new_cat'] ) ) : '';
		if ( empty( $p['cats_shown'] ) && '' === $new ) {
			return;
		}

		$ids = $product->get_category_ids();
		if ( ! empty( $p['cats_shown'] ) ) {
			$ids = array();
			foreach ( isset( $p['cats'] ) && is_array( $p['cats'] ) ? $p['cats'] : array() as $id => $on ) {
				if ( '1' === (string) $on && term_exists( (int) $id, 'product_cat' ) ) {
					$ids[] = (int) $id;
				}
			}
		}

		if ( '' !== $new && current_user_can( 'manage_product_terms' ) ) {
			$term = term_exists( wp_slash( $new ), 'product_cat' );
			if ( ! $term ) {
				$term = wp_insert_term( wp_slash( $new ), 'product_cat' );
			}
			if ( is_wp_error( $term ) ) {
				throw new Exception( $term->get_error_message() );
			}
			$ids[] = (int) $term['term_id'];
		}

		$product->set_category_ids( array_values( array_unique( $ids ) ) );
	}
}
