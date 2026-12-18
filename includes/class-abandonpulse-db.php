<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database tables: carts, log and the unsubscribe suppression list.
 */
class AbandonPulse_DB {

	const VERSION = '1.0.0';

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'abandonpulse_' . $name;
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$carts   = self::table( 'carts' );
		$log     = self::table( 'log' );
		$supp    = self::table( 'suppressed' );

		dbDelta(
			"CREATE TABLE {$carts} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  token varchar(32) NOT NULL,
  session_key varchar(64) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  email varchar(190) NOT NULL DEFAULT '',
  first_name varchar(100) NOT NULL DEFAULT '',
  items longtext NULL,
  item_count int(11) NOT NULL DEFAULT 0,
  total decimal(18,4) NOT NULL DEFAULT 0,
  currency varchar(10) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'active',
  consent tinyint(1) NOT NULL DEFAULT 0,
  consent_at datetime NULL,
  created_at datetime NOT NULL,
  last_activity datetime NOT NULL,
  abandoned_at datetime NULL,
  step_sent tinyint(3) NOT NULL DEFAULT 0,
  next_send_at datetime NULL,
  last_sent_at datetime NULL,
  fail_count tinyint(3) NOT NULL DEFAULT 0,
  restored_at datetime NULL,
  recovered_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  recovered_total decimal(18,4) NOT NULL DEFAULT 0,
  recovered_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token (token),
  KEY session_key (session_key),
  KEY email (email),
  KEY status_next (status,next_send_at)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$log} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  cart_id bigint(20) unsigned NOT NULL DEFAULT 0,
  step tinyint(3) NOT NULL DEFAULT 0,
  channel varchar(20) NOT NULL DEFAULT 'email',
  sent_at datetime NOT NULL,
  result varchar(20) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY cart_id (cart_id),
  KEY sent_at (sent_at)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$supp} (
  email_hash varchar(64) NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (email_hash)
) {$charset};"
		);

		update_option( 'abandonpulse_db_version', self::VERSION, false );
	}

	/** Create or upgrade the tables when the stored version is missing or old. */
	public static function maybe_upgrade() {
		if ( get_option( 'abandonpulse_db_version' ) !== self::VERSION ) {
			self::install();
		}
	}
}
