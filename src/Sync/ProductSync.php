<?php
/**
 * Keeps the MaisonTry product catalogue in step with WooCommerce.
 *
 * @package TryOnMe
 */

namespace TryOnMe\Sync;

use TryOnMe\Api\Client;
use TryOnMe\Catalog;
use TryOnMe\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Product changes are queued with Action Scheduler (bundled with WooCommerce), so
 * saving a product never waits on our API, and failed calls are retried.
 */
final class ProductSync {

	const GROUP      = 'tryonme';
	const BATCH_SIZE = 50;

	/** @var Client */
	private $api;

	public function __construct( Client $api ) {
		$this->api = $api;
	}

	public function register() {
		add_action( 'woocommerce_new_product', array( $this, 'queue' ) );
		add_action( 'woocommerce_update_product', array( $this, 'queue' ) );
		add_action( 'woocommerce_update_product_variation', array( $this, 'queue_parent' ) );
		add_action( 'wp_trash_post', array( $this, 'queue_delete' ) );
		add_action( 'before_delete_post', array( $this, 'queue_delete' ) );
		add_action( 'tryonme_sync_product', array( $this, 'sync_product' ), 10, 2 );
		add_action( 'tryonme_delete_product', array( $this, 'delete_product' ) );
		add_action( 'tryonme_sync_all', array( $this, 'sync_page' ), 10, 2 );
	}

	const MAX_ATTEMPTS = 5;

	/**
	 * Action Scheduler doesn't retry failed actions, so we reschedule with backoff
	 * (5, 10, 15, 20 minutes) and log to WooCommerce → Status → Logs (source "maisontry").
	 *
	 * @param string $hook    Action hook.
	 * @param int    $id      Product/order ID or page.
	 * @param int    $attempt Attempt that just failed.
	 * @param string $error   Error message.
	 */
	public static function retry_later( $hook, $id, $attempt, $error ) {
		wc_get_logger()->warning( sprintf( '%s(%d) attempt %d failed: %s', $hook, $id, $attempt, $error ), array( 'source' => 'maisontry' ) );
		if ( $attempt < self::MAX_ATTEMPTS && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 300 * $attempt, $hook, array( (int) $id, $attempt + 1 ), self::GROUP );
		}
	}

	/**
	 * @param int $product_id Product ID.
	 */
	public function queue( $product_id ) {
		if ( ! Settings::is_connected() || ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		$args = array( (int) $product_id );
		if ( ! as_has_scheduled_action( 'tryonme_sync_product', $args, self::GROUP ) ) {
			as_enqueue_async_action( 'tryonme_sync_product', $args, self::GROUP );
		}
	}

	/**
	 * @param int $variation_id Variation ID.
	 */
	public function queue_parent( $variation_id ) {
		$parent = wp_get_post_parent_id( $variation_id );
		if ( $parent ) {
			$this->queue( $parent );
		}
	}

	/**
	 * @param int $post_id Post being trashed or deleted.
	 */
	public function queue_delete( $post_id ) {
		if ( 'product' !== get_post_type( $post_id ) || ! Settings::is_connected() || ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		as_enqueue_async_action( 'tryonme_delete_product', array( (int) $post_id ), self::GROUP );
	}

	/** Queue a full catalogue sync (after connecting or changing category mapping). */
	public static function schedule_all() {
		if ( ! Settings::is_connected() || ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		as_unschedule_all_actions( 'tryonme_sync_all', null, self::GROUP );
		as_enqueue_async_action( 'tryonme_sync_all', array( 1 ), self::GROUP );
	}

	/**
	 * Action: sync one product.
	 *
	 * @param int $product_id Product ID.
	 * @param int $attempt    Attempt number.
	 */
	public function sync_product( $product_id, $attempt = 1 ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== $product->get_status() || ! $product->is_type( array( 'simple', 'variable' ) ) ) {
			return;
		}
		$res = $this->api->upsert_products( array( Catalog::api_product( $product ) ) );
		if ( ! $res['ok'] ) {
			self::retry_later( 'tryonme_sync_product', (int) $product_id, (int) $attempt, (string) $res['error'] );
		}
	}

	/**
	 * Action: remove a product.
	 *
	 * @param int $product_id Product ID.
	 */
	public function delete_product( $product_id ) {
		$this->api->delete_product( (string) $product_id );
	}

	/**
	 * Action: sync one page of published products, then queue the next page.
	 *
	 * @param int $page    Page number (1-based).
	 * @param int $attempt Attempt number.
	 */
	public function sync_page( $page, $attempt = 1 ) {
		$products = wc_get_products(
			array(
				'status'  => 'publish',
				'type'    => array( 'simple', 'variable' ),
				'limit'   => self::BATCH_SIZE,
				'page'    => max( 1, (int) $page ),
				'orderby' => 'ID',
				'order'   => 'ASC',
			)
		);
		if ( empty( $products ) ) {
			return;
		}
		$res = $this->api->upsert_products( array_map( array( Catalog::class, 'api_product' ), $products ) );
		if ( ! $res['ok'] ) {
			self::retry_later( 'tryonme_sync_all', (int) $page, (int) $attempt, (string) $res['error'] );
			return;
		}
		if ( count( $products ) === self::BATCH_SIZE ) {
			as_enqueue_async_action( 'tryonme_sync_all', array( (int) $page + 1 ), self::GROUP );
		}
	}
}
