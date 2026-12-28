<?php
/**
 * Plugin bootstrap and module loader.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class KeyLion_Plugin {

	/** @var KeyLion_Plugin|null */
	private static $instance = null;

	/** @var string[] Loaded module class names. */
	private $loaded = array();

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'boot' ), 20 );
	}

	/**
	 * Modules in load order. Each one is a class in includes/class-keylion-*.php
	 * with a static boot() method. A missing file is skipped, so every patch
	 * leaves the plugin in a working state.
	 *
	 * @return string[]
	 */
	public static function modules() {
		$modules = array(
			'KeyLion_Settings',
			'KeyLion_Crypto',
			'KeyLion_DB',
			'KeyLion_Logger',
			'KeyLion_Admin',
			'KeyLion_Theme',
			'KeyLion_Generators',
			'KeyLion_Licenses',
			'KeyLion_Orders',
			'KeyLion_Products',
			'KeyLion_Product_Groups',
			'KeyLion_Product_Categories',
			'KeyLion_Unlocks',
			'KeyLion_Search',
			'KeyLion_Releases',
			'KeyLion_Rest',
			'KeyLion_Abuse',
			'KeyLion_Flag_Dot',
			'KeyLion_Account',
			'KeyLion_Downloads',
			'KeyLion_Tools',
			'KeyLion_Promo',
			'KeyLion_Promo_Addons',
		);
		return apply_filters( 'keylion_modules', $modules );
	}

	public function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'notice_missing_woocommerce' ) );
			return;
		}

		foreach ( self::modules() as $class ) {
			if ( ! self::load_class( $class ) ) {
				continue;
			}
			if ( method_exists( $class, 'boot' ) ) {
				call_user_func( array( $class, 'boot' ) );
			}
			$this->loaded[] = $class;
		}

		if ( class_exists( 'KeyLion_DB', false ) ) {
			KeyLion_DB::maybe_upgrade();
		}

		/**
		 * Fires when KeyLion core is ready. Add-ons hook here.
		 */
		do_action( 'keylion_loaded', $this );
	}

	/**
	 * Load includes/class-keylion-<name>.php for a KeyLion_<Name> class.
	 *
	 * @param string $class Class name.
	 * @return bool
	 */
	public static function load_class( $class ) {
		if ( class_exists( $class, false ) ) {
			return true;
		}
		$file = KEYLION_PATH . 'includes/class-' . str_replace( '_', '-', strtolower( $class ) ) . '.php';
		if ( ! is_readable( $file ) ) {
			return false;
		}
		require_once $file;
		return class_exists( $class, false );
	}

	public function is_loaded( $class ) {
		return in_array( $class, $this->loaded, true );
	}

	public function notice_missing_woocommerce() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'KeyLion needs WooCommerce to be installed and active.', 'keylion' ) . '</p></div>';
	}

	public static function activate() {
		foreach ( array( 'KeyLion_Settings', 'KeyLion_Crypto', 'KeyLion_DB' ) as $class ) {
			self::load_class( $class );
		}
		if ( class_exists( 'KeyLion_DB', false ) ) {
			KeyLion_DB::install();
		}
		if ( class_exists( 'KeyLion_Crypto', false ) ) {
			KeyLion_Crypto::ensure_keys();
		}
		if ( self::load_class( 'KeyLion_Releases' ) ) {
			KeyLion_Releases::ensure_storage();
		}
		if ( ! wp_next_scheduled( 'keylion_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'keylion_daily' );
		}
		flush_rewrite_rules();
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'keylion_daily' );
		flush_rewrite_rules();
	}
}
