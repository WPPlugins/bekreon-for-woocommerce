<?php
/**
 * Plugin Name:       Bekreon for WooCommerce
 * Description:       Logo proof approval for Embleon for WooCommerce: upload a proof, the customer approves or asks for changes through a secure link, and the order waits until the proof is approved.
 * Version:           1.0.2
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * Author:            V Produkter
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bekreon-for-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 8.2
 * WC tested up to:   11.3.0
 *
 * Keep Plugin Name, Version, and Text Domain in sync with includes/Identity.php.
 * @package Bekreon
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'BEKREON_FILE' ) ) {
	// Another copy of Bekreon is already loaded on this request.
	return;
}

define( 'BEKREON_FILE', __FILE__ );
define( 'BEKREON_DIR', plugin_dir_path( __FILE__ ) );
define( 'BEKREON_URL', plugin_dir_url( __FILE__ ) );

$bekreon_autoload = BEKREON_DIR . 'vendor/autoload.php';
if ( is_readable( $bekreon_autoload ) ) {
	require_once $bekreon_autoload;
} else {
	require_once BEKREON_DIR . 'includes/Autoloader.php';
	VProdukter\Bekreon\Autoloader::register();
}

define( 'BEKREON_VERSION', \VProdukter\Bekreon\Identity::VERSION );

register_activation_hook( BEKREON_FILE, array( 'VProdukter\Bekreon\Install', 'activate' ) );
register_deactivation_hook( BEKREON_FILE, array( 'VProdukter\Bekreon\Install', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BEKREON_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', BEKREON_FILE, true );
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! class_exists( 'WooCommerce' ) || ! defined( 'EMBLEON_PLUGIN_FILE' ) ) {
			add_action( 'admin_notices', 'bekreon_missing_dependency_notice' );
			return;
		}

		VProdukter\Bekreon\Plugin::init();
	},
	20
);

if ( ! function_exists( 'bekreon_missing_dependency_notice' ) ) {
	/**
	 * Notice shown when WooCommerce or Embleon is not active.
	 *
	 * @return void
	 */
	function bekreon_missing_dependency_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-warning"><p>';
		echo esc_html(
			sprintf(
				/* translators: %s: plugin name */
				__( '%s requires WooCommerce and Embleon for WooCommerce. Nothing has been changed.', 'bekreon-for-woocommerce' ),
				\VProdukter\Bekreon\Identity::NAME
			)
		);
		echo '</p></div>';
	}
}
