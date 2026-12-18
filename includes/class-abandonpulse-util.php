<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small shared helpers. All stored times are UTC.
 */
class AbandonPulse_Util {

	/** Current Unix time. Filterable so tests and tools can control the clock. */
	public static function now() {
		return (int) apply_filters( 'abandonpulse_now', time() );
	}

	/** A UTC MySQL datetime string, $offset seconds from now. */
	public static function ts( $offset = 0 ) {
		return gmdate( 'Y-m-d H:i:s', self::now() + (int) $offset );
	}

	/** Parse a stored UTC datetime into a Unix timestamp (0 if empty). */
	public static function to_time( $mysql ) {
		if ( empty( $mysql ) ) {
			return 0;
		}
		return (int) strtotime( $mysql . ' UTC' );
	}

	public static function email_hash( $email ) {
		return hash( 'sha256', strtolower( trim( (string) $email ) ) . wp_salt() );
	}

	public static function is_suppressed( $email ) {
		global $wpdb;
		$table = AbandonPulse_DB::table( 'suppressed' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT email_hash FROM {$table} WHERE email_hash = %s", self::email_hash( $email ) ) );
		return ! empty( $found );
	}

	public static function suppress( $email ) {
		global $wpdb;
		$table = AbandonPulse_DB::table( 'suppressed' );
		if ( self::is_suppressed( $email ) ) {
			return;
		}
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			$table,
			array(
				'email_hash' => self::email_hash( $email ),
				'created_at' => self::ts(),
			),
			array( '%s', '%s' )
		);
	}

	public static function restore_url( $token ) {
		return add_query_arg( 'abandonpulse_restore', rawurlencode( $token ), home_url( '/' ) );
	}

	public static function valid_token( $token ) {
		return is_string( $token ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $token );
	}

	public static function new_token() {
		return bin2hex( random_bytes( 16 ) );
	}

	public static function statuses() {
		return array(
			'active'       => __( 'Active', 'abandonpulse-cart-tracker' ),
			'abandoned'    => __( 'Abandoned', 'abandonpulse-cart-tracker' ),
			'converted'    => __( 'Purchased', 'abandonpulse-cart-tracker' ),
			'empty'        => __( 'Cart emptied', 'abandonpulse-cart-tracker' ),
		);
	}
}
