<?php
/**
 * Admin screens for licenses.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Licenses_Admin {

	const PER_PAGE = 20;

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_pages' ) );
		foreach ( array( 'license_create', 'license_save', 'license_status', 'license_delete', 'license_unflag', 'activation_remove', 'activation_toggle' ) as $action ) {
			add_action( 'admin_post_keylion_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	public static function register_pages( $pages ) {
		$pages['licenses'] = array(
			'title' => __( 'Licenses', 'keylion' ),
			'cb'    => array( __CLASS__, 'render_list' ),
			'order' => 20,
		);
		$pages['license']  = array(
			'title'  => __( 'License', 'keylion' ),
			'cb'     => array( __CLASS__, 'render_detail' ),
			'order'  => 21,
			'hidden' => true,
		);
		return $pages;
	}

	/* --------------------------------------------------------------- helpers */

	private static function post( $key, $default = '' ) {
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $default; // phpcs:ignore WordPress.Security.NonceVerification
	}

	private static function request_id( $key = 'id' ) {
		return isset( $_REQUEST[ $key ] ) ? absint( $_REQUEST[ $key ] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	}

	private static function date_to_utc( $date ) {
		$ts = strtotime( $date . ' 23:59:59 UTC' );
		return $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : null;
	}

	private static function product_name( $product_id, $variation_id = 0 ) {
		$id      = $variation_id ? $variation_id : $product_id;
		$product = $id ? wc_get_product( $id ) : false;
		return $product ? wp_strip_all_tags( $product->get_name() ) : ( $id ? '#' . $id : '' );
	}

	private static function product_options() {
		$out      = array( 0 => __( 'No product', 'keylion' ) );
		$products = wc_get_products( array( 'limit' => 300, 'status' => 'publish', 'orderby' => 'title', 'order' => 'ASC' ) );
		foreach ( $products as $product ) {
			$out[ $product->get_id() ] = wp_strip_all_tags( $product->get_name() );
		}
		return $out;
	}

	private static function order_link( $order_id ) {
		if ( ! $order_id ) {
			return '';
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return '#' . (int) $order_id;
		}
		return '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>';
	}

	private static function fmt_date( $utc ) {
		return $utc ? esc_html( get_date_from_gmt( $utc, get_option( 'date_format' ) ) ) : esc_html__( 'Lifetime', 'keylion' );
	}

	/* ------------------------------------------------------------------ list */

	public static function render_list() {
		global $wpdb;
		$table  = KeyLion_DB::t( 'licenses' );
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$per    = KeyLion_UI::per_page( self::PER_PAGE );
		$page   = KeyLion_UI::page_number();
		$now    = KeyLion_DB::now();

		$where = array( '1=1' );
		$vals  = array();
		if ( 'disabled' === $status ) {
			$where[] = "status = 'disabled'";
		} elseif ( 'expired' === $status ) {
			$where[] = "status <> 'disabled' AND ( status = 'expired' OR ( expires_at IS NOT NULL AND expires_at < %s ) )";
			$vals[]  = $now;
		} elseif ( in_array( $status, array( 'inactive', 'active' ), true ) ) {
			$where[] = "status = %s AND ( expires_at IS NULL OR expires_at >= %s )";
			$vals[]  = $status;
			$vals[]  = $now;
		}
		if ( '' !== $search ) {
			$where[] = '( email LIKE %s OR key_hash = %s OR order_id = %d OR id = %d )';
			$vals[]  = '%' . $wpdb->esc_like( $search ) . '%';
			$vals[]  = KeyLion_Crypto::hash_key( $search );
			$vals[]  = absint( $search );
			$vals[]  = absint( $search );
		}
		$sql_where = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$sql_where}"; // phpcs:ignore WordPress.DB.PreparedSQL
		$total     = (int) ( $vals ? $wpdb->get_var( $wpdb->prepare( $count_sql, $vals ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB
		$page      = KeyLion_UI::clamp_page( $page, $total, $per );
		$rows_sql  = "SELECT * FROM {$table} WHERE {$sql_where} ORDER BY id DESC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL
		$rows      = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $vals, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB

		echo '<div class="kl-card kl-card--table"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'All licenses', 'keylion' ) . '</h2><div class="kl-card__tools"><form method="get" class="kl-toolbar__actions"><input type="hidden" name="page" value="keylion-licenses" />';
		echo '<input class="kl-input" type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Email, key or order number', 'keylion' ) . '" /> ';
		echo '<select class="kl-select" name="status" onchange="this.form.submit()">';
		$options = array( '' => __( 'All statuses', 'keylion' ), 'inactive' => __( 'Inactive', 'keylion' ), 'active' => __( 'Active', 'keylion' ), 'expired' => __( 'Expired', 'keylion' ), 'disabled' => __( 'Disabled', 'keylion' ) );
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $status, $value, false ) . '>' . esc_html( $label ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</select> <button class="kl-btn" type="submit">' . esc_html__( 'Search', 'keylion' ) . '</button></form>';
		echo '<div class="kl-toolbar__actions"><button type="button" class="kl-btn kl-btn--primary" data-kl-open="kl-new-license">' . esc_html__( 'Add license', 'keylion' ) . '</button>';
		do_action( 'keylion_licenses_toolbar' );
		echo '</div></div></div>';

		if ( ! $rows ) {
			KeyLion_UI::empty_state( __( 'No licenses found.', 'keylion' ) );
		} else {
			echo '<div class="kl-table-wrap"><table class="kl-table"><thead><tr>';
			foreach ( array( __( 'Key', 'keylion' ), __( 'Customer', 'keylion' ), __( 'Product', 'keylion' ), __( 'Status', 'keylion' ), __( 'Expires', 'keylion' ), __( 'Sites', 'keylion' ), __( 'Order', 'keylion' ), '' ) as $heading ) {
				echo '<th>' . esc_html( $heading ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			$obscure = KeyLion_Settings::on( 'obscure_keys' );
			foreach ( $rows as $row ) {
				$eff   = KeyLion_Licenses::effective_status( $row );
				$limit = (int) $row['activation_limit'];
				echo '<tr><td>';
				KeyLion_UI::key( KeyLion_Licenses::key_of( $row ), $obscure );
				if ( $row['flagged'] ) {
					echo ' ' . KeyLion_UI::badge( 'bad', __( 'Flagged', 'keylion' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</td><td>' . esc_html( $row['email'] ) . '</td>';
				echo '<td>' . esc_html( self::product_name( $row['product_id'], $row['variation_id'] ) ) . '</td>';
				echo '<td>' . KeyLion_UI::badge( $eff ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<td>' . self::fmt_date( $row['expires_at'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<td>' . esc_html( KeyLion_Licenses::slots_used( $row['id'] ) . ' / ' . ( $limit ? $limit : '∞' ) ) . '</td>';
				echo '<td>' . self::order_link( $row['order_id'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<td><a class="kl-btn kl-btn--sm" href="' . esc_url( KeyLion_Admin::url( 'license', array( 'id' => (int) $row['id'] ) ) ) . '">' . esc_html__( 'Open', 'keylion' ) . '</a></td></tr>';
			}
			echo '</tbody></table></div>';
			KeyLion_UI::pager( $total, $page, $per );
		}
		echo '</div>';

		self::render_create_modal();
	}

	private static function render_create_modal() {
		KeyLion_UI::modal_start( 'kl-new-license', __( 'Add a license', 'keylion' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'license_create' );
		KeyLion_UI::input( 'email', '', __( 'Customer email', 'keylion' ), '', array( 'type' => 'email', 'required' => true ) );
		KeyLion_UI::select( 'product_id', 0, self::product_options(), __( 'Product', 'keylion' ) );
		KeyLion_UI::input( 'activation_limit', 1, __( 'Activation limit (0 = unlimited)', 'keylion' ), '', array( 'type' => 'number', 'min' => 0, 'small' => true ) );
		KeyLion_UI::toggle( 'lifetime', 0, __( 'Lifetime license', 'keylion' ) );
		KeyLion_UI::input( 'expires', gmdate( 'Y-m-d', strtotime( '+1 year' ) ), __( 'Expires on', 'keylion' ), '', array( 'type' => 'date', 'depends' => 'lifetime=0' ) );
		KeyLion_UI::input( 'custom_key', '', __( 'Key (leave empty to generate one)', 'keylion' ) );
		echo '<div class="kl-modal__actions"><button type="button" class="kl-btn" data-kl-close="1">' . esc_html__( 'Cancel', 'keylion' ) . '</button><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Create license', 'keylion' ) . '</button></div></form>';
		KeyLion_UI::modal_end();
	}

	/* ---------------------------------------------------------------- detail */

	public static function render_detail() {
		$license = KeyLion_Licenses::get( self::request_id() );
		if ( ! $license ) {
			KeyLion_UI::notice( esc_html__( 'License not found.', 'keylion' ), 'error' );
			echo '<p><a class="kl-btn" href="' . esc_url( KeyLion_Admin::url( 'licenses' ) ) . '">' . esc_html__( 'Back to licenses', 'keylion' ) . '</a></p>';
			return;
		}
		$id     = (int) $license['id'];
		$status = KeyLion_Licenses::effective_status( $license );
		$key    = KeyLion_Licenses::key_of( $license );

		echo '<p class="kl-backlink"><a class="kl-btn kl-btn--sm" href="' . esc_url( KeyLion_Admin::url( 'licenses' ) ) . '">&larr; ' . esc_html__( 'All licenses', 'keylion' ) . '</a></p>';

		ob_start();
		if ( 'disabled' === $license['status'] ) {
			echo '<a class="kl-btn kl-btn--primary" href="' . esc_url( KeyLion_Admin::action_url( 'license_status', array( 'id' => $id, 'to' => 'inactive' ) ) ) . '">' . esc_html__( 'Enable license', 'keylion' ) . '</a>';
		} else {
			echo '<a class="kl-btn kl-btn--danger" data-kl-confirm="' . esc_attr__( 'Disable this license? It stops working everywhere.', 'keylion' ) . '" href="' . esc_url( KeyLion_Admin::action_url( 'license_status', array( 'id' => $id, 'to' => 'disabled' ) ) ) . '">' . esc_html__( 'Disable license', 'keylion' ) . '</a>';
		}
		if ( $license['flagged'] ) {
			echo '<a class="kl-btn" href="' . esc_url( KeyLion_Admin::action_url( 'license_unflag', array( 'id' => $id ) ) ) . '">' . esc_html__( 'Clear flag', 'keylion' ) . '</a>';
		}
		echo '<a class="kl-btn kl-btn--danger" data-kl-confirm="' . esc_attr__( 'Delete this license and all its sites? This cannot be undone.', 'keylion' ) . '" href="' . esc_url( KeyLion_Admin::action_url( 'license_delete', array( 'id' => $id ) ) ) . '">' . esc_html__( 'Delete', 'keylion' ) . '</a>';
		$actions = ob_get_clean();
		echo '<div class="kl-card kl-card--table kl-card--detail"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'License', 'keylion' ) . '</h2><div class="kl-card__tools">' . $actions . '</div></div><div class="kl-table-wrap"><table class="kl-table kl-dl"><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $actions is built from escaped parts above.
		echo '<tr><th>' . esc_html__( 'Key', 'keylion' ) . '</th><td>';
		KeyLion_UI::key( $key, KeyLion_Settings::on( 'obscure_keys' ) );
		echo '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Status', 'keylion' ) . '</th><td>' . KeyLion_UI::badge( $status ) . ( $license['flagged'] ? ' ' . KeyLion_UI::badge( 'bad', __( 'Flagged: looks shared', 'keylion' ) ) : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><th>' . esc_html__( 'Product', 'keylion' ) . '</th><td>' . esc_html( self::product_name( $license['product_id'], $license['variation_id'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Order', 'keylion' ) . '</th><td>' . ( self::order_link( $license['order_id'] ) ?: '&mdash;' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><th>' . esc_html__( 'Created', 'keylion' ) . '</th><td>' . esc_html( get_date_from_gmt( $license['created_at'], get_option( 'date_format' ) ) ) . '</td></tr>';
		echo '</tbody></table></div></div>';

		// Edit form.
		echo '<div class="kl-card kl-card--table kl-card--form"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'Terms', 'keylion' ) . '</h2></div>';
		echo '<form class="kl-form-rows" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'license_save' );
		echo '<input type="hidden" name="id" value="' . esc_attr( $id ) . '" />';
		echo '<div class="kl-card__body">';
		KeyLion_UI::input( 'email', $license['email'], __( 'Customer email', 'keylion' ), '', array( 'type' => 'email' ) );
		KeyLion_UI::input( 'activation_limit', $license['activation_limit'], __( 'Activation limit (0 = unlimited)', 'keylion' ), '', array( 'type' => 'number', 'min' => 0, 'small' => true ) );
		KeyLion_UI::toggle( 'lifetime', empty( $license['expires_at'] ), __( 'Lifetime license', 'keylion' ) );
		KeyLion_UI::input( 'expires', $license['expires_at'] ? get_date_from_gmt( $license['expires_at'], 'Y-m-d' ) : gmdate( 'Y-m-d', strtotime( '+1 year' ) ), __( 'Expires on', 'keylion' ), '', array( 'type' => 'date', 'depends' => 'lifetime=0' ) );
		echo '</div><div class="kl-card__footer kl-card__footer--end"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save changes', 'keylion' ) . '</button></div></form></div>';

		// Sites.
		echo '<div class="kl-card kl-card--table"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'Sites', 'keylion' ) . '</h2></div>';
		$sites = KeyLion_Licenses::activations( $id );
		if ( ! $sites ) {
			KeyLion_UI::empty_state( __( 'Not activated anywhere yet.', 'keylion' ) );
		} else {
			echo '<div class="kl-table-wrap"><table class="kl-table"><thead><tr>';
			foreach ( array( __( 'Site', 'keylion' ), __( 'Version', 'keylion' ), __( 'IP', 'keylion' ), __( 'Status', 'keylion' ), __( 'Activated', 'keylion' ), __( 'Last check', 'keylion' ), '' ) as $heading ) {
				echo '<th>' . esc_html( $heading ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $sites as $site ) {
				echo '<tr><td>' . esc_html( $site['site_url'] ) . ( $site['is_staging'] ? ' ' . KeyLion_UI::badge( 'info', __( 'Staging', 'keylion' ) ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<td>' . esc_html( $site['software_version'] ) . '</td><td>' . esc_html( $site['ip'] ) . '</td>';
				echo '<td>' . KeyLion_UI::badge( 'suspended' === $site['status'] ? 'bad' : 'active', $site['status'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<td>' . esc_html( get_date_from_gmt( $site['activated_at'], get_option( 'date_format' ) ) ) . '</td>';
				echo '<td>' . ( $site['last_check_at'] ? esc_html( human_time_diff( strtotime( $site['last_check_at'] . ' UTC' ) ) . ' ' . __( 'ago', 'keylion' ) ) : '&mdash;' ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<a class="kl-btn kl-btn--sm" href="' . esc_url( KeyLion_Admin::action_url( 'activation_toggle', array( 'id' => (int) $site['id'] ) ) ) . '">' . esc_html( 'suspended' === $site['status'] ? __( 'Restore', 'keylion' ) : __( 'Suspend', 'keylion' ) ) . '</a> ';
				echo '<a class="kl-btn kl-btn--sm kl-btn--danger" data-kl-confirm="' . esc_attr__( 'Remove this site?', 'keylion' ) . '" href="' . esc_url( KeyLion_Admin::action_url( 'activation_remove', array( 'id' => (int) $site['id'] ) ) ) . '">' . esc_html__( 'Remove', 'keylion' ) . '</a>';
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</div>';

		echo '<div class="kl-card kl-card--table"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'History', 'keylion' ) . '</h2></div>';
		$hper  = KeyLion_UI::per_page( 15, 'hper' );
		$hpage = KeyLion_UI::page_number( 'hpaged' );
		$log   = KeyLion_Logger::query( array( 'license_id' => $id, 'per_page' => $hper, 'page' => $hpage ) );
		if ( ! $log['rows'] && $log['total'] ) {
			$hpage = KeyLion_UI::clamp_page( $hpage, $log['total'], $hper );
			$log   = KeyLion_Logger::query( array( 'license_id' => $id, 'per_page' => $hper, 'page' => $hpage ) );
		}
		KeyLion_Logger::render_table( $log['rows'] );
		KeyLion_UI::pager( $log['total'], $hpage, $hper, array( 'page_key' => 'hpaged', 'size_key' => 'hper' ) );
		echo '</div>';
	}

	/* -------------------------------------------------------------- handlers */

	private static function back_to_license( $id, $args = array() ) {
		KeyLion_Admin::redirect( 'license', array_merge( array( 'id' => (int) $id ), $args ) );
	}

	public static function handle_license_create() {
		KeyLion_Admin::verify( 'license_create' );
		$email = sanitize_email( self::post( 'email' ) );
		if ( ! is_email( $email ) ) {
			KeyLion_Admin::redirect( 'licenses', array( 'kl_error' => rawurlencode( __( 'Enter a valid email address.', 'keylion' ) ) ) );
		}
		$product_id = absint( self::post( 'product_id', 0 ) );
		$user       = get_user_by( 'email', $email );
		$settings   = class_exists( 'KeyLion_Products', false ) && $product_id ? KeyLion_Products::get_settings( $product_id ) : array();
		$custom     = self::post( 'custom_key' );
		if ( '' !== $custom && KeyLion_Licenses::find_by_key( $custom ) && ! KeyLion_Settings::on( 'allow_duplicates' ) ) {
			KeyLion_Admin::redirect( 'licenses', array( 'kl_error' => rawurlencode( __( 'That key already exists.', 'keylion' ) ) ) );
		}
		$id = KeyLion_Licenses::create(
			array(
				'key'              => $custom,
				'format'           => $settings ? KeyLion_Generators::format_for( isset( $settings['generator_id'] ) ? $settings['generator_id'] : 0 ) : array(),
				'product_id'       => $product_id,
				'customer_id'      => $user ? $user->ID : 0,
				'email'            => $email,
				'activation_limit' => absint( self::post( 'activation_limit', 1 ) ),
				'expires_at'       => '1' === self::post( 'lifetime' ) ? null : self::date_to_utc( self::post( 'expires' ) ),
				'settings'         => $settings,
			)
		);
		if ( is_wp_error( $id ) || ! $id ) {
			KeyLion_Admin::redirect( 'licenses', array( 'kl_error' => rawurlencode( is_wp_error( $id ) ? $id->get_error_message() : __( 'Could not create the license.', 'keylion' ) ) ) );
		}
		self::back_to_license( $id, array( 'kl_notice' => 'saved' ) );
	}

	public static function handle_license_save() {
		KeyLion_Admin::verify( 'license_save' );
		$id = absint( self::post( 'id', 0 ) );
		if ( ! KeyLion_Licenses::get( $id ) ) {
			KeyLion_Admin::redirect( 'licenses' );
		}
		$email = sanitize_email( self::post( 'email' ) );
		$user  = $email ? get_user_by( 'email', $email ) : false;
		KeyLion_Licenses::update(
			$id,
			array(
				'email'            => $email,
				'customer_id'      => $user ? $user->ID : 0,
				'activation_limit' => absint( self::post( 'activation_limit', 1 ) ),
				'expires_at'       => '1' === self::post( 'lifetime' ) ? null : self::date_to_utc( self::post( 'expires' ) ),
			)
		);
		KeyLion_Logger::log( 'info', 'activity', 'License edited by admin', array( 'user' => get_current_user_id() ), $id );
		self::back_to_license( $id, array( 'kl_notice' => 'saved' ) );
	}

	public static function handle_license_status() {
		KeyLion_Admin::verify( 'license_status' );
		$id = self::request_id();
		$to = isset( $_GET['to'] ) ? sanitize_key( wp_unslash( $_GET['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( KeyLion_Licenses::get( $id ) && in_array( $to, array( 'inactive', 'disabled' ), true ) ) {
			KeyLion_Licenses::set_status( $id, $to, 'admin' );
		}
		self::back_to_license( $id, array( 'kl_notice' => 'saved' ) );
	}

	public static function handle_license_unflag() {
		KeyLion_Admin::verify( 'license_unflag' );
		$id = self::request_id();
		KeyLion_Licenses::update( $id, array( 'flagged' => 0 ) );
		self::back_to_license( $id, array( 'kl_notice' => 'saved' ) );
	}

	public static function handle_license_delete() {
		KeyLion_Admin::verify( 'license_delete' );
		KeyLion_Licenses::delete( self::request_id() );
		KeyLion_Admin::redirect( 'licenses', array( 'kl_notice' => 'deleted' ) );
	}

	public static function handle_activation_remove() {
		KeyLion_Admin::verify( 'activation_remove' );
		$activation = KeyLion_Licenses::activation( self::request_id() );
		$license    = $activation ? KeyLion_Licenses::get( $activation['license_id'] ) : null;
		if ( $activation && $license ) {
			KeyLion_Licenses::remove_activation( $license, $activation );
			self::back_to_license( $license['id'], array( 'kl_notice' => 'deleted' ) );
		}
		KeyLion_Admin::redirect( 'licenses' );
	}

	public static function handle_activation_toggle() {
		KeyLion_Admin::verify( 'activation_toggle' );
		$activation = KeyLion_Licenses::activation( self::request_id() );
		if ( $activation ) {
			KeyLion_Licenses::set_activation_status( $activation['id'], 'suspended' === $activation['status'] ? 'active' : 'suspended' );
			self::back_to_license( $activation['license_id'], array( 'kl_notice' => 'saved' ) );
		}
		KeyLion_Admin::redirect( 'licenses' );
	}
}
