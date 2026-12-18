<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress personal data export / erase integration and suggested privacy policy text.
 */
class AbandonPulse_Privacy {

	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	public static function register_exporter( $exporters ) {
		$exporters['abandonpulse'] = array(
			'exporter_friendly_name' => __( 'AbandonPulse saved carts', 'abandonpulse-cart-tracker' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['abandonpulse'] = array(
			'eraser_friendly_name' => __( 'AbandonPulse saved carts', 'abandonpulse-cart-tracker' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

    // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- fixed callback signature.
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$table = AbandonPulse_DB::table( 'carts' );
		$log   = AbandonPulse_DB::table( 'log' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s ORDER BY id ASC", $email ) );

		$data = array();
		foreach ( (array) $rows as $cart ) {
			$names = array();
			$items = json_decode( (string) $cart->items, true );
			foreach ( is_array( $items ) ? $items : array() as $item ) {
				$names[] = ( isset( $item['name'] ) ? $item['name'] : '' ) . ' x ' . (int) ( isset( $item['quantity'] ) ? $item['quantity'] : 1 );
			}
			$data[] = array(
				'group_id'          => 'abandonpulse_carts',
				'group_label'       => __( 'Saved carts', 'abandonpulse-cart-tracker' ),
				'group_description' => __( 'Carts saved so the store can see which orders were not completed.', 'abandonpulse-cart-tracker' ),
				'item_id'           => 'abandonpulse-cart-' . (int) $cart->id,
				'data'              => array(
					array(
						'name'  => __( 'Email', 'abandonpulse-cart-tracker' ),
						'value' => $cart->email,
					),
					array(
						'name'  => __( 'First name', 'abandonpulse-cart-tracker' ),
						'value' => $cart->first_name,
					),
					array(
						'name'  => __( 'Items', 'abandonpulse-cart-tracker' ),
						'value' => implode( ', ', $names ),
					),
					array(
						'name'  => __( 'Cart total', 'abandonpulse-cart-tracker' ),
						'value' => $cart->total . ' ' . $cart->currency,
					),
					array(
						'name'  => __( 'Status', 'abandonpulse-cart-tracker' ),
						'value' => $cart->status,
					),
					array(
						'name'  => __( 'Created (UTC)', 'abandonpulse-cart-tracker' ),
						'value' => $cart->created_at,
					),
					array(
						'name'  => __( 'Last activity (UTC)', 'abandonpulse-cart-tracker' ),
						'value' => $cart->last_activity,
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erase carts and their send log. The unsubscribe list keeps only a salted hash of the address,
	 * so an erased person who had unsubscribed is not emailed again.
	 */
    // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- fixed callback signature.
	public static function erase( $email, $page = 1 ) {
		global $wpdb;
		$table = AbandonPulse_DB::table( 'carts' );
		$log   = AbandonPulse_DB::table( 'log' );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE email = %s", $email ) );
		foreach ( (array) $ids as $id ) {
			$wpdb->delete( $log, array( 'cart_id' => (int) $id ), array( '%d' ) );
		}
		$wpdb->delete( $table, array( 'email' => $email ), array( '%s' ) );
        // phpcs:enable
		return array(
			'items_removed'  => ! empty( $ids ),
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<h2>' . esc_html__( 'Abandoned carts', 'abandonpulse-cart-tracker' ) . '</h2><p>' . esc_html__( 'When you enter your email address at checkout, we save it together with the contents of your cart so the store can see which orders were not completed. Saved carts are deleted automatically after the retention period set by the store.', 'abandonpulse-cart-tracker' ) . '</p>';
		wp_add_privacy_policy_content( 'AbandonPulse', wp_kses_post( wpautop( $content, false ) ) );
	}
}
