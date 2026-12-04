<?php
/**
 * Database schema. Core owns every table; add-ons add rows and settings, never their own copy of keys.
 *
 * @package KeyLion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KeyLion_DB {

	public static function boot() {
		// Schema work happens in install() and maybe_upgrade().
	}

	/** Full table name, e.g. t( 'licenses' ) gives wp_keylion_licenses. */
	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'keylion_' . $name;
	}

	/** Current time in UTC, in the MySQL format used by every table. */
	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'keylion_db_version' ) !== KEYLION_DB_VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$licenses    = self::t( 'licenses' );
		$activations = self::t( 'activations' );
		$products    = self::t( 'products' );
		$generators  = self::t( 'generators' );
		$versions    = self::t( 'versions' );
		$logs        = self::t( 'logs' );

		// A NULL order_item_id (imported or hand-made keys) is allowed many times;
		// a real order item can only ever claim each sequence number once, which is what
		// makes "exactly one key per paid order" atomic.
		dbDelta(
			"CREATE TABLE {$licenses} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  key_hash char(64) NOT NULL,
  key_enc text NOT NULL,
  key_hint varchar(8) NOT NULL DEFAULT '',
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  order_item_id bigint(20) unsigned DEFAULT NULL,
  seq smallint(5) unsigned NOT NULL DEFAULT 1,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  email varchar(190) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'inactive',
  type varchar(20) NOT NULL DEFAULT 'single',
  parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  activation_limit int(10) unsigned NOT NULL DEFAULT 1,
  expires_at datetime DEFAULT NULL,
  flagged tinyint(1) NOT NULL DEFAULT 0,
  settings longtext,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY order_item_seq (order_item_id,seq),
  KEY key_hash (key_hash),
  KEY order_id (order_id),
  KEY product_id (product_id),
  KEY customer_id (customer_id),
  KEY email (email),
  KEY status (status),
  KEY expires_at (expires_at)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$activations} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  license_id bigint(20) unsigned NOT NULL,
  site_url varchar(190) NOT NULL,
  label varchar(190) NOT NULL DEFAULT '',
  token_hash char(64) NOT NULL DEFAULT '',
  ip varchar(45) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'active',
  is_staging tinyint(1) NOT NULL DEFAULT 0,
  software_version varchar(32) NOT NULL DEFAULT '',
  activated_at datetime NOT NULL,
  last_check_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY license_site (license_id,site_url),
  KEY status (status)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$products} (
  product_id bigint(20) unsigned NOT NULL,
  parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  settings longtext,
  status varchar(20) NOT NULL DEFAULT 'active',
  updated_at datetime NOT NULL,
  PRIMARY KEY  (product_id),
  KEY parent_id (parent_id),
  KEY status (status)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$generators} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  format longtext,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$versions} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  product_id bigint(20) unsigned NOT NULL,
  version varchar(32) NOT NULL,
  file_path varchar(255) NOT NULL,
  file_size bigint(20) unsigned NOT NULL DEFAULT 0,
  checksum char(64) NOT NULL DEFAULT '',
  changelog longtext,
  requires_wp varchar(16) NOT NULL DEFAULT '',
  requires_php varchar(16) NOT NULL DEFAULT '',
  tested_wp varchar(16) NOT NULL DEFAULT '',
  uploaded_by bigint(20) unsigned NOT NULL DEFAULT 0,
  uploaded_at datetime NOT NULL,
  is_current tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY product_id (product_id)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$logs} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  level varchar(10) NOT NULL DEFAULT 'info',
  type varchar(32) NOT NULL DEFAULT 'activity',
  message text NOT NULL,
  context longtext,
  license_id bigint(20) unsigned NOT NULL DEFAULT 0,
  ip varchar(45) NOT NULL DEFAULT '',
  route varchar(64) NOT NULL DEFAULT '',
  duration_ms int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY type (type),
  KEY license_id (license_id)
) {$charset};"
		);

		update_option( 'keylion_db_version', KEYLION_DB_VERSION, false );
	}
}
