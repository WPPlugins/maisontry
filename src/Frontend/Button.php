<?php
/**
 * The "Try it on" button on product pages.
 *
 * @package TryOnMe
 */

namespace TryOnMe\Frontend;

use TryOnMe\Catalog;
use TryOnMe\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Prints a placeholder where the button belongs and the product data the widget needs.
 * The widget itself (loader.js, ~4 KB) comes from the MaisonTry CDN and renders the button
 * in a Shadow DOM, copying the theme's Add to cart button style.
 */
final class Button {

	/** @var bool */
	private $assets_added = false;

	public function register() {
		add_shortcode( 'tryonme_button', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'wp', array( $this, 'hook_placement' ) );
	}

	public function register_block() {
		$block = register_block_type(
			TRYONME_DIR . 'blocks/try-on-button',
			array( 'render_callback' => array( $this, 'render_block' ) )
		);
		// The editor preview's strings (translations come from translate.wordpress.org).
		if ( $block && ! empty( $block->editor_script_handles ) ) {
			foreach ( $block->editor_script_handles as $handle ) {
				wp_set_script_translations( $handle, 'maisontry' );
			}
		}
	}

	/** Auto-placement on single product pages, according to the settings. */
	public function hook_placement() {
		if ( ! is_product() || ! Settings::is_connected() ) {
			return;
		}
		$placement = Settings::get( 'placement' );
		switch ( $placement ) {
			case 'before_add_to_cart':
				add_action( 'woocommerce_before_add_to_cart_form', array( $this, 'echo_button' ) );
				break;
			case 'after_summary':
				add_action( 'woocommerce_single_product_summary', array( $this, 'echo_button' ), 45 );
				break;
			case 'manual':
				return;
			default:
				add_action( 'woocommerce_after_add_to_cart_form', array( $this, 'echo_button' ) );
		}
		// Block themes: the Add to cart blocks may not fire the classic hooks.
		// render() only outputs once per page, so this never duplicates the button.
		foreach ( array( 'woocommerce/add-to-cart-form', 'woocommerce/add-to-cart-with-options' ) as $block ) {
			add_filter(
				'render_block_' . $block,
				function ( $html ) use ( $placement ) {
					$button = $this->render();
					return 'before_add_to_cart' === $placement ? $button . $html : $html . $button;
				}
			);
		}
	}

	public function echo_button() {
		echo $this->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
	}

	/**
	 * [tryonme_button] — optional `id` attribute for use outside product pages.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'tryonme_button' );
		return $this->render( (int) $atts['id'] );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_block( $attributes ) {
		return $this->render( isset( $attributes['productId'] ) ? (int) $attributes['productId'] : 0 );
	}

	/**
	 * Placeholder + assets for one product.
	 *
	 * @param int $product_id Product ID, or 0 for the current product.
	 * @return string
	 */
	public function render( $product_id = 0 ) {
		if ( ! Settings::is_connected() || $this->assets_added ) {
			return '';
		}
		$product = $product_id ? wc_get_product( $product_id ) : $this->current_product();
		if ( ! $product || ! Catalog::enabled( $product ) ) {
			return '';
		}
		$this->enqueue( $product );
		return '<div class="tryonme-button" data-tryonme-button></div>';
	}

	/** @return \WC_Product|null */
	private function current_product() {
		global $product;
		if ( $product instanceof \WC_Product ) {
			return $product;
		}
		$id = get_queried_object_id();
		$p  = $id ? wc_get_product( $id ) : null;
		return $p ? $p : null;
	}

	/**
	 * Load the bridge script with this product's data. One product per page.
	 *
	 * @param \WC_Product $product Product.
	 */
	private function enqueue( $product ) {
		$this->assets_added = true;
		wp_enqueue_script(
			'tryonme-storefront',
			TRYONME_URL . 'assets/storefront.js',
			array(),
			TRYONME_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		$config = array(
			'key'                 => (string) Settings::get( 'publishable_key' ),
			'apiBase'             => Settings::api_base(),
			'loaderUrl'           => Settings::loader_url(),
			'locale'              => substr( determine_locale(), 0, 2 ),
			'product'             => Catalog::widget_product( $product ),
			'variationAttributes' => Catalog::store_api_attributes( $product ),
			'storeApi'            => array(
				'url'   => esc_url_raw( rest_url( 'wc/store/v1/' ) ),
				'nonce' => wp_create_nonce( 'wc_store_api' ),
			),
			'cartUrl'             => wc_get_cart_url(),
		);
		wp_add_inline_script(
			'tryonme-storefront',
			'window.tryonmeWoo = ' . wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}
}
