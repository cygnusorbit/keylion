<?php
/**
 * Admin shell: menu, page frame, notices, nonce helpers, dashboard.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_Admin {

	public static function boot() {
		KeyLion_Plugin::load_class( 'KeyLion_UI' );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'custom_menu_order', '__return_true' );
		// Late, so it runs after WooCommerce has arranged its own menu items.
		add_filter( 'menu_order', array( __CLASS__, 'below_woocommerce' ), PHP_INT_MAX );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'core_pages' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'in_admin_header', array( __CLASS__, 'hide_foreign_notices' ), 1000 );
		add_filter( 'plugin_action_links_' . plugin_basename( KEYLION_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/** Capability needed for every KeyLion screen and action. */
	public static function cap() {
		return apply_filters( 'keylion_capability', 'manage_woocommerce' );
	}

	/**
	 * Registered pages, sorted. Modules add theirs with the keylion_admin_pages filter:
	 * slug => array( title, cb, order, hidden (optional) ).
	 */
	public static function pages() {
		$pages = apply_filters( 'keylion_admin_pages', array() );
		uasort(
			$pages,
			static function ( $a, $b ) {
				$oa = isset( $a['order'] ) ? (int) $a['order'] : 50;
				$ob = isset( $b['order'] ) ? (int) $b['order'] : 50;
				return $oa <=> $ob;
			}
		);
		return $pages;
	}

	public static function core_pages( $pages ) {
		$pages['dashboard'] = array(
			'title' => __( 'Dashboard', 'keylion' ),
			'cb'    => array( __CLASS__, 'render_dashboard' ),
			'order' => 1,
		);
		return $pages;
	}

	public static function page_slug( $slug ) {
		return 'dashboard' === $slug ? 'keylion' : 'keylion-' . $slug;
	}

	public static function url( $slug = 'dashboard', $args = array() ) {
		$url = admin_url( 'admin.php?page=' . self::page_slug( $slug ) );
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	/** The KeyLion logo shown in the admin header when no store logo is chosen. */
	public static function default_logo() {
		return '<img class="kl-header__logo-img kl-header__logo-img--default" src="' . esc_url( KEYLION_URL . 'assets/img/keylion-logo.png' ) . '" alt="KeyLion" width="146" height="32" style="height:32px" />';
	}

	/** The sidebar menu icon: the KeyLion SVG as a data URI, so WordPress can colour it like its own icons. */
	private static function menu_icon() {
		$file = KEYLION_PATH . 'assets/img/keylion-icon.svg';
		$svg  = is_readable( $file ) ? file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local plugin file.
		if ( ! $svg ) {
			return 'dashicons-admin-network';
		}
		return 'data:image/svg+xml;base64,' . base64_encode( str_replace( '#fff', '#a7aaad', $svg ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the documented way to pass an SVG menu icon.
	}

	/** Keeps the KeyLion menu directly under WooCommerce. */
	public static function below_woocommerce( $order ) {
		if ( ! is_array( $order ) || ! in_array( 'woocommerce', $order, true ) || ! in_array( 'keylion', $order, true ) ) {
			return $order;
		}
		$order = array_values( array_diff( $order, array( 'keylion' ) ) );
		array_splice( $order, array_search( 'woocommerce', $order, true ) + 1, 0, 'keylion' );
		return $order;
	}

	public static function menu() {
		$pages = self::pages();
		if ( ! $pages ) {
			return;
		}
		add_menu_page( 'KeyLion', 'KeyLion', self::cap(), 'keylion', '__return_null', self::menu_icon(), 56 );
		$own = self::own_slugs();
		// Opened from KeyLion's own navigation, so left out of the WordPress side menu.
		$not_in_sidebar = array( 'tools', 'logs', 'theme' );
		foreach ( $pages as $slug => $page ) {
			$title = $page['title'];
			// A hidden page is registered under options.php, which has no visible menu, so WordPress
			// still allows admin.php?page=... but nothing is listed. (Removing the entry afterwards breaks access.)
			// Add-on pages (anything not KeyLion's own) are handled the same way.
			$tabs_only = in_array( $slug, $not_in_sidebar, true ) || ! in_array( $slug, $own, true );
			$parent    = ( empty( $page['hidden'] ) && ! $tabs_only ) ? 'keylion' : 'options.php';
			add_submenu_page( $parent, $title, $title, self::cap(), self::page_slug( $slug ), self::callback_for( $slug ) );
		}
	}

	private static function callback_for( $slug ) {
		return static function () use ( $slug ) {
			KeyLion_Admin::render_page( $slug );
		};
	}

	/**
	 * KeyLion screens are full-page apps, so notices other plugins print on every admin page
	 * (promos, upgrade prompts) are removed here, on KeyLion screens only. Return false from
	 * keylion_hide_foreign_notices to keep them.
	 */
	public static function hide_foreign_notices() {
		if ( ! self::is_keylion_screen() || ! apply_filters( 'keylion_hide_foreign_notices', true ) ) {
			return;
		}
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
	}

	public static function is_keylion_screen() {
		return isset( $_GET['page'] ) && 0 === strpos( sanitize_key( wp_unslash( $_GET['page'] ) ), 'keylion' ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	public static function assets() {
		if ( ! self::is_keylion_screen() ) {
			return;
		}
		wp_enqueue_style( 'keylion-theme', KEYLION_URL . 'assets/css/keylion-theme.css', array(), KEYLION_VERSION );
		wp_enqueue_style( 'keylion-admin', KEYLION_URL . 'assets/css/admin.css', array( 'keylion-theme' ), KEYLION_VERSION );
		wp_enqueue_script( 'keylion-admin', KEYLION_URL . 'assets/js/admin.js', array(), KEYLION_VERSION, true );
		wp_enqueue_style( 'keylion-search-select', KEYLION_URL . 'assets/css/search-select.css', array( 'keylion-admin' ), KEYLION_VERSION );
		wp_enqueue_script( 'keylion-search-select', KEYLION_URL . 'assets/js/search-select.js', array( 'keylion-admin' ), KEYLION_VERSION, true );
		wp_localize_script( 'keylion-search-select', 'keylionSearchSelect', array(
			'search' => __( 'Search', 'keylion' ),
			'none'   => __( 'No matches', 'keylion' ),
		) );
		if ( self::app_mode() ) {
			// The admin bar is hidden in the full-screen layout, so drop the space WordPress reserves for it.
			wp_add_inline_style( 'keylion-admin', 'html.wp-toolbar { padding-top: 0 !important; }' );
		}
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'keylion' ) . '</a>' );
		return $links;
	}

	public static function render_page( $slug ) {
		$pages = self::pages();
		if ( ! isset( $pages[ $slug ] ) || ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'keylion' ), 403 );
		}
		if ( self::app_mode() ) {
			self::render_app( $slug, $pages );
			return;
		}
		echo '<div class="wrap kl-wrap">';
		echo '<div class="kl-header"><div class="kl-header__brand">';
		echo '<div class="kl-header__id">';
		echo class_exists( 'KeyLion_Theme', false ) ? KeyLion_Theme::header_logo() : self::default_logo(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<span class="kl-header__version">v' . esc_html( KEYLION_VERSION ) . '</span></div>';
		echo '<h1 class="kl-header__title">' . esc_html( $pages[ $slug ]['title'] ) . '</h1></div>';
		echo '<div class="kl-toolbar__actions">';
		do_action( 'keylion_header_actions', $slug );
		echo '</div></div><hr class="wp-header-end" />';

		self::render_nav( $slug, $pages );

		do_action( 'keylion_before_notices', $slug );
		self::render_notices();
		call_user_func( $pages[ $slug ]['cb'] );
		echo '</div>';
	}

	/** Pages that belong to KeyLion itself. Any other visible page comes from an add-on. */
	private static function own_slugs() {
		return (array) apply_filters( 'keylion_own_nav_pages', array( 'dashboard', 'products', 'licenses', 'generators', 'releases', 'tools', 'logs', 'theme', 'settings', 'addons' ) );
	}

	/** One tab link. */
	private static function nav_link( $nav_slug, $page, $current ) {
		echo '<a href="' . esc_url( self::url( $nav_slug ) ) . '"' . ( $current ? ' class="is-current" aria-current="page"' : '' ) . '>' . esc_html( $page['title'] ) . '</a>';
	}

	/**
	 * Main tab bar, plus a second row of add-on tabs under it. The second row shows on the Add-ons page and on
	 * every add-on page. With no Add-ons page to open it from, add-on tabs stay in the main row.
	 */
	private static function render_nav( $slug, $pages ) {
		$own = self::own_slugs();
		$hub = isset( $pages['addons'] ) && empty( $pages['addons']['hidden'] );
		$top = array();
		$sub = array();
		foreach ( $pages as $nav_slug => $page ) {
			if ( ! empty( $page['hidden'] ) ) {
				continue;
			}
			if ( $hub && ! in_array( $nav_slug, $own, true ) ) {
				$sub[ $nav_slug ] = $page;
			} else {
				$top[ $nav_slug ] = $page;
			}
		}
		$on_sub = isset( $sub[ $slug ] );
		echo '<nav class="kl-nav" aria-label="KeyLion">';
		foreach ( $top as $nav_slug => $page ) {
			self::nav_link( $nav_slug, $page, $nav_slug === $slug || ( $on_sub && 'addons' === $nav_slug ) );
		}
		echo '</nav>';
		if ( $sub && ( $on_sub || 'addons' === $slug ) ) {
			echo '<nav class="kl-nav kl-nav--sub" aria-label="' . esc_attr__( 'KeyLion add-ons', 'keylion' ) . '">';
			foreach ( $sub as $nav_slug => $page ) {
				self::nav_link( $nav_slug, $page, $nav_slug === $slug );
			}
			echo '</nav>';
		}
	}

	/** True on KeyLion screens when the full-screen layout is on (Theme > Full-screen layout). */
	public static function app_mode() {
		return self::is_keylion_screen() && class_exists( 'KeyLion_Theme', false ) && (bool) KeyLion_Theme::get( 'fullscreen', 1 );
	}

	public static function body_class( $classes ) {
		return self::app_mode() ? $classes . ' kl-app' : $classes;
	}

	/** Line icons for the sidebar. The markup is fixed here, so nothing user-typed reaches it. */
	public static function icon( $name ) {
		$box    = '<path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3 8l9 5 9-5M12 13v8"/>';
		$key    = '<circle cx="8" cy="15" r="4"/><path d="M10.8 12.2L20 3M16 7l3 3M14 9l2 2"/>';
		$icons  = array(
			'dashboard'  => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
			'products'   => $box,
			'product'    => $box,
			'licenses'   => $key,
			'license'    => $key,
			'generators' => '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
			'releases'   => '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3"/>',
			'tools'      => '<path d="M14.5 6.5a4 4 0 00-5 5L3 18l3 3 6.5-6.5a4 4 0 005-5l-2.5 2.5-2.5-.5-.5-2.5z"/>',
			'logs'       => '<path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
			'theme'      => '<path d="M12 3a9 9 0 100 18c1.1 0 2-.9 2-2 0-.5-.2-1-.5-1.3-.3-.4-.5-.8-.5-1.3 0-1.1.9-2 2-2h2.4A3.6 3.6 0 0021 11c0-4.4-4-8-9-8z"/><circle cx="7.5" cy="11" r="1"/><circle cx="10" cy="7" r="1"/><circle cx="15" cy="7" r="1"/>',
			'settings'   => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>',
			'addons'     => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M12 8v8M8 12h8"/>',
			'layers'     => '<path d="M12 3l9 5-9 5-9-5 9-5z"/><path d="M3 13l9 5 9-5"/>',
			'refresh'    => '<path d="M20 11a8 8 0 10-2.3 5.7"/><path d="M20 4v7h-7"/>',
			'menu'       => '<path d="M4 6h16M4 12h16M4 18h16"/>',
			'wordpress'  => '<path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/>',
			'dot'        => '<circle cx="12" cy="12" r="4"/>',
		);
		$requested = (string) $name;
		$name      = 'dot';
		if ( isset( $icons[ $requested ] ) ) {
			$name = $requested;
		} else {
			// Add-on pages without an icon: match on the slug (all-access, renewals).
			foreach ( array( 'access' => 'layers', 'renew' => 'refresh' ) as $needle => $alias ) {
				if ( false !== strpos( $requested, $needle ) ) {
					$name = $alias;
					break;
				}
			}
		}
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" focusable="false" aria-hidden="true">' . $icons[ $name ] . '</svg>';
	}

	/** The sidebar entry that stands for $slug (a hidden detail page belongs to its list page). */
	private static function active_slug( $slug, $pages ) {
		if ( isset( $pages[ $slug ]['parent'], $pages[ $pages[ $slug ]['parent'] ] ) ) {
			return $pages[ $slug ]['parent'];
		}
		if ( ! empty( $pages[ $slug ]['hidden'] ) && isset( $pages[ $slug . 's' ] ) ) {
			return $slug . 's';
		}
		return $slug;
	}

	private static function brand_mark() {
		$logo = class_exists( 'KeyLion_Theme', false ) ? KeyLion_Theme::header_logo() : self::default_logo();
		return '<span class="kl-brand__logo">' . $logo . '</span>';
	}

	/**
	 * Full-screen layout (Metronic demo10 geometry): dark sidebar, rounded content panel, mobile bar.
	 * A page may set 'group' (licensing or configure), 'icon' (an icon name) and 'parent' (a page slug) when it registers.
	 */
	private static function render_app( $slug, $pages ) {
		$active   = self::active_slug( $slug, $pages );
		$title    = $pages[ $slug ]['title'];
		$has_logo = class_exists( 'KeyLion_Theme', false ) && KeyLion_Theme::has_logo();
		$headings = array(
			'licensing' => __( 'Licensing', 'keylion' ),
			'configure' => __( 'Configure', 'keylion' ),
		);
		$groups   = array();
		foreach ( $pages as $nav_slug => $page ) {
			if ( ! empty( $page['hidden'] ) ) {
				continue;
			}
			$order = isset( $page['order'] ) ? (int) $page['order'] : 50;
			$group = isset( $page['group'] ) ? $page['group'] : ( $order < 80 ? 'licensing' : 'configure' );
			$groups[ $group ][ $nav_slug ] = $page;
		}

		echo '<div class="wrap kl-wrap kl-shell" id="kl-shell">';

		// Mobile bar.
		echo '<header class="kl-mobilebar"><a class="kl-brand" href="' . esc_url( self::url() ) . '">' . self::brand_mark() . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<button type="button" class="kl-mobilebar__toggle" data-kl-sidebar-toggle="1" aria-label="' . esc_attr__( 'Menu', 'keylion' ) . '">' . self::icon( 'menu' ) . '</button></header>'; // phpcs:ignore WordPress.Security.EscapeOutput

		// Sidebar.
		echo '<aside class="kl-sidebar" id="kl-sidebar"><div class="kl-sidebar__head"><a class="kl-brand" href="' . esc_url( self::url() ) . '">' . self::brand_mark(); // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! $has_logo ) {
			echo '<span class="kl-brand__text"><strong>KeyLion</strong><small>' . esc_html( KEYLION_VERSION ) . '</small></span>';
		}
		echo '</a></div>';
		echo '<nav class="kl-sidebar__menu" aria-label="KeyLion">';
		foreach ( $groups as $group => $items ) {
			echo '<div class="kl-sidebar__group">';
			if ( isset( $headings[ $group ] ) ) {
				echo '<h3 class="kl-sidebar__heading">' . esc_html( $headings[ $group ] ) . '</h3>';
			}
			echo '<ul class="kl-side-menu">';
			foreach ( $items as $nav_slug => $page ) {
				$current = ( $nav_slug === $active );
				$icon    = isset( $page['icon'] ) ? $page['icon'] : $nav_slug;
				echo '<li><a class="kl-side-link' . ( $current ? ' is-current' : '' ) . '" href="' . esc_url( self::url( $nav_slug ) ) . '"' . ( $current ? ' aria-current="page"' : '' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<span class="kl-side-link__icon">' . self::icon( $icon ) . '</span><span class="kl-side-link__title">' . esc_html( $page['title'] ) . '</span></a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</ul></div>';
		}
		echo '</nav>';
		echo '<div class="kl-sidebar__foot"><a class="kl-side-link" href="' . esc_url( admin_url() ) . '"><span class="kl-side-link__icon">' . self::icon( 'wordpress' ) . '</span><span class="kl-side-link__title">' . esc_html__( 'Back to WordPress', 'keylion' ) . '</span></a></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</aside>';
		echo '<div class="kl-sidebar-backdrop" data-kl-sidebar-close="1"></div>';

		// Content panel.
		echo '<div class="kl-panel"><main class="kl-main"><div class="kl-container">';
		echo '<div class="kl-pagehead"><div class="kl-pagehead__title"><h1 class="kl-header__title">' . esc_html( $title ) . '</h1>';
		echo '<div class="kl-breadcrumb"><a href="' . esc_url( self::url() ) . '">KeyLion</a>';
		if ( $active !== $slug && isset( $pages[ $active ] ) ) {
			echo '<span aria-hidden="true">/</span><a href="' . esc_url( self::url( $active ) ) . '">' . esc_html( $pages[ $active ]['title'] ) . '</a>';
		}
		echo '<span aria-hidden="true">/</span><span>' . esc_html( $title ) . '</span></div></div>';
		echo '<div class="kl-toolbar__actions">';
		do_action( 'keylion_header_actions', $slug );
		echo '</div></div><hr class="wp-header-end" />';

		do_action( 'keylion_before_notices', $slug );
		self::render_notices();
		call_user_func( $pages[ $slug ]['cb'] );

		echo '</div></main>';
		echo '<footer class="kl-footer"><div class="kl-container"><span>KeyLion ' . esc_html( KEYLION_VERSION ) . '</span></div></footer>';
		echo '</div></div>';
	}

	public static function notice_messages() {
		return apply_filters(
			'keylion_notice_messages',
			array(
				'saved'   => __( 'Saved.', 'keylion' ),
				'deleted' => __( 'Deleted.', 'keylion' ),
			)
		);
	}

	private static function render_notices() {
		// Display only: values are read from the URL after a redirect and escaped on output.
		if ( ! empty( $_GET['kl_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$code     = sanitize_key( wp_unslash( $_GET['kl_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			$messages = self::notice_messages();
			if ( isset( $messages[ $code ] ) ) {
				KeyLion_UI::notice( esc_html( $messages[ $code ] ), 'ok' );
			}
		}
		if ( ! empty( $_GET['kl_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			KeyLion_UI::notice( esc_html( sanitize_text_field( wp_unslash( $_GET['kl_error'] ) ) ), 'error' ); // phpcs:ignore WordPress.Security.NonceVerification
		}
	}

	/** Hidden fields for a form that posts to admin-post.php. */
	public static function nonce_fields( $action ) {
		echo '<input type="hidden" name="action" value="' . esc_attr( 'keylion_' . $action ) . '" />';
		wp_nonce_field( 'keylion_' . $action, '_kl_nonce' );
	}

	/** Same check for link actions: a URL carrying the nonce. */
	public static function action_url( $action, $args = array() ) {
		$args['action'] = 'keylion_' . $action;
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'keylion_' . $action, '_kl_nonce' );
	}

	/** Permission and nonce check for every admin-post handler. */
	public static function verify( $action ) {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'keylion' ), 403 );
		}
		check_admin_referer( 'keylion_' . $action, '_kl_nonce' );
	}

	public static function redirect( $slug, $args = array() ) {
		wp_safe_redirect( self::url( $slug, $args ) );
		exit;
	}

	/** Setup checks shown on the dashboard. Add-ons can add their own. */
	public static function health_checks() {
		$checks   = array();
		$checks[] = array(
			'ok'    => wp_is_using_https(),
			'label' => __( 'Site uses HTTPS', 'keylion' ),
			'help'  => __( 'License calls should travel over HTTPS. Switch the site address to https.', 'keylion' ),
		);
		$checks[] = array(
			'ok'    => function_exists( 'sodium_crypto_sign_detached' ),
			'label' => __( 'Signing library available', 'keylion' ),
			'help'  => __( 'PHP sodium is needed to sign license responses.', 'keylion' ),
		);
		if ( class_exists( 'KeyLion_Crypto', false ) ) {
			$checks[] = array(
				'ok'    => KeyLion_Crypto::has_keys(),
				'label' => __( 'Signing keys created', 'keylion' ),
				'help'  => __( 'Deactivate and activate KeyLion to create them.', 'keylion' ),
			);
		}
		if ( class_exists( 'KeyLion_Releases', false ) ) {
			$checks[] = array(
				'ok'    => KeyLion_Releases::storage_ready(),
				'label' => __( 'Release folder is private', 'keylion' ),
				'help'  => __( 'KeyLion could not create a protected folder for update zips.', 'keylion' ),
			);
		}
		return apply_filters( 'keylion_health_checks', $checks );
	}

	public static function render_dashboard() {
		$stats = class_exists( 'KeyLion_Licenses', false ) ? KeyLion_Licenses::stats() : array();
		$cards = array(
			'active'      => __( 'Active licenses', 'keylion' ),
			'activations' => __( 'Active sites', 'keylion' ),
			'expiring'    => __( 'Expiring in 30 days', 'keylion' ),
			'flagged'     => __( 'Flagged keys', 'keylion' ),
		);
		echo '<div class="kl-grid">';
		foreach ( $cards as $key => $label ) {
			echo '<div class="kl-stat"><span class="kl-stat__value">' . esc_html( number_format_i18n( isset( $stats[ $key ] ) ? (int) $stats[ $key ] : 0 ) ) . '</span><span class="kl-stat__label">' . esc_html( $label ) . '</span></div>';
		}
		echo '</div>';

		echo '<div class="kl-pair">';
		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Setup health', 'keylion' ) . '</h2><ul class="kl-health">';
		foreach ( self::health_checks() as $check ) {
			echo '<li>' . KeyLion_UI::badge( $check['ok'] ? 'ok' : 'warn', $check['ok'] ? __( 'OK', 'keylion' ) : __( 'Fix', 'keylion' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<span><strong>' . esc_html( $check['label'] ) . '</strong>';
			if ( ! $check['ok'] && ! empty( $check['help'] ) ) {
				echo '<br /><span class="kl-muted">' . esc_html( $check['help'] ) . '</span>';
			}
			echo '</span></li>';
		}
		echo '</ul></div>';

		if ( class_exists( 'KeyLion_Crypto', false ) && KeyLion_Crypto::has_keys() ) {
			echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Connect your software', 'keylion' ) . '</h2>';
			echo '<p class="kl-muted">' . esc_html__( 'Put these in the plugin or theme you sell (the SDK asks for them). Your customers never see them.', 'keylion' ) . '</p>';
			echo '<table class="kl-table"><tbody>';
			echo '<tr><th>' . esc_html__( 'Store address', 'keylion' ) . '</th><td><code class="kl-code">' . esc_html( untrailingslashit( home_url() ) ) . '</code> <button type="button" class="kl-btn kl-btn--sm" data-kl-copy="' . esc_attr( untrailingslashit( home_url() ) ) . '" data-kl-copied="' . esc_attr__( 'Copied', 'keylion' ) . '">' . esc_html__( 'Copy', 'keylion' ) . '</button></td></tr>';
			echo '<tr><th>' . esc_html__( 'Public key', 'keylion' ) . '</th><td><code class="kl-code">' . esc_html( KeyLion_Crypto::public_key() ) . '</code> <button type="button" class="kl-btn kl-btn--sm" data-kl-copy="' . esc_attr( KeyLion_Crypto::public_key() ) . '" data-kl-copied="' . esc_attr__( 'Copied', 'keylion' ) . '">' . esc_html__( 'Copy', 'keylion' ) . '</button></td></tr>';
			echo '</tbody></table></div>';
		}

		echo '</div>';

		if ( class_exists( 'KeyLion_Logger', false ) ) {
			echo '<div class="kl-card kl-card--table"><h2 class="kl-card__title">' . esc_html__( 'Recent activity', 'keylion' ) . '</h2>';
			KeyLion_Logger::render_table( KeyLion_Logger::recent( 8 ) );
			echo '</div>';
		}
	}
}
