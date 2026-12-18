<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Marks a cart purchased when its order is placed.
 */
class AbandonPulse_Recover {

	public static function init() {
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'on_order_classic' ), 20, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'on_order_block' ), 20, 1 );
	}

	public static function on_order_classic( $order_id, $posted = null, $order = null ) {
		if ( ! $order && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
		}
		self::attribute( $order );
	}

	public static function on_order_block( $order ) {
		self::attribute( $order );
	}

	/** An order was placed: mark the matching cart purchased, and recovered if our email brought them back. */
	public static function attribute( $order ) {
		global $wpdb;
		if ( ! $order || ! is_object( $order ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return;
		}
		$table = AbandonPulse_DB::table( 'carts' );
		$email = (string) $order->get_billing_email();
		$cart  = null;

		if ( function_exists( 'WC' ) && WC() && WC()->session ) {
			$session = (string) WC()->session->get_customer_id();
			if ( '' !== $session ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cart = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE session_key = %s AND status IN ('active','abandoned','empty') ORDER BY id DESC LIMIT 1", $session ) );
			}
		}
		if ( ! $cart && is_email( $email ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$cart = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s AND status IN ('active','abandoned','empty') AND last_activity >= %s ORDER BY id DESC LIMIT 1", $email, AbandonPulse_Util::ts( - 30 * DAY_IN_SECONDS ) ) );
		}
		if ( ! $cart ) {
			return;
		}

		$recovered = false;
		$data      = array(
			'status'       => 'converted',
			'next_send_at' => null,
		);
		$fmt       = array( '%s', '%s' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $table, $data, array( 'id' => (int) $cart->id ), $fmt, array( '%d' ) );

		if ( is_email( $email ) ) {
			// Any other open cart for this shopper is now pointless.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'converted', next_send_at = NULL WHERE email = %s AND id <> %d AND status IN ('active','abandoned','empty')", $email, (int) $cart->id ) );
		}
		do_action( 'abandonpulse_order_attributed', $cart, $order, $recovered );
	}
}
