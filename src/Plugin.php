<?php
/**
 * Wires the plugin together.
 *
 * @package TryOnMe
 */

namespace TryOnMe;

use TryOnMe\Admin\ProductFields;
use TryOnMe\Admin\ProductList;
use TryOnMe\Admin\SettingsPage;
use TryOnMe\Api\Client;
use TryOnMe\Frontend\Button;
use TryOnMe\Rest\VerifyController;
use TryOnMe\Sync\OrderAttribution;
use TryOnMe\Sync\ProductSync;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** @var Plugin|null */
	private static $instance;

	/** @var bool */
	private $booted = false;

	/** @return Plugin */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;
		$api          = new Client();

		( new Button() )->register();
		( new ProductSync( $api ) )->register();
		( new OrderAttribution( $api ) )->register();
		( new VerifyController() )->register();
		if ( is_admin() ) {
			( new SettingsPage( $api ) )->register();
			( new ProductFields() )->register();
			( new ProductList() )->register();
		}

		add_action(
			'tryonme_heartbeat',
			static function () use ( $api ) {
				if ( Settings::is_connected() ) {
					global $wp_version;
					$api->heartbeat(
						array(
							'plugin_version'   => TRYONME_VERSION,
							'platform_version' => 'WP ' . $wp_version . ' / WC ' . WC()->version . ' / PHP ' . PHP_VERSION,
						)
					);
				}
			}
		);
	}

	public static function activate() {
		if ( ! wp_next_scheduled( 'tryonme_heartbeat' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'tryonme_heartbeat' );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'tryonme_heartbeat' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), ProductSync::GROUP );
		}
	}
}
