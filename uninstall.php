<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 * Data is kept unless the store owner switched on "Delete all KeyLion data".
 *
 * @package KeyLion
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$keylion_settings = get_option( 'keylion_settings', array() );

if ( empty( $keylion_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;

foreach ( array( 'licenses', 'activations', 'products', 'generators', 'versions', 'logs' ) as $keylion_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . 'keylion_' . $keylion_table ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

foreach ( array( 'keylion_settings', 'keylion_theme', 'keylion_db_version', 'keylion_secret', 'keylion_sign_secret', 'keylion_sign_public', 'keylion_update_wait' ) as $keylion_option ) {
	delete_option( $keylion_option );
}

wp_clear_scheduled_hook( 'keylion_daily' );
