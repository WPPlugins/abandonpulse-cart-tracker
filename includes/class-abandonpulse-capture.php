<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Captures carts. A cart is only stored once the shopper's email address is known.
 */
class AbandonPulse_Capture {

	private static $dirty = false;

	public static function init() {
		// Any cart change just flags the request; the cart is saved once, at shutdown.
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'flag' ) );
		add_action( 'woocommerce_cart_item_removed', array( __CLASS__, 'flag' ) );
		add_action( 'woocommerce_cart_item_restored', array( __CLASS__, 'flag' ) );
		add_action( 'woocommerce_after_cart_item_quantity_update', array( __CLASS__, 'flag' ) );
		add_action( 'woocommerce_cart_emptied', array( __CLASS__, 'flag' ) );
		add_action( 'woocommerce_cart_updated', array( __CLASS__, 'flag' ) );
		// Block checkout: fires when the shopper's contact/billing details are sent to the Store API.
		add_action( 'woocommerce_store_api_cart_update_customer_from_request', array( __CLASS__, 'flag' ) );
		add_action( 'shutdown', array( __CLASS__, 'save_if_dirty' ) );

		add_action( 'wp_ajax_abandonpulse_capture_email', array( __CLASS__, 'ajax_capture_email' ) );
		add_action( 'wp_ajax_nopriv_abandonpulse_capture_email', array( __CLASS__, 'ajax_capture_email' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function flag() {
		self::$dirty = true;
	}

	public static function save_if_dirty() {
		if ( self::$dirty ) {
			self::$dirty = false;
			self::save_cart();
		}
	}

	public static function enqueue() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		wp_enqueue_script( 'abandonpulse-capture', ABANDONPULSE_URL . 'assets/js/capture.js', array(), ABANDONPULSE_VERSION, true );
		wp_localize_script(
			'abandonpulse-capture',
			'abandonPulseCfg',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'abandonpulse_capture' ),
				'mode'    => self::consent_mode(),
				'notice'  => self::notice_text(),
				'label'   => __( 'Save my cart so I can finish my order later', 'abandonpulse-cart-tracker' ),
			)
		);
	}

	public static function consent_mode() {
		return 'checkbox' === get_option( 'abandonpulse_consent_mode', 'notice' ) ? 'checkbox' : 'notice';
	}

	public static function notice_text() {
		$default = __( 'Your email and the items in your cart are saved while you check out, so your order is not lost.', 'abandonpulse-cart-tracker' );
		$text    = get_option( 'abandonpulse_notice_text', '' );
		return '' !== trim( (string) $text ) ? (string) $text : $default;
	}

	/** AJAX: the shopper typed an email address at checkout. */
	public static function ajax_capture_email() {
		check_ajax_referer( 'abandonpulse_capture', 'nonce' );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			wp_send_json_error( 'email', 400 );
		}
		$consent = isset( $_POST['consent'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['consent'] ) );

		if ( ! function_exists( 'WC' ) || ! WC() ) {
			wp_send_json_error( 'wc', 400 );
		}
		if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		if ( WC()->session ) {
			WC()->session->set( 'abandonpulse_email', $email );
		}
		self::save_cart( $email, $consent );
		wp_send_json_success();
	}

	/** The best email address we know for the current shopper ('' if none). */
	public static function current_email() {
		if ( is_user_logged_in() ) {
			$user = wp_get_current_user();
			if ( $user && is_email( $user->user_email ) ) {
				return $user->user_email;
			}
		}
		if ( WC()->session ) {
			$saved = WC()->session->get( 'abandonpulse_email' );
			if ( $saved && is_email( $saved ) ) {
				return $saved;
			}
		}
		if ( WC()->customer ) {
			$billing = WC()->customer->get_billing_email();
			if ( $billing && is_email( $billing ) ) {
				return $billing;
			}
		}
		return '';
	}

	/**
	 * Create or update the stored cart for the current session.
	 *
	 * @param string|null $email   Email just captured (null = work it out).
	 * @param bool|null   $consent Explicit consent given (null = unchanged).
	 */
	public static function save_cart( $email = null, $consent = null ) {
		global $wpdb;
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
			return;
		}
		if ( ! WC()->cart ) {
			return;
		}
		// Do not record orders being placed from the dashboard or by robots without a session.
		$session_key = (string) WC()->session->get_customer_id();
		if ( '' === $session_key ) {
			return;
		}
		$email = ( null === $email || '' === $email ) ? self::current_email() : $email;
		if ( '' === $email || ! is_email( $email ) ) {
			return; // No email, nothing we could send: store nothing.
		}

		$table = AbandonPulse_DB::table( 'carts' );
		$now   = AbandonPulse_Util::ts();
		$empty = WC()->cart->is_empty();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE session_key = %s AND status IN ('active','abandoned','empty') ORDER BY id DESC LIMIT 1",
				$session_key
			)
		);
        // phpcs:enable

		if ( $empty ) {
			if ( $row ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					array(
						'status'        => 'empty',
						'last_activity' => $now,
						'next_send_at'  => null,
					),
					array( 'id' => (int) $row->id ),
					array( '%s', '%s', '%s' ),
					array( '%d' )
				);
			}
			return;
		}

		$items = self::cart_items();
		$data  = array(
			'email'         => $email,
			'user_id'       => (int) get_current_user_id(),
			'first_name'    => self::first_name(),
			'items'         => wp_json_encode( $items ),
			'item_count'    => (int) WC()->cart->get_cart_contents_count(),
			'total'         => (float) WC()->cart->get_cart_contents_total() + (float) WC()->cart->get_cart_contents_tax(),
			'currency'      => get_woocommerce_currency(),
			'last_activity' => $now,
		);
		$fmt   = array( '%s', '%d', '%s', '%s', '%d', '%f', '%s', '%s' );

		if ( true === $consent ) {
			$data['consent']    = 1;
			$data['consent_at'] = $now;
			$fmt[]              = '%d';
			$fmt[]              = '%s';
		}

		if ( $row ) {
			// Shopper is back and changed the cart: it is active again (steps already sent are kept).
			$data['status'] = 'active';
			$fmt[]          = '%s';
			if ( 'abandoned' === $row->status || 'empty' === $row->status ) {
				$data['next_send_at'] = null;
				$fmt[]                = '%s';
			}
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, $data, array( 'id' => (int) $row->id ), $fmt, array( '%d' ) );
			return;
		}

		$data['token']       = AbandonPulse_Util::new_token();
		$data['session_key'] = $session_key;
		$data['status']      = 'active';
		$data['created_at']  = $now;
		$fmt                 = array_merge( $fmt, array( '%s', '%s', '%s', '%s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert( $table, $data, $fmt );
	}

	private static function first_name() {
		if ( is_user_logged_in() ) {
			$user  = wp_get_current_user();
			$first = trim( (string) $user->first_name );
			if ( '' !== $first ) {
				return $first;
			}
		}
		if ( WC()->customer ) {
			$first = trim( (string) WC()->customer->get_billing_first_name() );
			if ( '' !== $first ) {
				return $first;
			}
		}
		return '';
	}

	/** The cart as plain data, enough to rebuild it later and to show it in an email. */
	private static function cart_items() {
		$items = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$product = isset( $item['data'] ) ? $item['data'] : null;
			if ( ! $product ) {
				continue;
			}
			$image   = $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'medium' ) : '';
			$items[] = array(
				'product_id'   => (int) $item['product_id'],
				'variation_id' => (int) $item['variation_id'],
				'quantity'     => (int) $item['quantity'],
				'variation'    => isset( $item['variation'] ) && is_array( $item['variation'] ) ? $item['variation'] : array(),
				'name'         => wp_strip_all_tags( $product->get_name() ),
				'line_total'   => (float) $item['line_total'],
				'image'        => $image ? esc_url_raw( $image ) : '',
			);
		}
		return $items;
	}
}
