<?php
/**
 * Plugin Name:       KeyLion
 * Plugin URI:        https://keylion.com
 * Description:       License manager for WooCommerce. Sell software, issue license keys, limit activations and deliver updates, all from one admin.
 * Version:           0.1.01
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Domain Path:       /languages
 * Text Domain:       keylion
 * Domain Path:       /languages
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KEYLION_VERSION', '0.1.01' );
define( 'KEYLION_DB_VERSION', '1' );
define( 'KEYLION_FILE', __FILE__ );
define( 'KEYLION_PATH', plugin_dir_path( __FILE__ ) );
define( 'KEYLION_URL', plugin_dir_url( __FILE__ ) );

require_once KEYLION_PATH . 'includes/class-keylion-plugin.php';

register_activation_hook( __FILE__, array( 'KeyLion_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'KeyLion_Plugin', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KEYLION_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KEYLION_FILE, true );
		}
	}
);

KeyLion_Plugin::instance();
