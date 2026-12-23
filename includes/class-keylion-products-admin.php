<?php
/**
 * The KeyLion product screen: create and edit a WooCommerce product and its license settings in one place.
 * Common fields only; images, SEO and plugin fields stay in the WooCommerce editor ("Open in WooCommerce").
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Products_Admin {

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_pages' ) );
		add_action( 'admin_post_keylion_product_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_keylion_product_archive', array( __CLASS__, 'handle_archive' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'notice_messages' ) );
	}

	public static function notice_messages( $messages ) {
		$messages['archived'] = __( 'Product archived. Existing keys keep working.', 'keylion' );
		return $messages;
	}

	public static function register_pages( $pages ) {
		$pages['products'] = array(
			'title' => __( 'Products', 'keylion' ),
			'cb'    => array( __CLASS__, 'render_list' ),
			'order' => 10,
		);
		$pages['product']  = array(
			'title'  => __( 'Product', 'keylion' ),
			'cb'     => array( __CLASS__, 'render_edit' ),
			'order'  => 11,
			'hidden' => true,
		);
		return $pages;
	}

	private static function inherit_options() {
		return array(
			'inherit' => __( 'Use the store setting', 'keylion' ),
			'yes'     => __( 'Yes', 'keylion' ),
			'no'      => __( 'No', 'keylion' ),
		);
	}

	/* ------------------------------------------------------------------ list */

	public static function render_list() {
		global $wpdb;
		echo '<div class="kl-card kl-card--table"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'Products', 'keylion' ) . '</h2><span class="kl-muted kl-card__sub">' . esc_html__( 'Products you sell with license keys. KeyLion creates and keeps the WooCommerce product in sync.', 'keylion' ) . '</span>';
		$rows = KeyLion_Products::managed();
		echo '<div class="kl-head-actions"><a class="kl-btn kl-btn--primary" href="' . esc_url( KeyLion_Admin::url( 'product' ) ) . '">' . esc_html__( 'Add product', 'keylion' ) . '</a>';
		if ( $rows ) {
			$zero = html_entity_decode( wp_strip_all_tags( wc_price( 0 ) ), ENT_QUOTES, 'UTF-8' );
			/* translators: %s: a zero price, for example $0.00 */
			KeyLion_UI::toggle( 'kl_hide_free', false, sprintf( __( 'Hide %s Product', 'keylion' ), $zero ) );
		}
		echo '</div></div>';

		if ( ! $rows ) {
			KeyLion_UI::empty_state( __( 'No products yet. Add your first one to start selling keys.', 'keylion' ) );
			echo '</div>';
			return;
		}
		echo '<div class="kl-table-wrap"><table class="kl-table"><thead><tr>';
		foreach ( array( __( 'Product', 'keylion' ), __( 'Type', 'keylion' ), __( 'Price', 'keylion' ), __( 'Keys sold', 'keylion' ), __( 'Latest version', 'keylion' ), __( 'Updated', 'keylion' ), '' ) as $heading ) {
			echo '<th>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead>';
		foreach ( KeyLion_Product_Groups::group( $rows ) as $group ) {
		KeyLion_Product_Groups::open( $group, 7 );
			foreach ( $group['rows'] as $row ) {
				$product = wc_get_product( $row['product_id'] );
				if ( ! $product ) {
					continue;
				}
				$sold    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . KeyLion_DB::t( 'licenses' ) . ' WHERE product_id = %d', (int) $row['product_id'] ) ); // phpcs:ignore WordPress.DB
				$version = class_exists( 'KeyLion_Releases', false ) ? KeyLion_Releases::current_version( $row['product_id'] ) : null;
				$price = $product->is_type( 'variable' ) ? $product->get_variation_price( 'max' ) : $product->get_price();
				$free  = is_numeric( $price ) && 0.0 === (float) $price;
				echo '<tr' . ( $free ? ' data-kl-free="1"' : '' ) . '><td><strong>' . esc_html( $product->get_name() ) . '</strong></td>';
				echo '<td>' . esc_html( $product->is_type( 'variable' ) ? __( 'Tiers', 'keylion' ) : __( 'Single price', 'keylion' ) ) . '</td>';
				echo '<td>' . wp_kses_post( $product->get_price_html() ) . '</td>';
				echo '<td>' . esc_html( number_format_i18n( $sold ) ) . '</td>';
				echo '<td>' . ( $version ? esc_html( $version['version'] ) : '&mdash;' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				$modified = $product->get_date_modified();
				echo '<td style="white-space:nowrap">' . ( $modified ? esc_html( wc_format_datetime( $modified ) ) : '&mdash;' ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<a class="kl-btn kl-btn--sm" href="' . esc_url( KeyLion_Admin::url( 'product', array( 'id' => (int) $row['product_id'] ) ) ) . '">' . esc_html__( 'Edit', 'keylion' ) . '</a> ';
				echo '<a class="kl-btn kl-btn--sm" href="' . esc_url( get_edit_post_link( $row['product_id'], 'raw' ) ) . '">' . esc_html__( 'Open in WooCommerce', 'keylion' ) . '</a> ';
				echo '<a class="kl-btn kl-btn--sm kl-btn--danger" data-kl-confirm="' . esc_attr__( 'Archive this product? It is hidden from the shop. Keys already sold keep working.', 'keylion' ) . '" href="' . esc_url( KeyLion_Admin::action_url( 'product_archive', array( 'id' => (int) $row['product_id'] ) ) ) . '">' . esc_html__( 'Archive', 'keylion' ) . '</a>';
				echo '</td></tr>';
			}
		echo '</tbody>';
		}
		echo '</table></div>';
		echo '</div>';
	}

	/* ------------------------------------------------------------------ form */

	/** License fields. $tier = true shows only what a tier can override. */
	public static function render_license_fields( $prefix, $s, $tier = false ) {
		$n = static function ( $key ) use ( $prefix ) {
			return $prefix . '[' . $key . ']';
		};
		if ( ! $tier ) {
			KeyLion_UI::toggle( $n( 'enabled' ), $s['enabled'], __( 'Sell license keys for this product', 'keylion' ) );
			KeyLion_UI::select(
				$n( 'key_source' ),
				$s['key_source'],
				array(
					'generate' => __( 'Generate keys', 'keylion' ),
					'stock'    => __( 'Use imported keys only', 'keylion' ),
					'both'     => __( 'Use imported keys, generate when they run out', 'keylion' ),
				),
				__( 'Key source', 'keylion' )
			);
			KeyLion_UI::input( $n( 'keys_per_purchase' ), $s['keys_per_purchase'], __( 'Keys per purchase', 'keylion' ), '', array( 'type' => 'number', 'min' => 1, 'max' => 100, 'small' => true ) );
		}
		KeyLion_UI::select( $n( 'generator_id' ), $s['generator_id'], KeyLion_Generators::options(), __( 'Key format', 'keylion' ), $tier ? '' : __( 'Create formats under Generators.', 'keylion' ) );
		KeyLion_UI::input( $n( 'activation_limit' ), $s['activation_limit'], __( 'Activation limit (0 = unlimited)', 'keylion' ), '', array( 'type' => 'number', 'min' => 0, 'small' => true ) );
		KeyLion_UI::select(
			$n( 'length_type' ),
			$s['length_type'],
			array(
				'period'   => __( 'Expires after a period', 'keylion' ),
				'lifetime' => __( 'Lifetime (never expires)', 'keylion' ),
				'date'     => __( 'Expires on a fixed date', 'keylion' ),
			),
			__( 'License length', 'keylion' )
		);
		echo '<div class="kl-row" data-kl-depends="' . esc_attr( $n( 'length_type' ) ) . '=period">';
		KeyLion_UI::input( $n( 'length_value' ), $s['length_value'], __( 'Length', 'keylion' ), '', array( 'type' => 'number', 'min' => 1, 'max' => 999, 'small' => true ) );
		KeyLion_UI::select( $n( 'length_unit' ), $s['length_unit'], array( 'day' => __( 'Days', 'keylion' ), 'week' => __( 'Weeks', 'keylion' ), 'month' => __( 'Months', 'keylion' ), 'year' => __( 'Years', 'keylion' ) ), __( 'Unit', 'keylion' ) );
		echo '</div>';
		KeyLion_UI::input( $n( 'length_date' ), $s['length_date'], __( 'Expiry date', 'keylion' ), '', array( 'type' => 'date', 'depends' => $n( 'length_type' ) . '=date' ) );
		if ( ! $tier ) {
			KeyLion_UI::select( $n( 'staging' ), $s['staging'], self::inherit_options(), __( 'Staging and local sites are free', 'keylion' ) );
			KeyLion_UI::input( $n( 'grace_days' ), $s['grace_days'], __( 'Grace period in days (empty = store setting)', 'keylion' ), '', array( 'type' => 'number', 'min' => 0, 'max' => 365, 'small' => true ) );
			KeyLion_UI::select( $n( 'downloads_after_expiry' ), $s['downloads_after_expiry'], self::inherit_options(), __( 'Allow downloads after expiry', 'keylion' ) );
		}
	}

	private static function render_tier( $index, $tier ) {
		$prefix = 't[' . $index . ']';
		echo '<div class="kl-repeat__item"><div class="kl-repeat__bar"><span>' . esc_html__( 'Tier', 'keylion' ) . '</span>';
		echo '<button type="button" class="kl-btn kl-btn--sm kl-btn--danger" data-kl-repeat-remove="1">' . esc_html__( 'Remove', 'keylion' ) . '</button></div>';
		echo '<input type="hidden" name="' . esc_attr( $prefix . '[id]' ) . '" value="' . esc_attr( $tier['id'] ) . '" />';
		if ( ! empty( $tier['needs'] ) ) {
			KeyLion_UI::notice( esc_html__( 'Added in WooCommerce. Fill in its license settings and save; it cannot be sold until then.', 'keylion' ), 'warn' );
		}
		echo '<div class="kl-row">';
		KeyLion_UI::input( $prefix . '[name]', $tier['name'], __( 'Tier name', 'keylion' ), '', array( 'placeholder' => '5 sites' ) );
		KeyLion_UI::input( $prefix . '[price]', $tier['price'], __( 'Price', 'keylion' ), '', array( 'small' => true ) );
		KeyLion_UI::input( $prefix . '[sale_price]', $tier['sale_price'], __( 'Sale price', 'keylion' ), '', array( 'small' => true ) );
		KeyLion_UI::input( $prefix . '[sku]', $tier['sku'], __( 'SKU', 'keylion' ), '', array( 'small' => true ) );
		echo '</div>';
		self::render_license_fields( $prefix . '[s]', $tier['settings'], true );
		echo '</div>';
	}

	private static function blank_tier() {
		return array(
			'id'         => 0,
			'name'       => '',
			'price'      => '',
			'sale_price' => '',
			'sku'        => '',
			'needs'      => false,
			'settings'   => array_merge( KeyLion_Products::defaults(), array( 'enabled' => 1 ) ),
		);
	}

	public static function render_edit() {
		$id      = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$product = $id ? wc_get_product( $id ) : false;
		if ( $id && ! $product ) {
			KeyLion_UI::notice( esc_html__( 'Product not found.', 'keylion' ), 'error' );
			return;
		}
		$is_variable = $product ? $product->is_type( 'variable' ) : false;
		$settings    = $id ? KeyLion_Products::get_settings( $id ) : KeyLion_Products::defaults();
		$downloads   = $product ? $product->get_downloads() : array();
		$download    = $downloads ? reset( $downloads ) : null;

		echo '<p class="kl-backlink"><a class="kl-btn kl-btn--sm" href="' . esc_url( KeyLion_Admin::url( 'products' ) ) . '">&larr; ' . esc_html__( 'All products', 'keylion' ) . '</a>';
		if ( $product ) {
			echo ' <a class="kl-btn kl-btn--sm" href="' . esc_url( get_edit_post_link( $id, 'raw' ) ) . '">' . esc_html__( 'Open in WooCommerce', 'keylion' ) . '</a>';
		}
		echo '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'product_save' );
		echo '<input type="hidden" name="id" value="' . esc_attr( $id ) . '" />';

		echo '<div class="kl-card kl-card--table kl-card--form"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'Product', 'keylion' ) . '</h2></div><div class="kl-card__body kl-form-rows">';
		KeyLion_UI::input( 'p[name]', $product ? $product->get_name() : '', __( 'Name', 'keylion' ), '', array( 'required' => true ) );
		if ( $id ) {
			echo '<p class="kl-muted">' . esc_html( $is_variable ? __( 'This product sells in tiers.', 'keylion' ) : __( 'This product has a single price.', 'keylion' ) ) . '</p>';
			echo '<input type="hidden" name="p[type]" value="' . esc_attr( $is_variable ? 'variable' : 'simple' ) . '" />';
		} else {
			KeyLion_UI::select( 'p[type]', 'simple', array( 'simple' => __( 'Single price', 'keylion' ), 'variable' => __( 'Tiers (for example 1 site, 5 sites, unlimited)', 'keylion' ) ), __( 'How is it sold?', 'keylion' ) );
		}
		KeyLion_UI::textarea( 'p[description]', $product ? $product->get_description() : '', __( 'Description', 'keylion' ), '', array( 'rows' => 4 ) );
		KeyLion_Product_Categories::field( $product );
		if ( ! $is_variable ) {
			echo '<div class="kl-row" data-kl-depends="p[type]=simple">';
			KeyLion_UI::input( 'p[price]', $product ? $product->get_regular_price() : '', __( 'Price', 'keylion' ), '', array( 'small' => true ) );
			KeyLion_UI::input( 'p[sale_price]', $product ? $product->get_sale_price() : '', __( 'Sale price', 'keylion' ), '', array( 'small' => true ) );
			KeyLion_UI::input( 'p[sku]', $product ? $product->get_sku() : '', __( 'SKU', 'keylion' ), '', array( 'small' => true ) );
			echo '</div>';
		}
		KeyLion_UI::input( 'p[download_url]', $download ? $download->get_file() : '', __( 'Download file URL (optional)', 'keylion' ), __( 'A file customers can download after buying. Plugin updates are uploaded under Releases.', 'keylion' ), array( 'type' => 'url' ) );
		echo '</div></div>';

		if ( ! $id || $is_variable ) {
			echo '<div class="kl-card kl-card--table kl-card--form" data-kl-depends="p[type]=variable"' . ( $id ? '' : ' hidden' ) . '><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'Tiers', 'keylion' ) . '</h2></div><div class="kl-card__body kl-card__body--pad">';
			echo '<div data-kl-repeat="1" data-kl-next="' . esc_attr( self::tier_count( $product ) ) . '"><div data-kl-repeat-list="1">';
			$index = 0;
			foreach ( self::tiers_for_form( $product ) as $tier ) {
				self::render_tier( $index++, $tier );
			}
			echo '</div><template data-kl-repeat-template="1">';
			self::render_tier( '__i__', self::blank_tier() );
			echo '</template><button type="button" class="kl-btn" data-kl-repeat-add="1">' . esc_html__( 'Add tier', 'keylion' ) . '</button></div></div></div>';
		}

		echo '<div class="kl-card kl-card--table kl-card--form"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html( $is_variable ? __( 'License settings (defaults for every tier)', 'keylion' ) : __( 'License settings', 'keylion' ) ) . '</h2></div><div class="kl-card__body kl-form-rows">';
		self::render_license_fields( 's', $settings );
		echo '</div></div>';

		echo '<div class="kl-card kl-card--table kl-card--form"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'Software and updates', 'keylion' ) . '</h2></div><div class="kl-card__body kl-form-rows">';
		KeyLion_UI::select( 's[software_type]', $settings['software_type'], array( 'plugin' => __( 'WordPress plugin', 'keylion' ), 'theme' => __( 'WordPress theme', 'keylion' ), 'other' => __( 'Web app or other software (for example Next.js)', 'keylion' ) ), __( 'What do you sell?', 'keylion' ), __( 'Plugins and themes get updates through WordPress. A web app gets licensing only: you deploy updates yourself.', 'keylion' ) );
		KeyLion_UI::input( 's[software_slug]', $settings['software_slug'], __( 'Plugin file or theme folder', 'keylion' ), __( 'For a plugin, the path WordPress uses, for example my-plugin/my-plugin.php. For a theme, its folder name. Not used for a web app.', 'keylion' ) );
		echo '<div class="kl-row">';
		KeyLion_UI::input( 's[requires_wp]', $settings['requires_wp'], __( 'Requires WordPress', 'keylion' ), '', array( 'small' => true ) );
		KeyLion_UI::input( 's[requires_php]', $settings['requires_php'], __( 'Requires PHP', 'keylion' ), '', array( 'small' => true ) );
		KeyLion_UI::input( 's[tested_wp]', $settings['tested_wp'], __( 'Tested up to', 'keylion' ), '', array( 'small' => true ) );
		echo '</div></div></div>';

		$others = self::other_products( $id );
		if ( $others ) {
			echo '<div class="kl-card kl-card--table kl-card--form"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'What this key also unlocks', 'keylion' ) . '</h2></div><div class="kl-card__body kl-form-rows"><p class="kl-muted">' . esc_html__( 'Add-ons or other products covered by this license (used for passes and KeyLion Pro).', 'keylion' ) . '</p>';
			KeyLion_Unlocks::render( $others, $settings['covers'] );
			echo '</div></div>';
		}

		echo '<p class="kl-actions-end"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save product', 'keylion' ) . '</button></p></form>';
	}

	private static function other_products( $exclude ) {
		$out = array();
		foreach ( KeyLion_Products::managed() as $row ) {
			if ( (int) $row['product_id'] === (int) $exclude ) {
				continue;
			}
			$p = wc_get_product( $row['product_id'] );
			if ( $p ) {
				$out[ (int) $row['product_id'] ] = $p->get_name();
			}
		}
		return $out;
	}

	private static function tier_count( $product ) {
		return count( self::tiers_for_form( $product ) );
	}

	private static function tiers_for_form( $product ) {
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return array( self::blank_tier() );
		}
		$tiers = array();
		foreach ( $product->get_children() as $vid ) {
			$variation = wc_get_product( $vid );
			if ( ! $variation || 'private' === $variation->get_status() ) {
				continue;
			}
			$row         = KeyLion_Products::row( $vid );
			$attributes  = array_values( $variation->get_attributes() );
			$tiers[]     = array(
				'id'         => $vid,
				'name'       => $attributes ? (string) $attributes[0] : $variation->get_name(),
				'price'      => $variation->get_regular_price(),
				'sale_price' => $variation->get_sale_price(),
				'sku'        => $variation->get_sku(),
				'needs'      => ! $row || 'needs_settings' === $row['status'],
				'settings'   => KeyLion_Products::get_settings( $vid ),
			);
		}
		return $tiers ? $tiers : array( self::blank_tier() );
	}

	/* -------------------------------------------------------------- handlers */

	private static function fail( $message, $id = 0 ) {
		KeyLion_Admin::redirect( 'product', array_filter( array( 'id' => $id, 'kl_error' => rawurlencode( $message ) ) ) );
	}

	public static function handle_save() {
		KeyLion_Admin::verify( 'product_save' );
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$p    = isset( $_POST['p'] ) && is_array( $_POST['p'] ) ? wp_unslash( $_POST['p'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		$s    = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		$tiers = isset( $_POST['t'] ) && is_array( $_POST['t'] ) ? wp_unslash( $_POST['t'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput

		$name = isset( $p['name'] ) ? sanitize_text_field( $p['name'] ) : '';
		if ( '' === $name ) {
			self::fail( __( 'Give the product a name.', 'keylion' ), $id );
		}
		$type = ( isset( $p['type'] ) && 'variable' === $p['type'] ) ? 'variable' : 'simple';

		try {
			if ( $id ) {
				$product = wc_get_product( $id );
				if ( ! $product ) {
					self::fail( __( 'Product not found.', 'keylion' ) );
				}
				$type = $product->is_type( 'variable' ) ? 'variable' : 'simple';
			} else {
				$product = 'variable' === $type ? new WC_Product_Variable() : new WC_Product_Simple();
			}

			$product->set_name( $name );
			$product->set_description( isset( $p['description'] ) ? wp_kses_post( $p['description'] ) : '' );
			if ( ! $id ) {
				$product->set_status( 'publish' ); // An existing product keeps its status.
			}
			$product->set_virtual( true );
			if ( 'simple' === $type ) {
				$product->set_regular_price( isset( $p['price'] ) ? wc_format_decimal( $p['price'] ) : '' );
				$product->set_sale_price( isset( $p['sale_price'] ) ? wc_format_decimal( $p['sale_price'] ) : '' );
				if ( isset( $p['sku'] ) && '' !== $p['sku'] ) {
					$product->set_sku( wc_clean( $p['sku'] ) );
				}
			}
			$url = isset( $p['download_url'] ) ? esc_url_raw( $p['download_url'] ) : '';
			if ( $url ) {
				$download = new WC_Product_Download();
				$download->set_name( $name );
				$download->set_id( md5( $url ) );
				$download->set_file( $url );
				$product->set_downloadable( true );
				$product->set_downloads( array( $download ) );
			} else {
				$product->set_downloadable( false );
				$product->set_downloads( array() );
			}

			if ( 'variable' === $type ) {
				$names = array();
				foreach ( $tiers as $tier ) {
					if ( ! empty( $tier['name'] ) ) {
						$names[] = sanitize_text_field( $tier['name'] );
					}
				}
				if ( ! $names ) {
					self::fail( __( 'Add at least one tier.', 'keylion' ), $id );
				}
				$attribute = new WC_Product_Attribute();
				$attribute->set_name( 'License' );
				$attribute->set_options( array_values( array_unique( $names ) ) );
				$attribute->set_position( 0 );
				$attribute->set_visible( true );
				$attribute->set_variation( true );
				$product->set_attributes( array( $attribute ) );
			}

			KeyLion_Product_Categories::apply( $product, $p );
			$product_id = $product->save();
			$settings   = KeyLion_Products::sanitize_settings( $s );
			KeyLion_Products::save_settings( $product_id, $settings, 0, 'active' );

			if ( 'variable' === $type ) {
				self::save_tiers( $product_id, $tiers, $settings );
			}
		} catch ( Exception $e ) {
			self::fail( $e->getMessage(), $id );
		}

		KeyLion_Logger::log( 'info', 'activity', 'Product saved in KeyLion', array( 'product' => $product_id ) );
		KeyLion_Admin::redirect( 'product', array( 'id' => $product_id, 'kl_notice' => 'saved' ) );
	}

	/** Write each tier as a WooCommerce variation; tiers removed in the form are archived, not deleted. */
	private static function save_tiers( $product_id, $tiers, $parent_settings ) {
		$parent   = new WC_Product_Variable( $product_id );
		$existing = array_map( 'intval', $parent->get_children() );
		$seen     = array();

		foreach ( $tiers as $tier ) {
			$name = isset( $tier['name'] ) ? sanitize_text_field( $tier['name'] ) : '';
			if ( '' === $name ) {
				continue;
			}
			$vid       = isset( $tier['id'] ) ? absint( $tier['id'] ) : 0;
			$variation = ( $vid && in_array( $vid, $existing, true ) ) ? new WC_Product_Variation( $vid ) : new WC_Product_Variation();
			$variation->set_parent_id( $product_id );
			$variation->set_attributes( array( 'license' => $name ) );
			$variation->set_regular_price( isset( $tier['price'] ) ? wc_format_decimal( $tier['price'] ) : '' );
			$variation->set_sale_price( isset( $tier['sale_price'] ) ? wc_format_decimal( $tier['sale_price'] ) : '' );
			if ( isset( $tier['sku'] ) && '' !== $tier['sku'] ) {
				$variation->set_sku( wc_clean( $tier['sku'] ) );
			}
			$variation->set_status( 'publish' );
			$variation->set_virtual( true );
			$variation->set_manage_stock( false );
			$saved_id = $variation->save();
			$seen[]   = $saved_id;

			$tier_settings = KeyLion_Products::sanitize_settings( array_merge( $parent_settings, isset( $tier['s'] ) && is_array( $tier['s'] ) ? $tier['s'] : array() ) );
			$tier_settings['covers'] = $parent_settings['covers']; // Already a clean list of IDs.
			KeyLion_Products::save_settings( $saved_id, $tier_settings, $product_id, 'active' );
		}

		foreach ( $existing as $vid ) {
			if ( in_array( $vid, $seen, true ) ) {
				continue;
			}
			$old = wc_get_product( $vid );
			if ( $old ) {
				$old->set_status( 'private' );
				$old->save();
			}
			KeyLion_Products::set_status( $vid, 'archived' );
		}

		WC_Product_Variable::sync( $product_id );
		wc_delete_product_transients( $product_id );
	}

	public static function handle_archive() {
		KeyLion_Admin::verify( 'product_archive' );
		$id      = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$product = $id ? wc_get_product( $id ) : false;
		if ( $product ) {
			$product->set_status( 'draft' );
			$product->save();
			KeyLion_Products::set_status( $id, 'archived' );
			foreach ( KeyLion_Products::tiers_of( $id ) as $tier ) {
				KeyLion_Products::set_status( $tier['product_id'], 'archived' );
			}
		}
		KeyLion_Admin::redirect( 'products', array( 'kl_notice' => 'archived' ) );
	}
}
