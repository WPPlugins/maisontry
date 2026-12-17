<?php
/**
 * Plugin Name:          MaisonTry
 * Plugin URI:           https://maisontry.com/integrations/woocommerce
 * Description:          Let shoppers see your clothes on themselves before they buy. Adds a "Try it on" button to WooCommerce product pages.
 * Version:              0.1.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               MaisonTry
 * Author URI:           https://maisontry.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          maisontry
 * WC requires at least: 8.5
 * WC tested up to:      11.3
 *
 * @package TryOnMe
 */

defined( 'ABSPATH' ) || exit;

define( 'TRYONME_VERSION', '0.1.0' );
define( 'TRYONME_FILE', __FILE__ );
define( 'TRYONME_DIR', plugin_dir_path( __FILE__ ) );
define( 'TRYONME_URL', plugin_dir_url( __FILE__ ) );

// PSR-4 style autoloader for TryOnMe\* classes in src/ (no Composer needed at runtime).
spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'TryOnMe\\' ) ) {
			return;
		}
		$path = TRYONME_DIR . 'src/' . str_replace( '\\', '/', substr( $class_name, 8 ) ) . '.php';
		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);

// Works with WooCommerce's order tables (HPOS) and the Cart & Checkout blocks.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', TRYONME_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', TRYONME_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'TryOnMe\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TryOnMe\\Plugin', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'MaisonTry needs WooCommerce to be installed and active.', 'maisontry' ) . '</p></div>';
				}
			);
			return;
		}
		TryOnMe\Plugin::instance()->boot();
	}
);
