<?php
/**
 * Core log: activity, errors and API requests, with a screen to browse them.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Logger {

	/** @var array<string,int> Lower number = more important. */
	private static $levels = array(
		'error'   => 0,
		'warning' => 1,
		'info'    => 2,
		'debug'   => 3,
	);

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_action( 'admin_post_keylion_clear_logs', array( __CLASS__, 'handle_clear' ) );
		add_action( 'keylion_daily', array( __CLASS__, 'purge' ) );
	}

	/** Client IP. Proxy headers are ignored unless a filter says to trust them. */
	public static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = apply_filters( 'keylion_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/** Remove anything that looks like a secret before it reaches the database. */
	private static function redact( $context ) {
		if ( ! is_array( $context ) ) {
			return array();
		}
		foreach ( $context as $key => $value ) {
			if ( in_array( strtolower( (string) $key ), array( 'key', 'license_key', 'token', 'password', 'secret', 'signature' ), true ) ) {
				$context[ $key ] = '***';
			} elseif ( is_array( $value ) ) {
				$context[ $key ] = self::redact( $value );
			}
		}
		return $context;
	}

	/**
	 * Write a log row if the level is enabled.
	 *
	 * @param string $level      error|warning|info|debug.
	 * @param string $type       activity|api|security|order|release|error.
	 * @param string $message    Human readable message.
	 * @param array  $context    Extra data (secrets are removed).
	 * @param int    $license_id Related license, if any.
	 * @param string $route      API route, if any.
	 * @param int    $duration   Milliseconds, for API calls.
	 */
	public static function log( $level, $type, $message, $context = array(), $license_id = 0, $route = '', $duration = 0 ) {
		global $wpdb;
		$wanted = KeyLion_Settings::get( 'log_level', 'info' );
		if ( ! isset( self::$levels[ $level ], self::$levels[ $wanted ] ) || self::$levels[ $level ] > self::$levels[ $wanted ] ) {
			return;
		}
		$context = self::add_product( self::redact( $context ), $license_id );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			KeyLion_DB::t( 'logs' ),
			array(
				'level'       => $level,
				'type'        => substr( sanitize_key( $type ), 0, 32 ),
				'message'     => wp_strip_all_tags( (string) $message ),
				'context'     => wp_json_encode( $context ),
				'license_id'  => (int) $license_id,
				'ip'          => self::ip(),
				'route'       => substr( sanitize_text_field( $route ), 0, 64 ),
				'duration_ms' => max( 0, (int) $duration ),
				'created_at'  => KeyLion_DB::now(),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s' )
		);
	}

	private static function add_product( $context, $license_id ) {
		if ( ! $license_id || ! empty( $context['product_id'] ) || ! empty( $context['product'] ) || ! class_exists( 'KeyLion_Licenses', false ) ) {
			return $context;
		}
		$license = KeyLion_Licenses::get( (int) $license_id );
		if ( $license ) {
			$context['product_id']   = (int) $license['product_id'];
			$context['variation_id'] = (int) $license['variation_id'];
		}
		return $context;
	}

	/** Product name for a log row, or an empty string if the row has no product. */
	private static function product_label( $row ) {
		static $names = array();

		$context = json_decode( isset( $row['context'] ) ? (string) $row['context'] : '', true );
		$context = is_array( $context ) ? $context : array();
		// Older rows have no stored product: look it up through the license.
		if ( empty( $context['product_id'] ) && empty( $context['product'] ) && empty( $context['variation'] ) && ! empty( $row['license_id'] ) ) {
			$context = self::add_product( $context, $row['license_id'] );
		}

		$id = 0;
		foreach ( array( 'variation_id', 'variation', 'product_id', 'product' ) as $field ) {
			if ( ! empty( $context[ $field ] ) ) {
				$id = (int) $context[ $field ];
				break;
			}
		}
		if ( ! $id ) {
			return '';
		}
		if ( ! isset( $names[ $id ] ) ) {
			$product      = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
			$names[ $id ] = $product ? wp_strip_all_tags( $product->get_name() ) : '#' . $id;
		}
		return $names[ $id ];
	}

	public static function recent( $limit = 10 ) {
		$result = self::query( array( 'per_page' => $limit ) );
		return $result['rows'];
	}

	/**
	 * @param array $args type, level, license_id, per_page, page.
	 * @return array rows and total.
	 */
	public static function query( $args = array() ) {
		global $wpdb;
		$args  = wp_parse_args( $args, array( 'type' => '', 'level' => '', 'license_id' => 0, 'per_page' => 50, 'page' => 1 ) );
		$table = KeyLion_DB::t( 'logs' );
		$where = array( '1=1' );
		$vals  = array();
		if ( $args['type'] ) {
			$where[] = 'type = %s';
			$vals[]  = $args['type'];
		}
		if ( $args['level'] ) {
			$where[] = 'level = %s';
			$vals[]  = $args['level'];
		}
		if ( $args['license_id'] ) {
			$where[] = 'license_id = %d';
			$vals[]  = (int) $args['license_id'];
		}
		$sql_where = implode( ' AND ', $where );
		$per_page  = max( 1, (int) $args['per_page'] );
		$offset    = max( 0, ( (int) $args['page'] - 1 ) * $per_page );

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$sql_where}"; // phpcs:ignore WordPress.DB.PreparedSQL
		$rows_sql  = "SELECT * FROM {$table} WHERE {$sql_where} ORDER BY id DESC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL

		$total = (int) ( $vals ? $wpdb->get_var( $wpdb->prepare( $count_sql, $vals ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB
		$rows  = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $vals, array( $per_page, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	public static function purge() {
		global $wpdb;
		$days = max( 1, (int) KeyLion_Settings::get( 'log_retention', 30 ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . KeyLion_DB::t( 'logs' ) . ' WHERE created_at < %s', gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}

	public static function handle_clear() {
		KeyLion_Admin::verify( 'clear_logs' );
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . KeyLion_DB::t( 'logs' ) ); // phpcs:ignore WordPress.DB
		KeyLion_Admin::redirect( 'logs', array( 'kl_notice' => 'deleted' ) );
	}

	public static function register_page( $pages ) {
		$pages['logs'] = array(
			'title' => __( 'Logs', 'keylion' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 80,
		);
		return $pages;
	}

	public static function render_table( $rows ) {
		if ( ! $rows ) {
			KeyLion_UI::empty_state( __( 'Nothing logged yet.', 'keylion' ) );
			return;
		}
		echo '<div class="kl-table-wrap"><table class="kl-table"><thead><tr>';
		foreach ( array( __( 'Time (UTC)', 'keylion' ), __( 'Level', 'keylion' ), __( 'Type', 'keylion' ), __( 'Message', 'keylion' ), __( 'Product', 'keylion' ), __( 'IP', 'keylion' ), __( 'Route', 'keylion' ), __( 'ms', 'keylion' ) ) as $heading ) {
			echo '<th>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $row['created_at'] ) . '</td>';
			echo '<td>' . KeyLion_UI::badge( 'warning' === $row['level'] ? 'warn' : $row['level'], $row['level'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td>' . esc_html( $row['type'] ) . '</td><td class="kl-wrap-cell">' . esc_html( $row['message'] ) . '</td>';
			$product = self::product_label( $row );
			echo '<td class="kl-wrap-cell">' . esc_html( '' !== $product ? $product : '—' ) . '</td>';
			echo '<td>' . esc_html( $row['ip'] ) . '</td><td>' . esc_html( $row['route'] ) . '</td><td>' . esc_html( $row['duration_ms'] ? $row['duration_ms'] : '' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function render_page() {
		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$per  = KeyLion_UI::per_page( 50 );
		$page = KeyLion_UI::page_number();
		$data = self::query( array( 'type' => $type, 'page' => $page, 'per_page' => $per ) );
		if ( ! $data['rows'] && $data['total'] ) {
			$page = KeyLion_UI::clamp_page( $page, $data['total'], $per );
			$data = self::query( array( 'type' => $type, 'page' => $page, 'per_page' => $per ) );
		}

		echo '<div class="kl-card kl-card--table"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'Activity log', 'keylion' ) . '</h2><div class="kl-card__tools"><form method="get"><input type="hidden" name="page" value="keylion-logs" />';
		echo '<select class="kl-select" name="type" onchange="this.form.submit()">';
		$types = array( '' => __( 'All types', 'keylion' ), 'activity' => __( 'Activity', 'keylion' ), 'api' => __( 'API', 'keylion' ), 'security' => __( 'Security', 'keylion' ), 'order' => __( 'Orders', 'keylion' ), 'release' => __( 'Releases', 'keylion' ), 'error' => __( 'Errors', 'keylion' ) );
		foreach ( $types as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $type, $value, false ) . '>' . esc_html( $label ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</select></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'clear_logs' );
		echo '<button type="submit" class="kl-btn kl-btn--danger kl-btn--sm" data-kl-confirm="' . esc_attr__( 'Delete every log row?', 'keylion' ) . '">' . esc_html__( 'Clear logs', 'keylion' ) . '</button></form></div></div>';

		self::render_table( $data['rows'] );
		KeyLion_UI::pager( $data['total'], $page, $per );
		echo '</div>';
	}
}
