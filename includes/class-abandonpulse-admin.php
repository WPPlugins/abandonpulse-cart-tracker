<?php
// phpcs:disable WordPress.WP.Capabilities.Unknown -- manage_woocommerce is registered by WooCommerce, which this plugin requires.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens: dashboard (stats + carts) and settings.
 */
class AbandonPulse_Admin {

	private static $hooks = array();

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'option_page_capability_abandonpulse_settings', array( __CLASS__, 'settings_capability' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ABANDONPULSE_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function settings_capability() {
		return 'manage_woocommerce';
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=abandonpulse-settings' ) ) . '">' . esc_html__( 'Settings', 'abandonpulse-cart-tracker' ) . '</a>' );
		return $links;
	}

	public static function menu() {
		self::$hooks[] = add_submenu_page( 'woocommerce', __( 'AbandonPulse', 'abandonpulse-cart-tracker' ), __( 'AbandonPulse', 'abandonpulse-cart-tracker' ), 'manage_woocommerce', 'abandonpulse', array( __CLASS__, 'render_dashboard' ) );
		self::$hooks[] = add_submenu_page( 'woocommerce', __( 'AbandonPulse settings', 'abandonpulse-cart-tracker' ), __( 'Cart recovery settings', 'abandonpulse-cart-tracker' ), 'manage_woocommerce', 'abandonpulse-settings', array( __CLASS__, 'render_settings' ) );
	}

	public static function enqueue( $hook ) {
		if ( in_array( $hook, self::$hooks, true ) ) {
			wp_enqueue_style( 'abandonpulse-admin', ABANDONPULSE_URL . 'assets/css/admin.css', array(), ABANDONPULSE_VERSION );
		}
	}

	/* ------------------------------------------------------------------ settings registration */

	public static function register_settings() {
		$group = 'abandonpulse_settings';
		register_setting(
			$group,
			'abandonpulse_abandon_minutes',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_minutes' ),
				'default'           => 60,
			)
		);
		register_setting(
			$group,
			'abandonpulse_consent_mode',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_consent_mode' ),
				'default'           => 'notice',
			)
		);
		register_setting(
			$group,
			'abandonpulse_notice_text',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
			)
		);
		register_setting(
			$group,
			'abandonpulse_retention_days',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_retention' ),
				'default'           => 90,
			)
		);
		register_setting(
			$group,
			'abandonpulse_delete_data',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_yes_no' ),
				'default'           => 'no',
			)
		);
	}

	public static function sanitize_yes_no( $value ) {
		return 'yes' === $value ? 'yes' : 'no';
	}

	public static function sanitize_minutes( $value ) {
		return max( 5, min( 1440, absint( $value ) ) );
	}

	public static function sanitize_retention( $value ) {
		return max( 30, min( 365, absint( $value ) ) );
	}

	public static function sanitize_consent_mode( $value ) {
		return 'checkbox' === $value ? 'checkbox' : 'notice';
	}

	private static function notice() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['abandonpulse_msg'] ) ? sanitize_key( wp_unslash( $_GET['abandonpulse_msg'] ) ) : '';
		$err = get_option( 'abandonpulse_last_error' );
		if ( $err ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( /* translators: %s: error message */ __( 'AbandonPulse reported a problem: %s', 'abandonpulse-cart-tracker' ), $err ) ) . '</p></div>';
		}
	}

	/** Branded page header. The wp-header-end marker keeps WordPress notices below it. */
	private static function header( $title, $subtitle, $eyebrow = '' ) {
		echo '<div class="abandonpulse-hero"><div class="abandonpulse-brand">'
			. '<svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2l3 7 7 3-7 3-3 7-3-7-7-3 7-3z" fill="currentColor"/></svg>'
			. '<span>' . esc_html( strtoupper( $eyebrow ) ) . '</span></div>'
			. '<h1>' . esc_html( $title ) . '</h1>'
			. '<p>' . esc_html( $subtitle ) . '</p></div><hr class="wp-header-end">';
	}

	private static function footer() {
		echo '<p class="abandonpulse-foot">AbandonPulse &middot; v' . esc_html( ABANDONPULSE_VERSION ) . '</p>';
	}

	/* ------------------------------------------------------------------ dashboard */

	public static function render_dashboard() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
		$days   = isset( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 30;
		$days   = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
        // phpcs:enable

		$sum      = AbandonPulse_Stats::summary( $days );
		$per_page = 20;
		$list     = AbandonPulse_Stats::carts( $status, $search, $per_page, $paged );
		$statuses = AbandonPulse_Util::statuses();
		$base     = admin_url( 'admin.php?page=abandonpulse' );
		$price    = function ( $n ) {
			return wp_kses_post( wc_price( $n ) );
		};

		echo '<div class="wrap abandonpulse">';
		self::header( __( 'AbandonPulse', 'abandonpulse-cart-tracker' ), __( 'See which carts your shoppers leave behind and what they are worth.', 'abandonpulse-cart-tracker' ), __( 'Cart recovery', 'abandonpulse-cart-tracker' ) );
		self::notice();

		echo '<p class="abandonpulse-range">';
		foreach ( array( 7, 30, 90 ) as $d ) {
			$label = sprintf( /* translators: %d: number of days */ _n( 'Last %d day', 'Last %d days', $d, 'abandonpulse-cart-tracker' ), $d );
			echo '<a class="button' . ( $d === $days ? ' button-primary' : '' ) . '" href="' . esc_url( add_query_arg( 'days', $d, $base ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</p>';

		echo '<div class="abandonpulse-cards">';
		self::card( __( 'Carts abandoned', 'abandonpulse-cart-tracker' ), number_format_i18n( $sum['abandoned'] ), $price( $sum['abandoned_value'] ) );
		self::card( __( 'Bought later on their own', 'abandonpulse-cart-tracker' ), number_format_i18n( $sum['purchased'] ), $price( $sum['purchased_value'] ) );
		self::card( __( 'Still on the table', 'abandonpulse-cart-tracker' ), $price( max( 0, $sum['abandoned_value'] - $sum['purchased_value'] ) ), __( 'revenue in abandoned carts', 'abandonpulse-cart-tracker' ) );
		echo '</div>';
		self::upsell_box( __( 'Recover these carts automatically', 'abandonpulse-cart-tracker' ) );

		echo '<h2>' . esc_html__( 'Carts', 'abandonpulse-cart-tracker' ) . '</h2>';
		echo '<form method="get" class="abandonpulse-filter"><input type="hidden" name="page" value="abandonpulse"><input type="hidden" name="days" value="' . esc_attr( $days ) . '">';
		echo '<select name="status"><option value="">' . esc_html__( 'All statuses', 'abandonpulse-cart-tracker' ) . '</option>';
		foreach ( $statuses as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $status, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search email', 'abandonpulse-cart-tracker' ) . '"> ';
		echo '<button class="button" type="submit">' . esc_html__( 'Filter', 'abandonpulse-cart-tracker' ) . '</button></form>';

		echo '<table class="widefat striped abandonpulse-table"><thead><tr>';
		$headers = array( __( 'Email', 'abandonpulse-cart-tracker' ), __( 'Items', 'abandonpulse-cart-tracker' ), __( 'Total', 'abandonpulse-cart-tracker' ), __( 'Status', 'abandonpulse-cart-tracker' ) );
		$headers[] = __( 'Idle', 'abandonpulse-cart-tracker' );
		foreach ( $headers as $h ) {
			echo '<th>' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		if ( ! $list['rows'] ) {
			echo '<tr><td colspan="' . esc_attr( count( $headers ) ) . '">' . esc_html__( 'No carts yet. A cart appears here once a shopper enters their email address at checkout.', 'abandonpulse-cart-tracker' ) . '</td></tr>';
		}
		foreach ( $list['rows'] as $cart ) {
			$label = isset( $statuses[ $cart->status ] ) ? $statuses[ $cart->status ] : $cart->status;
			echo '<tr>';
			echo '<td>' . esc_html( $cart->email ) . '</td>';
			echo '<td>' . esc_html( (int) $cart->item_count ) . '</td>';
			echo '<td>' . wp_kses_post( wc_price( (float) $cart->total, array( 'currency' => $cart->currency ) ) ) . '</td>';
			echo '<td><span class="abandonpulse-badge abandonpulse-' . esc_attr( $cart->status ) . '">' . esc_html( $label ) . '</span></td>';
			$now  = AbandonPulse_Util::now();
			$idle = max( 0, $now - AbandonPulse_Util::to_time( $cart->last_activity ) );
			echo '<td title="' . esc_attr( $cart->last_activity . ' UTC' ) . '">' . esc_html( $idle < 60 ? __( 'just now', 'abandonpulse-cart-tracker' ) : human_time_diff( $now - $idle, $now ) ) . '</td>';
		}
		echo '</tbody></table>';

		$pages = (int) ceil( $list['total'] / $per_page );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg(
							'paged',
							'%#%',
							add_query_arg(
								array(
									'days'   => $days,
									'status' => $status,
									's'      => $search,
								),
								$base
							)
						),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			);
			echo '</div></div>';
		}
		self::footer();
		echo '</div>';
	}

	private static function card( $label, $value, $sub ) {
		echo '<div class="abandonpulse-card"><div class="abandonpulse-card-label">' . esc_html( $label ) . '</div>';
		echo '<div class="abandonpulse-card-value">' . wp_kses_post( $value ) . '</div>';
		echo '<div class="abandonpulse-card-sub">' . wp_kses_post( $sub ) . '</div></div>';
	}

	/* ------------------------------------------------------------------ settings page */

	public static function render_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			return;
		}

		echo '<div class="wrap abandonpulse">';
		self::header( __( 'Cart recovery settings', 'abandonpulse-cart-tracker' ), __( 'When a cart counts as abandoned, plus privacy options.', 'abandonpulse-cart-tracker' ), __( 'Settings', 'abandonpulse-cart-tracker' ) );
		self::notice();
		echo '<form method="post" action="options.php">';
		settings_fields( 'abandonpulse_settings' );

		echo '<h2>' . esc_html__( 'General', 'abandonpulse-cart-tracker' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="ap-min">' . esc_html__( 'Cart counts as abandoned after', 'abandonpulse-cart-tracker' ) . '</label></th><td><input id="ap-min" type="number" min="5" max="1440" name="abandonpulse_abandon_minutes" value="' . esc_attr( AbandonPulse_Cron::abandon_minutes() ) . '" class="small-text"> ' . esc_html__( 'minutes without activity', 'abandonpulse-cart-tracker' ) . '</td></tr>';
		echo '</table>';
		self::upsell_box( __( 'Email recovery is part of Gold', 'abandonpulse-cart-tracker' ) );

		$mode = AbandonPulse_Capture::consent_mode();
		echo '<h2>' . esc_html__( 'Consent and privacy', 'abandonpulse-cart-tracker' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Checkout consent', 'abandonpulse-cart-tracker' ) . '</th><td>';
		echo '<label><input type="radio" name="abandonpulse_consent_mode" value="notice"' . checked( $mode, 'notice', false ) . '> ' . esc_html__( 'Show a notice under the email field (fine in many regions)', 'abandonpulse-cart-tracker' ) . '</label><br>';
		echo '<label><input type="radio" name="abandonpulse_consent_mode" value="checkbox"' . checked( $mode, 'checkbox', false ) . '> ' . esc_html__( 'Require the shopper to tick a box (strict opt-in, e.g. for the EU)', 'abandonpulse-cart-tracker' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'You are responsible for choosing the setting that fits the laws where you sell.', 'abandonpulse-cart-tracker' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="ap-nt">' . esc_html__( 'Notice text', 'abandonpulse-cart-tracker' ) . '</label></th><td><textarea id="ap-nt" rows="2" class="large-text" name="abandonpulse_notice_text" placeholder="' . esc_attr( AbandonPulse_Capture::notice_text() ) . '">' . esc_textarea( get_option( 'abandonpulse_notice_text', '' ) ) . '</textarea></td></tr>';
		echo '<tr><th scope="row"><label for="ap-rd">' . esc_html__( 'Keep carts for', 'abandonpulse-cart-tracker' ) . '</label></th><td><input id="ap-rd" type="number" min="30" max="365" class="small-text" name="abandonpulse_retention_days" value="' . esc_attr( (int) get_option( 'abandonpulse_retention_days', 90 ) ) . '"> ' . esc_html__( 'days, then delete them automatically', 'abandonpulse-cart-tracker' ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'On uninstall', 'abandonpulse-cart-tracker' ) . '</th><td><input type="hidden" name="abandonpulse_delete_data" value="no"><label><input type="checkbox" name="abandonpulse_delete_data" value="yes"' . checked( get_option( 'abandonpulse_delete_data', 'no' ), 'yes', false ) . '> ' . esc_html__( 'Delete all AbandonPulse data when the plugin is deleted', 'abandonpulse-cart-tracker' ) . '</label></td></tr>';
		echo '</table>';

		submit_button();
		echo '</form>';

		self::footer();
		echo '</div>';
	}

	private static function upgrade_url() {
		$fs = function_exists( 'abandonpulse_fs' ) ? abandonpulse_fs() : null;
		if ( is_object( $fs ) && method_exists( $fs, 'get_upgrade_url' ) ) {
			return $fs->get_upgrade_url();
		}
		return 'https://trycommerceforge.com';
	}

	private static function upsell_box( $title ) {
		echo '<div class="abandonpulse-upsell"><h3>' . esc_html( $title ) . '</h3>';
		echo '<p>' . esc_html__( 'AbandonPulse Gold emails every shopper who leaves a cart behind: a timed three-email sequence with large product photos, a one-click link back to a rebuilt cart, and recovery tracking so you can see the revenue it wins back.', 'abandonpulse-cart-tracker' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( self::upgrade_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Upgrade to Gold', 'abandonpulse-cart-tracker' ) . '</a></p></div>';
	}
}
