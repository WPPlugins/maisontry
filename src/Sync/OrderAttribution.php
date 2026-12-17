<?php
/**
 * Reports paid orders so merchants see revenue from shoppers who tried products on.
 *
 * @package TryOnMe
 */

namespace TryOnMe\Sync;

use TryOnMe\Api\Client;
use TryOnMe\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * At checkout we read the anonymous device ID the widget stores in the `tom_did`
 * first-party cookie and keep it on the order. When the order is paid, the order lines
 * are sent to the API, which matches them to that device's try-ons (7-day window).
 * Orders from shoppers who never used the fitting room are not sent.
 */
final class OrderAttribution {

	const META_DEVICE   = '_tryonme_device';
	const META_REPORTED = '_tryonme_reported';

	/** @var Client */
	private $api;

	public function __construct( Client $api ) {
		$this->api = $api;
	}

	public function register() {
		// Classic checkout and the Checkout block.
		add_action( 'woocommerce_checkout_create_order', array( $this, 'capture_device' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( $this, 'capture_device' ) );
		add_action( 'woocommerce_payment_complete', array( $this, 'queue' ) );
		add_action( 'woocommerce_order_status_processing', array( $this, 'queue' ) );
		add_action( 'woocommerce_order_status_completed', array( $this, 'queue' ) );
		add_action( 'tryonme_report_order', array( $this, 'report' ), 10, 2 );
	}

	/**
	 * @param \WC_Order $order Order being created.
	 */
	public function capture_device( $order ) {
		if ( empty( $_COOKIE['tom_did'] ) ) {
			return;
		}
		$device = sanitize_text_field( wp_unslash( $_COOKIE['tom_did'] ) );
		if ( preg_match( '/^[A-Za-z0-9-]{8,100}$/', $device ) ) {
			$order->update_meta_data( self::META_DEVICE, $device );
		}
	}

	/**
	 * @param int $order_id Order ID.
	 */
	public function queue( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! Settings::is_connected() || ! $order->get_meta( self::META_DEVICE ) || $order->get_meta( self::META_REPORTED ) ) {
			return;
		}
		$args = array( (int) $order_id );
		if ( function_exists( 'as_enqueue_async_action' ) && ! as_has_scheduled_action( 'tryonme_report_order', $args, ProductSync::GROUP ) ) {
			as_enqueue_async_action( 'tryonme_report_order', $args, ProductSync::GROUP );
		}
	}

	/**
	 * Action: send the order.
	 *
	 * @param int $order_id Order ID.
	 * @param int $attempt  Attempt number.
	 */
	public function report( $order_id, $attempt = 1 ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( self::META_REPORTED ) ) {
			return;
		}
		$lines = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$qty     = max( 1, (int) $item->get_quantity() );
			$lines[] = array(
				'product_ref' => (string) $item->get_product_id(),
				'variant_ref' => $item->get_variation_id() ? (string) $item->get_variation_id() : null,
				'quantity'    => $qty,
				'price_minor' => (int) round( (float) $item->get_total() / $qty * 100 ),
			);
		}
		$payload = array(
			'external_order_id' => (string) $order->get_id(),
			'device_id'         => (string) $order->get_meta( self::META_DEVICE ),
			'currency'          => $order->get_currency(),
			'total_minor'       => (int) round( (float) $order->get_total() * 100 ),
			'line_items'        => array_values(
				array_map(
					static function ( $line ) {
						return array_filter(
							$line,
							static function ( $v ) {
								return null !== $v;
							}
						);
					},
					$lines
				)
			),
		);
		$res     = $this->api->report_order( $payload );
		if ( ! $res['ok'] ) {
			ProductSync::retry_later( 'tryonme_report_order', (int) $order_id, (int) $attempt, (string) $res['error'] );
			return;
		}
		$order->update_meta_data( self::META_REPORTED, gmdate( 'c' ) );
		$order->save_meta_data();
	}
}
