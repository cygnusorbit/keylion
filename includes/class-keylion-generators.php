<?php
/**
 * Key generators: named key-format templates plus the generator itself.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Generators {

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_action( 'admin_post_keylion_generator_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_keylion_generator_delete', array( __CLASS__, 'handle_delete' ) );
	}

	public static function charsets() {
		return array(
			'alnum_upper' => array( 'label' => __( 'Letters and numbers, no look-alikes (A-Z, 2-9)', 'keylion' ), 'chars' => 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789' ),
			'alnum'       => array( 'label' => __( 'Letters and numbers (a-z, A-Z, 0-9)', 'keylion' ), 'chars' => 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789' ),
			'hex'         => array( 'label' => __( 'Hexadecimal (0-9, A-F)', 'keylion' ), 'chars' => '0123456789ABCDEF' ),
			'numeric'     => array( 'label' => __( 'Numbers only', 'keylion' ), 'chars' => '0123456789' ),
			'custom'      => array( 'label' => __( 'Custom characters', 'keylion' ), 'chars' => '' ),
		);
	}

	public static function default_format() {
		return array(
			'charset'     => 'alnum_upper',
			'custom'      => '',
			'chunks'      => 4,
			'chunk_len'   => 4,
			'separator'   => '-',
			'prefix'      => '',
			'suffix'      => '',
		);
	}

	/** Clamp and clean a format array so a bad value can never reach the generator. */
	public static function normalize( $format ) {
		$f   = wp_parse_args( is_array( $format ) ? $format : array(), self::default_format() );
		$set = self::charsets();
		return array(
			'charset'   => isset( $set[ $f['charset'] ] ) ? $f['charset'] : 'alnum_upper',
			'custom'    => substr( preg_replace( '/\s+/', '', (string) $f['custom'] ), 0, 128 ),
			'chunks'    => min( 16, max( 1, (int) $f['chunks'] ) ),
			'chunk_len' => min( 16, max( 2, (int) $f['chunk_len'] ) ),
			'separator' => substr( preg_replace( '/[^A-Za-z0-9_.:\-]/', '', (string) $f['separator'] ), 0, 3 ),
			'prefix'    => substr( preg_replace( '/[^A-Za-z0-9_.:\-]/', '', (string) $f['prefix'] ), 0, 16 ),
			'suffix'    => substr( preg_replace( '/[^A-Za-z0-9_.:\-]/', '', (string) $f['suffix'] ), 0, 16 ),
		);
	}

	private static function chars_for( $f ) {
		$set   = self::charsets();
		$chars = 'custom' === $f['charset'] ? count_chars( $f['custom'], 3 ) : $set[ $f['charset'] ]['chars'];
		if ( strlen( $chars ) < 2 ) {
			$chars = $set['alnum_upper']['chars'];
		}
		return $chars;
	}

	/**
	 * Make one key, for example PRO-8K2M-X7QD-4WNC-J9TP.
	 *
	 * @param array $format Generator format.
	 * @return string
	 */
	public static function generate( $format = array() ) {
		$f     = self::normalize( $format );
		$chars = self::chars_for( $f );
		$max   = strlen( $chars ) - 1;
		$parts = array();
		if ( '' !== $f['prefix'] ) {
			$parts[] = $f['prefix'];
		}
		for ( $c = 0; $c < $f['chunks']; $c++ ) {
			$chunk = '';
			for ( $i = 0; $i < $f['chunk_len']; $i++ ) {
				$chunk .= $chars[ random_int( 0, $max ) ];
			}
			$parts[] = $chunk;
		}
		if ( '' !== $f['suffix'] ) {
			$parts[] = $f['suffix'];
		}
		return implode( $f['separator'], $parts );
	}

	public static function all() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . KeyLion_DB::t( 'generators' ) . ' ORDER BY name ASC', ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . KeyLion_DB::t( 'generators' ) . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $row ? $row : null;
	}

	/** Format for a generator id, falling back to the default. */
	public static function format_for( $id ) {
		$row = $id ? self::get( $id ) : null;
		if ( $row ) {
			$decoded = json_decode( (string) $row['format'], true );
			return self::normalize( $decoded );
		}
		return self::default_format();
	}

	public static function options() {
		$out = array( 0 => __( 'Default format', 'keylion' ) );
		foreach ( self::all() as $row ) {
			$out[ (int) $row['id'] ] = $row['name'];
		}
		return $out;
	}

	public static function register_page( $pages ) {
		$pages['generators'] = array(
			'title' => __( 'Generators', 'keylion' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 40,
		);
		return $pages;
	}

	public static function handle_save() {
		KeyLion_Admin::verify( 'generator_save' );
		global $wpdb;
		$id     = isset( $_POST['generator_id'] ) ? (int) $_POST['generator_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$name   = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$format = isset( $_POST['format'] ) && is_array( $_POST['format'] ) ? self::normalize( wp_unslash( $_POST['format'] ) ) : self::default_format(); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		if ( '' === $name ) {
			KeyLion_Admin::redirect( 'generators', array( 'kl_error' => rawurlencode( __( 'Give the generator a name.', 'keylion' ) ) ) );
		}
		$data = array(
			'name'   => $name,
			'format' => wp_json_encode( $format ),
		);
		if ( $id && self::get( $id ) ) {
			$wpdb->update( KeyLion_DB::t( 'generators' ), $data, array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		} else {
			$data['created_at'] = KeyLion_DB::now();
			$wpdb->insert( KeyLion_DB::t( 'generators' ), $data, array( '%s', '%s', '%s' ) ); // phpcs:ignore WordPress.DB
		}
		KeyLion_Admin::redirect( 'generators', array( 'kl_notice' => 'saved' ) );
	}

	public static function handle_delete() {
		KeyLion_Admin::verify( 'generator_delete' );
		global $wpdb;
		$id = isset( $_GET['generator_id'] ) ? (int) $_GET['generator_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $id ) {
			$wpdb->delete( KeyLion_DB::t( 'generators' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		}
		KeyLion_Admin::redirect( 'generators', array( 'kl_notice' => 'deleted' ) );
	}

	public static function render_page() {
		$edit_id = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$editing = $edit_id ? self::get( $edit_id ) : null;
		$format  = $editing ? self::format_for( $edit_id ) : self::default_format();
		$rows    = self::all();
		$total   = count( (array) $rows );
		$per     = KeyLion_UI::per_page( 10 );
		$page    = KeyLion_UI::clamp_page( KeyLion_UI::page_number(), $total, $per );
		$rows    = KeyLion_UI::slice( $rows, $page, $per );

		echo '<div class="kl-card kl-card--table"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'Key formats', 'keylion' ) . '</h2></div>';
		if ( ! $rows ) {
			KeyLion_UI::empty_state( __( 'No generators yet. Products use the default format until you add one.', 'keylion' ) );
		} else {
			echo '<div class="kl-table-wrap"><table class="kl-table"><thead><tr><th>' . esc_html__( 'Name', 'keylion' ) . '</th><th>' . esc_html__( 'Example', 'keylion' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				echo '<tr><td>' . esc_html( $row['name'] ) . '</td><td><code class="kl-code">' . esc_html( self::generate( self::format_for( $row['id'] ) ) ) . '</code></td><td>';
				echo '<a class="kl-btn kl-btn--sm" href="' . esc_url( KeyLion_Admin::url( 'generators', array( 'edit' => (int) $row['id'] ) ) ) . '">' . esc_html__( 'Edit', 'keylion' ) . '</a> ';
				echo '<a class="kl-btn kl-btn--sm kl-btn--danger" data-kl-confirm="' . esc_attr__( 'Delete this generator? Products that use it fall back to the default format.', 'keylion' ) . '" href="' . esc_url( KeyLion_Admin::action_url( 'generator_delete', array( 'generator_id' => (int) $row['id'] ) ) ) . '">' . esc_html__( 'Delete', 'keylion' ) . '</a>';
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
			KeyLion_UI::pager( $total, $page, $per );
		}
		echo '</div>';

		echo '<div class="kl-card kl-card--table kl-card--form"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html( $editing ? __( 'Edit generator', 'keylion' ) : __( 'Add generator', 'keylion' ) ) . '</h2></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'generator_save' );
		echo '<input type="hidden" name="generator_id" value="' . esc_attr( $edit_id ) . '" />';
		echo '<div class="kl-card__body kl-card__body--pad kl-genform">';
		KeyLion_UI::input( 'name', $editing ? $editing['name'] : '', __( 'Name', 'keylion' ), '', array( 'required' => true ) );
		self::render_format_fields( 'format', $format );
		echo '</div><div class="kl-card__footer kl-card__footer--end"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save generator', 'keylion' ) . '</button></div>';
		echo '</form></div>';
	}

	/** The format fields, reused by the product screen. */
	public static function render_format_fields( $prefix, $format ) {
		$options = array();
		foreach ( self::charsets() as $key => $set ) {
			$options[ $key ] = $set['label'];
		}
		KeyLion_UI::select( $prefix . '[charset]', $format['charset'], $options, __( 'Characters', 'keylion' ) );
		KeyLion_UI::input( $prefix . '[custom]', $format['custom'], __( 'Custom characters', 'keylion' ), '', array( 'depends' => $prefix . '[charset]=custom' ) );
		echo '<div class="kl-row">';
		KeyLion_UI::input( $prefix . '[chunks]', $format['chunks'], __( 'Chunks', 'keylion' ), '', array( 'type' => 'number', 'min' => 1, 'max' => 16, 'small' => true ) );
		KeyLion_UI::input( $prefix . '[chunk_len]', $format['chunk_len'], __( 'Characters per chunk', 'keylion' ), '', array( 'type' => 'number', 'min' => 2, 'max' => 16, 'small' => true ) );
		KeyLion_UI::input( $prefix . '[separator]', $format['separator'], __( 'Separator', 'keylion' ), '', array( 'small' => true, 'maxlength' => 3 ) );
		KeyLion_UI::input( $prefix . '[prefix]', $format['prefix'], __( 'Prefix', 'keylion' ), '', array( 'small' => true, 'maxlength' => 16 ) );
		KeyLion_UI::input( $prefix . '[suffix]', $format['suffix'], __( 'Suffix', 'keylion' ), '', array( 'small' => true, 'maxlength' => 16 ) );
		echo '</div>';
		echo '<p class="kl-muted">' . esc_html__( 'Example:', 'keylion' ) . ' <code class="kl-code">' . esc_html( self::generate( $format ) ) . '</code></p>';
	}
}
