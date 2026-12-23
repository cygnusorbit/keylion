<?php
/**
 * Header search across KeyLion: pages, licenses, sites, products, releases, generators and logs.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Search {

	const LIMIT = 5;

	public static function boot() {
		add_action( 'keylion_header_actions', array( __CLASS__, 'render' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		add_action( 'wp_ajax_keylion_search', array( __CLASS__, 'ajax' ) );
	}

	public static function assets() {
		if ( ! KeyLion_Admin::is_keylion_screen() ) {
			return;
		}
		wp_enqueue_style( 'keylion-search', KEYLION_URL . 'assets/css/search.css', array( 'keylion-admin' ), KEYLION_VERSION );
		wp_enqueue_script( 'keylion-search', KEYLION_URL . 'assets/js/search.js', array(), KEYLION_VERSION, true );
		wp_localize_script(
			'keylion-search',
			'keylionSearch',
			array(
				'url'   => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'keylion_search' ),
				'none'  => __( 'No results', 'keylion' ),
				'error' => __( 'Search failed. Reload the page and try again.', 'keylion' ),
			)
		);
	}

	public static function render() {
		echo '<div class="kl-gsearch" role="search">';
		echo '<input type="search" class="kl-input kl-gsearch__input" autocomplete="off" placeholder="' . esc_attr__( 'Search KeyLion...', 'keylion' ) . '" aria-label="' . esc_attr__( 'Search KeyLion', 'keylion' ) . '" aria-controls="kl-gsearch-results" />';
		echo '<div class="kl-gsearch__results" id="kl-gsearch-results" aria-live="polite" hidden></div></div>';
	}

	public static function ajax() {
		check_ajax_referer( 'keylion_search', 'nonce' );
		if ( ! current_user_can( KeyLion_Admin::cap() ) ) {
			wp_send_json_error( null, 403 );
		}
		$q = isset( $_GET['q'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : '';
		if ( strlen( $q ) < 2 ) {
			wp_send_json_success( array() );
		}

		$products = self::product_names();
		$matches  = array();
		foreach ( $products as $id => $name ) {
			if ( false !== stripos( $name, $q ) ) {
				$matches[] = $id;
			}
		}

		$groups = array(
			__( 'Pages', 'keylion' )      => self::pages( $q ),
			__( 'Products', 'keylion' )   => self::products( $matches, $products ),
			__( 'Licenses', 'keylion' )   => self::licenses( $q, $matches, $products ),
			__( 'Sites', 'keylion' )      => self::sites( $q ),
			__( 'Releases', 'keylion' )   => self::releases( $q, $matches, $products ),
			__( 'Generators', 'keylion' ) => self::generators( $q ),
			__( 'Logs', 'keylion' )       => self::logs( $q ),
		);

		$out = array();
		foreach ( $groups as $label => $items ) {
			if ( $items ) {
				$out[] = array( 'label' => $label, 'items' => $items );
			}
		}
		wp_send_json_success( $out );
	}

	private static function item( $title, $meta, $url ) {
		return array(
			'title' => html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ),
			'meta'  => html_entity_decode( (string) $meta, ENT_QUOTES, 'UTF-8' ),
			'url'   => html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' ),
		);
	}

	/** Product id => name for every product KeyLion manages (tiers are part of their parent). */
	private static function product_names() {
		$out = array();
		foreach ( KeyLion_Products::managed() as $row ) {
			$name = get_the_title( (int) $row['product_id'] );
			if ( '' !== $name ) {
				$out[ (int) $row['product_id'] ] = $name;
			}
		}
		return $out;
	}

	private static function pages( $q ) {
		$out = array();
		foreach ( KeyLion_Admin::pages() as $slug => $page ) {
			if ( empty( $page['hidden'] ) && false !== stripos( $page['title'], $q ) ) {
				$out[] = self::item( $page['title'], '', KeyLion_Admin::url( $slug ) );
			}
		}
		return array_slice( $out, 0, self::LIMIT );
	}

	private static function products( $matches, $products ) {
		$out = array();
		foreach ( array_slice( $matches, 0, self::LIMIT ) as $id ) {
			$out[] = self::item( $products[ $id ], '', KeyLion_Admin::url( 'product', array( 'id' => $id ) ) );
		}
		return $out;
	}

	private static function like( $q ) {
		global $wpdb;
		return '%' . $wpdb->esc_like( $q ) . '%';
	}

	private static function licenses( $q, $matches, $products ) {
		global $wpdb;
		$where = array( 'email LIKE %s', 'key_hint LIKE %s', 'key_hash = %s' );
		$vals  = array( self::like( $q ), self::like( $q ), KeyLion_Crypto::hash_key( $q ) );
		if ( ctype_digit( $q ) ) {
			$where[] = 'order_id = %d OR id = %d';
			$vals[]  = (int) $q;
			$vals[]  = (int) $q;
		}
		if ( $matches ) {
			$where[] = 'product_id IN (' . implode( ',', array_fill( 0, count( $matches ), '%d' ) ) . ')';
			$vals    = array_merge( $vals, $matches );
		}
		$vals[] = self::LIMIT;
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'licenses' ) . ' WHERE ' . implode( ' OR ', $where ) . ' ORDER BY id DESC LIMIT %d', $vals ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out    = array();
		foreach ( (array) $rows as $row ) {
			$meta = array_filter(
				array(
					isset( $products[ (int) $row['product_id'] ] ) ? $products[ (int) $row['product_id'] ] : '',
					(int) $row['order_id'] ? '#' . (int) $row['order_id'] : '',
					ucfirst( KeyLion_Licenses::effective_status( $row ) ),
				)
			);
			$title = ( $row['email'] ? $row['email'] : '#' . (int) $row['id'] ) . ( $row['key_hint'] ? ' ••••' . $row['key_hint'] : '' );
			$out[] = self::item( $title, implode( ' · ', $meta ), KeyLion_Admin::url( 'license', array( 'id' => (int) $row['id'] ) ) );
		}
		return $out;
	}

	private static function sites( $q ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT license_id, site_url, status FROM ' . KeyLion_DB::t( 'activations' ) . ' WHERE site_url LIKE %s OR label LIKE %s ORDER BY id DESC LIMIT %d', self::like( $q ), self::like( $q ), self::LIMIT ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = self::item( $row['site_url'], ucfirst( $row['status'] ), KeyLion_Admin::url( 'license', array( 'id' => (int) $row['license_id'] ) ) );
		}
		return $out;
	}

	private static function releases( $q, $matches, $products ) {
		global $wpdb;
		$where = array( 'version LIKE %s' );
		$vals  = array( self::like( $q ) );
		if ( $matches ) {
			$where[] = 'product_id IN (' . implode( ',', array_fill( 0, count( $matches ), '%d' ) ) . ')';
			$vals    = array_merge( $vals, $matches );
		}
		$vals[] = self::LIMIT;
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, version, is_current FROM ' . KeyLion_DB::t( 'versions' ) . ' WHERE ' . implode( ' OR ', $where ) . ' ORDER BY id DESC LIMIT %d', $vals ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out    = array();
		foreach ( (array) $rows as $row ) {
			$id = (int) $row['product_id'];
			if ( isset( $products[ $id ] ) ) {
				$out[] = self::item( $products[ $id ] . ' ' . $row['version'], $row['is_current'] ? __( 'Current', 'keylion' ) : '', KeyLion_Admin::url( 'releases', array( 'product_id' => $id ) ) );
			}
		}
		return $out;
	}

	private static function generators( $q ) {
		$out = array();
		foreach ( KeyLion_Generators::all() as $row ) {
			if ( false !== stripos( $row['name'], $q ) ) {
				$out[] = self::item( $row['name'], '', KeyLion_Admin::url( 'generators' ) );
			}
		}
		return array_slice( $out, 0, self::LIMIT );
	}

	private static function logs( $q ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT message, created_at FROM ' . KeyLion_DB::t( 'logs' ) . ' WHERE message LIKE %s ORDER BY id DESC LIMIT %d', self::like( $q ), self::LIMIT ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = self::item( $row['message'], $row['created_at'] . ' UTC', KeyLion_Admin::url( 'logs' ) );
		}
		return $out;
	}
}
