<?php
/**
 * Store-wide settings: one schema drives defaults, sanitizing and the settings screen.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Settings {

	const OPTION = 'keylion_settings';

	/** @var array|null */
	private static $cache = null;

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_action( 'admin_post_keylion_save_settings', array( __CLASS__, 'handle_save' ) );
	}

	public static function sections() {
		return array(
			'orders'      => __( 'Orders and delivery', 'keylion' ),
			'activations' => __( 'Activations', 'keylion' ),
			'expiry'      => __( 'Expiry and downloads', 'keylion' ),
			'display'     => __( 'Admin display', 'keylion' ),
			'api'         => __( 'API and security', 'keylion' ),
			'account'     => __( 'My Account', 'keylion' ),
			'logs'        => __( 'Logs', 'keylion' ),
			'data'        => __( 'Data', 'keylion' ),
		);
	}

	/**
	 * The schema. type: bool | int | text | url | select.
	 */
	public static function schema() {
		$schema = array(
			'delivery_status'        => array( 'section' => 'orders', 'type' => 'select', 'default' => 'completed', 'label' => __( 'Issue keys when an order is', 'keylion' ), 'options' => array( 'completed' => __( 'Completed', 'keylion' ), 'processing' => __( 'Processing (paid)', 'keylion' ) ) ),
			'revoke_refund'          => array( 'section' => 'orders', 'type' => 'bool', 'default' => 1, 'label' => __( 'Void keys on full refund', 'keylion' ), 'desc' => __( 'Keys stop working when the order is refunded.', 'keylion' ) ),
			'revoke_partial'         => array( 'section' => 'orders', 'type' => 'bool', 'default' => 0, 'label' => __( 'Void keys on partial refund', 'keylion' ), 'desc' => __( 'Also void when only part of an order is refunded.', 'keylion' ) ),
			'revoke_cancel'          => array( 'section' => 'orders', 'type' => 'bool', 'default' => 1, 'label' => __( 'Void keys on cancelled or failed orders', 'keylion' ) ),
			'order_notes'            => array( 'section' => 'orders', 'type' => 'bool', 'default' => 1, 'label' => __( 'Add keys to order notes', 'keylion' ) ),
			'email_position'         => array( 'section' => 'orders', 'type' => 'select', 'default' => 'before', 'label' => __( 'Keys in the order email', 'keylion' ), 'options' => array( 'before' => __( 'Above the order table', 'keylion' ), 'after' => __( 'Below the order table', 'keylion' ) ) ),

			'deactivate_frees_slot'  => array( 'section' => 'activations', 'type' => 'bool', 'default' => 1, 'label' => __( 'Deactivating a site frees its slot', 'keylion' ) ),
			'ignore_staging'         => array( 'section' => 'activations', 'type' => 'bool', 'default' => 1, 'label' => __( 'Staging and local sites do not count', 'keylion' ), 'desc' => __( 'Detects localhost, .local, .test, staging and dev hosts.', 'keylion' ) ),
			'self_service'           => array( 'section' => 'activations', 'type' => 'bool', 'default' => 1, 'label' => __( 'Customers can remove their own sites', 'keylion' ) ),
			'track_unlicensed'       => array( 'section' => 'activations', 'type' => 'bool', 'default' => 0, 'label' => __( 'Log update checks without a valid key', 'keylion' ) ),

			'grace_days'             => array( 'section' => 'expiry', 'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 365, 'label' => __( 'Grace period after expiry (days)', 'keylion' ) ),
			'downloads_after_expiry' => array( 'section' => 'expiry', 'type' => 'bool', 'default' => 0, 'label' => __( 'Allow downloads after expiry', 'keylion' ) ),

			'obscure_keys'           => array( 'section' => 'display', 'type' => 'bool', 'default' => 1, 'label' => __( 'Hide keys in the admin until clicked', 'keylion' ) ),
			'allow_duplicates'       => array( 'section' => 'display', 'type' => 'bool', 'default' => 0, 'label' => __( 'Allow duplicate keys when importing', 'keylion' ) ),
			'brand_logo'             => array( 'section' => 'display', 'type' => 'url', 'default' => '', 'label' => __( 'Logo URL for emails and certificates', 'keylion' ), 'desc' => __( 'Fallback used when no store logo is chosen on the Theme page.', 'keylion' ) ),

			'https_only'             => array( 'section' => 'api', 'type' => 'bool', 'default' => 1, 'label' => __( 'HTTPS only', 'keylion' ), 'desc' => __( 'Reject API calls made over plain HTTP. Local development hosts are exempt.', 'keylion' ) ),
			'sign_responses'         => array( 'section' => 'api', 'type' => 'bool', 'default' => 1, 'label' => __( 'Sign API responses', 'keylion' ), 'desc' => __( 'The client SDK checks the signature, so a fake license server cannot answer.', 'keylion' ) ),
			'route_activate'         => array( 'section' => 'api', 'type' => 'bool', 'default' => 1, 'label' => __( 'Route: activate', 'keylion' ) ),
			'route_deactivate'       => array( 'section' => 'api', 'type' => 'bool', 'default' => 1, 'label' => __( 'Route: deactivate', 'keylion' ) ),
			'route_check'            => array( 'section' => 'api', 'type' => 'bool', 'default' => 1, 'label' => __( 'Route: check', 'keylion' ) ),
			'route_version'          => array( 'section' => 'api', 'type' => 'bool', 'default' => 1, 'label' => __( 'Route: version (update check)', 'keylion' ) ),
			'route_download'         => array( 'section' => 'api', 'type' => 'bool', 'default' => 1, 'label' => __( 'Route: download', 'keylion' ) ),
			'abuse_detection'        => array( 'section' => 'api', 'type' => 'bool', 'default' => 1, 'label' => __( 'Flag keys that look shared', 'keylion' ) ),
			'abuse_site_threshold'   => array( 'section' => 'api', 'type' => 'int', 'default' => 10, 'min' => 2, 'max' => 1000, 'label' => __( 'Flag a key seen from this many different sites in 7 days', 'keylion' ), 'depends' => 'abuse_detection' ),
			'abuse_fail_threshold'   => array( 'section' => 'api', 'type' => 'int', 'default' => 20, 'min' => 3, 'max' => 1000, 'label' => __( 'Flag a key after this many failed attempts in 24 hours', 'keylion' ), 'depends' => 'abuse_detection' ),

			'account_tab'            => array( 'section' => 'account', 'type' => 'bool', 'default' => 1, 'label' => __( 'Show a license keys tab in My Account', 'keylion' ) ),
			'account_tab_title'      => array( 'section' => 'account', 'type' => 'text', 'default' => __( 'License Keys', 'keylion' ), 'label' => __( 'Tab title', 'keylion' ), 'depends' => 'account_tab' ),
			'account_downloads'      => array( 'section' => 'account', 'type' => 'bool', 'default' => 1, 'label' => __( 'Show a software downloads tab in My Account', 'keylion' ), 'desc' => __( 'Lists the release files each license may download.', 'keylion' ) ),
			'account_downloads_title' => array( 'section' => 'account', 'type' => 'text', 'default' => __( 'Software', 'keylion' ), 'label' => __( 'Downloads tab title', 'keylion' ), 'depends' => 'account_downloads' ),
			'account_hide_wc_downloads' => array( 'section' => 'account', 'type' => 'bool', 'default' => 0, 'label' => __( 'Hide the WooCommerce Downloads tab', 'keylion' ), 'desc' => __( 'Removes the default Downloads tab from My Account. Use it when customers get their files from the Software tab.', 'keylion' ) ),

			'log_level'              => array( 'section' => 'logs', 'type' => 'select', 'default' => 'info', 'label' => __( 'Log level', 'keylion' ), 'options' => array( 'error' => __( 'Errors only', 'keylion' ), 'warning' => __( 'Warnings and errors', 'keylion' ), 'info' => __( 'Activity (recommended)', 'keylion' ), 'debug' => __( 'Everything', 'keylion' ) ) ),
			'log_retention'          => array( 'section' => 'logs', 'type' => 'int', 'default' => 30, 'min' => 1, 'max' => 3650, 'label' => __( 'Keep logs for (days)', 'keylion' ) ),

			'delete_on_uninstall'    => array( 'section' => 'data', 'type' => 'bool', 'default' => 0, 'label' => __( 'Delete all KeyLion data when the plugin is deleted', 'keylion' ), 'desc' => __( 'Licenses, activations, releases and logs. This cannot be undone.', 'keylion' ) ),
		);
		return apply_filters( 'keylion_settings_schema', $schema );
	}

	public static function defaults() {
		$out = array();
		foreach ( self::schema() as $key => $def ) {
			$out[ $key ] = $def['default'];
		}
		return $out;
	}

	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	public static function on( $key ) {
		return (bool) self::get( $key, 0 );
	}

	public static function flush_cache() {
		self::$cache = null;
	}

	public static function sanitize( $input ) {
		$clean = array();
		foreach ( self::schema() as $key => $def ) {
			$raw = isset( $input[ $key ] ) ? wp_unslash( $input[ $key ] ) : null;
			switch ( $def['type'] ) {
				case 'bool':
					$clean[ $key ] = empty( $raw ) ? 0 : 1;
					break;
				case 'int':
					$val           = null === $raw ? (int) $def['default'] : (int) $raw;
					$val           = max( isset( $def['min'] ) ? $def['min'] : 0, $val );
					$val           = min( isset( $def['max'] ) ? $def['max'] : PHP_INT_MAX, $val );
					$clean[ $key ] = $val;
					break;
				case 'url':
					$clean[ $key ] = esc_url_raw( (string) $raw );
					break;
				case 'select':
					$clean[ $key ] = ( null !== $raw && isset( $def['options'][ $raw ] ) ) ? $raw : $def['default'];
					break;
				default:
					$clean[ $key ] = null === $raw ? $def['default'] : sanitize_text_field( $raw );
			}
		}
		return $clean;
	}

	public static function register_page( $pages ) {
		$pages['settings'] = array(
			'title' => __( 'Settings', 'keylion' ),
			'cb'    => array( __CLASS__, 'render' ),
			'order' => 90,
		);
		return $pages;
	}

	public static function handle_save() {
		KeyLion_Admin::verify( 'save_settings' );
		$post = isset( $_POST['keylion'] ) && is_array( $_POST['keylion'] ) ? $_POST['keylion'] : array(); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		update_option( self::OPTION, self::sanitize( $post ), false );
		self::flush_cache();
		KeyLion_Admin::redirect( 'settings', array( 'kl_notice' => 'saved' ) );
	}

	public static function render() {
		$values = self::all();
		$groups = array();
		foreach ( self::schema() as $key => $def ) {
			$groups[ $def['section'] ][ $key ] = $def;
		}
		self::render_nav( $groups );
		echo '<form class="kl-settings__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'save_settings' );
		foreach ( self::sections() as $slug => $title ) {
			if ( empty( $groups[ $slug ] ) ) {
				continue;
			}
			echo '<div class="kl-card" id="kl-set-' . esc_attr( $slug ) . '"><h2 class="kl-card__title">' . esc_html( $title ) . '</h2>';
			foreach ( $groups[ $slug ] as $key => $def ) {
				$name    = 'keylion[' . $key . ']';
				$args    = isset( $def['depends'] ) ? array( 'depends' => 'keylion[' . $def['depends'] . ']' ) : array();
				$desc    = isset( $def['desc'] ) ? $def['desc'] : '';
				$current = $values[ $key ];
				switch ( $def['type'] ) {
					case 'bool':
						KeyLion_UI::toggle( $name, $current, $def['label'], $desc, $args );
						break;
					case 'select':
						KeyLion_UI::select( $name, $current, $def['options'], $def['label'], $desc, $args );
						break;
					case 'int':
						KeyLion_UI::input( $name, $current, $def['label'], $desc, array_merge( $args, array( 'type' => 'number', 'min' => $def['min'], 'max' => $def['max'] ) ) );
						break;
					case 'url':
						KeyLion_UI::input( $name, $current, $def['label'], $desc, array_merge( $args, array( 'type' => 'url' ) ) );
						break;
					default:
						KeyLion_UI::input( $name, $current, $def['label'], $desc, $args );
				}
			}
			echo '</div>';
		}
		echo '<p><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save settings', 'keylion' ) . '</button></p>';
		echo '</form></div>';
	}

	/**
	 * Sticky settings navigation (opens the .kl-settings wrapper that render() closes).
	 *
	 * @param array $groups Settings grouped by section slug.
	 */
	private static function render_nav( $groups ) {
		$titles = self::sections();
		$sets   = array(
			__( 'Store', 'keylion' )      => array( 'orders', 'activations', 'expiry' ),
			__( 'Admin', 'keylion' )      => array( 'display', 'api' ),
			__( 'Storefront', 'keylion' ) => array( 'account' ),
			__( 'System', 'keylion' )     => array( 'logs', 'data' ),
		);
		echo '<div class="kl-settings"><nav class="kl-setnav" aria-label="' . esc_attr__( 'Settings sections', 'keylion' ) . '">';
		$used = array();
		foreach ( $sets as $heading => $slugs ) {
			$items = '';
			foreach ( $slugs as $slug ) {
				if ( empty( $groups[ $slug ] ) || ! isset( $titles[ $slug ] ) ) {
					continue;
				}
				$used[] = $slug;
				$items .= '<a class="kl-setnav__link" href="#kl-set-' . esc_attr( $slug ) . '" data-kl-spy="kl-set-' . esc_attr( $slug ) . '">' . esc_html( $titles[ $slug ] ) . '</a>';
			}
			if ( '' !== $items ) {
				echo '<div class="kl-setnav__group"><div class="kl-setnav__title">' . esc_html( $heading ) . '</div>' . $items . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts above.
			}
		}
		$rest = '';
		foreach ( $titles as $slug => $title ) {
			if ( ! in_array( $slug, $used, true ) && ! empty( $groups[ $slug ] ) ) {
				$rest .= '<a class="kl-setnav__link" href="#kl-set-' . esc_attr( $slug ) . '" data-kl-spy="kl-set-' . esc_attr( $slug ) . '">' . esc_html( $title ) . '</a>';
			}
		}
		if ( '' !== $rest ) {
			echo '<div class="kl-setnav__group">' . $rest . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts above.
		}
		echo '</nav>';
	}
}
