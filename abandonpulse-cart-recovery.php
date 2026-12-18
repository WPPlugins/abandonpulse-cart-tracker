<?php
/**
 * Plugin Name: AbandonPulse – Abandoned Cart Tracker
 * Plugin URI:  https://trycommerceforge.com/abandonpulse/
 * Description: See which carts your shoppers abandon and how much revenue is left behind. Upgrade to Gold to win them back with automatic recovery emails.
 * Version:     1.2.1
 * Author:      CommerceForge
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: abandonpulse-cart-tracker
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( function_exists( 'abandonpulse_fs' ) && is_object( abandonpulse_fs() ) ) {
	// The other edition (free/Gold) is already loaded: let the Freemius SDK switch between them.
	abandonpulse_fs()->set_basename( false, __FILE__ );
} elseif ( function_exists( 'abandonpulse_activate' ) ) {
	// Another AbandonPulse is already running and the SDK cannot switch them: stay out of the way.
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-warning"><p><strong>AbandonPulse:</strong> another AbandonPulse plugin is already active. Deactivate it before using this one.</p></div>';
		}
	);
} else {
	/**
	 * DO NOT REMOVE THIS ELSE. It is essential for the function_exists() checks above to work.
	 */

	define( 'ABANDONPULSE_VERSION', '1.2.1' );
	define( 'ABANDONPULSE_FILE', __FILE__ );
	define( 'ABANDONPULSE_DIR', plugin_dir_path( __FILE__ ) );
	define( 'ABANDONPULSE_URL', plugin_dir_url( __FILE__ ) );

	// Freemius product ID and public key (the public key is safe to ship; never put the secret key in code).
	define( 'ABANDONPULSE_FS_ID', '45547' );
	define( 'ABANDONPULSE_FS_KEY', 'pk_062fce3fc6a2b6f257c3b81645365' );

	// ── Freemius SDK integration (loaded only if present, never fatals without it) ──
	if ( ! function_exists( 'abandonpulse_fs' ) ) {
		// Create a helper function for easy SDK access.
		function abandonpulse_fs() {
			global $abandonpulse_fs;

			if ( ! isset( $abandonpulse_fs ) ) {
				$sdk = __DIR__ . '/vendor/freemius/start.php';
				if ( '' === ABANDONPULSE_FS_ID || '' === ABANDONPULSE_FS_KEY || ! file_exists( $sdk ) ) {
					return null;
				}
				require_once $sdk;

				$abandonpulse_fs = fs_dynamic_init(
					array(
						'id'                  => ABANDONPULSE_FS_ID,
						'slug'                => 'abandonpulse-cart-tracker',
						'type'                => 'plugin',
						'public_key'          => ABANDONPULSE_FS_KEY,
						'is_premium'          => false,
						'premium_suffix'      => 'Gold',
						'has_premium_version' => true,
						'has_addons'          => false,
						'has_paid_plans'      => true,
						'is_org_compliant'    => true,
						'trial'               => array(
							'days'               => 14,
							'is_require_payment' => false,
						),
						'menu'                => array(
							'slug'    => 'abandonpulse',
							'support' => false,
							'parent'  => array(
								'slug' => 'woocommerce',
							),
						),
					)
				);
			}

			return $abandonpulse_fs;
		}

		// Init Freemius.
		abandonpulse_fs();
		// Signal that SDK was initiated.
		do_action( 'abandonpulse_fs_loaded' );
	}

	require_once ABANDONPULSE_DIR . 'includes/class-abandonpulse-util.php';
	require_once ABANDONPULSE_DIR . 'includes/class-abandonpulse-db.php';
	require_once ABANDONPULSE_DIR . 'includes/class-abandonpulse-capture.php';
	require_once ABANDONPULSE_DIR . 'includes/class-abandonpulse-cron.php';
	require_once ABANDONPULSE_DIR . 'includes/class-abandonpulse-recover.php';
	require_once ABANDONPULSE_DIR . 'includes/class-abandonpulse-stats.php';
	require_once ABANDONPULSE_DIR . 'includes/class-abandonpulse-privacy.php';
	require_once ABANDONPULSE_DIR . 'includes/class-abandonpulse-admin.php';

	function abandonpulse_activate() {
		delete_option( 'abandonpulse_last_error' );
		try {
			AbandonPulse_DB::install();
			AbandonPulse_Cron::schedule();
		} catch ( \Throwable $e ) {
			update_option( 'abandonpulse_last_error', $e->getMessage(), false );
		}
	}
	register_activation_hook( __FILE__, 'abandonpulse_activate' );

	function abandonpulse_deactivate() {
		AbandonPulse_Cron::unschedule();
	}
	register_deactivation_hook( __FILE__, 'abandonpulse_deactivate' );


	// Declare compatibility with WooCommerce HPOS (custom order tables) and the block-based cart/checkout.
	add_action(
		'before_woocommerce_init',
		function () {
			if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ABANDONPULSE_FILE, true );
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', ABANDONPULSE_FILE, true );
			}
		}
	);

	function abandonpulse_boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'AbandonPulse requires WooCommerce to be installed and active.', 'abandonpulse-cart-tracker' ) . '</p></div>';
				}
			);
			return;
		}
		// Self-heal: create or upgrade the tables on any load, not only on activation.
		AbandonPulse_DB::maybe_upgrade();

		AbandonPulse_Capture::init();
		AbandonPulse_Cron::init();
		AbandonPulse_Recover::init();
		AbandonPulse_Privacy::init();
		AbandonPulse_Admin::init();
	}
	add_action( 'plugins_loaded', 'abandonpulse_boot', 5 );
}
