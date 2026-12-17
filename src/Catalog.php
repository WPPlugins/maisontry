<?php
/**
 * Maps WooCommerce products to what the widget and API need.
 *
 * @package TryOnMe
 */

namespace TryOnMe;

defined( 'ABSPATH' ) || exit;

/**
 * Product meta (all optional):
 *  _tryonme_enabled   ''|'yes'|'no'   '' = follow the category mapping
 *  _tryonme_category  garment category override
 *  _tryonme_image_id  attachment ID of the image to try on (product or variation)
 */
final class Catalog {

	const META_ENABLED  = '_tryonme_enabled';
	const META_CATEGORY = '_tryonme_category';
	const META_IMAGE    = '_tryonme_image_id';

	/**
	 * Garment category from the product override, else from its WooCommerce categories
	 * (including parent categories) via the mapping on the settings page.
	 *
	 * @param \WC_Product $product Product.
	 * @return string|null
	 */
	public static function category( $product ) {
		$override = (string) $product->get_meta( self::META_CATEGORY );
		if ( in_array( $override, Settings::CATEGORIES, true ) ) {
			return $override;
		}
		$map = (array) Settings::get( 'category_map' );
		if ( empty( $map ) ) {
			return null;
		}
		foreach ( $product->get_category_ids() as $term_id ) {
			$chain = array_merge( array( (int) $term_id ), get_ancestors( (int) $term_id, 'product_cat', 'taxonomy' ) );
			foreach ( $chain as $id ) {
				if ( ! empty( $map[ $id ] ) && in_array( $map[ $id ], Settings::CATEGORIES, true ) ) {
					return $map[ $id ];
				}
			}
		}
		return null;
	}

	/**
	 * Whether the "Try it on" button shows for this product.
	 *
	 * @param \WC_Product $product Product.
	 * @return bool
	 */
	public static function enabled( $product ) {
		if ( ! Settings::get( 'enabled' ) || 'no' === $product->get_meta( self::META_ENABLED ) ) {
			return false;
		}
		if ( ! $product->is_type( array( 'simple', 'variable' ) ) ) {
			return false;
		}
		return null !== self::category( $product ) && '' !== self::tryon_image( $product );
	}

	/**
	 * Full-size URL of an attachment, or ''.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	private static function image_url( $attachment_id ) {
		$url = $attachment_id ? wp_get_attachment_image_url( (int) $attachment_id, 'full' ) : false;
		return $url ? (string) $url : '';
	}

	/**
	 * Image to try on: the chosen try-on image, else the main product (or variation) image.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return string
	 */
	public static function tryon_image( $product ) {
		$url = self::image_url( (int) $product->get_meta( self::META_IMAGE ) );
		if ( '' === $url ) {
			$url = self::image_url( (int) $product->get_image_id() );
		}
		if ( '' === $url && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
			$url    = $parent ? self::tryon_image( $parent ) : '';
		}
		return $url;
	}

	/**
	 * Plain text for the widget and API. WordPress stores titles HTML-encoded ("&amp;").
	 *
	 * @param string $html Title or label.
	 * @return string
	 */
	private static function plain( $html ) {
		return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Price as the store shows it, plus minor units.
	 *
	 * @param \WC_Product $product Product.
	 * @return array{amount:int, currency:string, formatted:string}|null
	 */
	private static function price( $product ) {
		$price = wc_get_price_to_display( $product );
		if ( '' === $price || null === $price ) {
			return null;
		}
		return array(
			'amount'    => (int) round( (float) $price * 100 ),
			'currency'  => get_woocommerce_currency(),
			'formatted' => html_entity_decode( wp_strip_all_tags( wc_price( $price ) ), ENT_QUOTES, 'UTF-8' ),
		);
	}

	/**
	 * Variation attributes as label => value, e.g. ['Size' => 'M', 'Colour' => 'Brown'].
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @return array<string,string>
	 */
	private static function variation_options( $variation ) {
		$options = array();
		foreach ( $variation->get_variation_attributes( false ) as $taxonomy => $value ) {
			$label                           = wc_attribute_label( $taxonomy, $variation );
			$term                            = taxonomy_exists( $taxonomy ) ? get_term_by( 'slug', $value, $taxonomy ) : false;
			$options[ strtolower( $label ) ] = $term ? $term->name : (string) $value;
		}
		return $options;
	}

	/**
	 * Purchasable variations of a variable product.
	 *
	 * @param \WC_Product $product Product.
	 * @return \WC_Product_Variation[]
	 */
	private static function variations( $product ) {
		if ( ! $product->is_type( 'variable' ) ) {
			return array();
		}
		$out = array();
		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( $variation && $variation->exists() && 'publish' === $variation->get_status() ) {
				$out[] = $variation;
			}
		}
		return $out;
	}

	/**
	 * Product in the widget's data contract (docs/widget-ux.md §4).
	 *
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	public static function widget_product( $product ) {
		$images = array();
		foreach ( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) as $id ) {
			$url = self::image_url( (int) $id );
			if ( '' !== $url ) {
				$images[] = $url;
			}
		}
		$data  = array(
			'ref'        => (string) $product->get_id(),
			'title'      => self::plain( $product->get_name() ),
			'url'        => get_permalink( $product->get_id() ),
			'category'   => self::category( $product ),
			'images'     => $images,
			'tryonImage' => self::tryon_image( $product ),
		);
		$price = self::price( $product );
		if ( $price ) {
			$data['price'] = $price;
		}
		$variants = array();
		foreach ( self::variations( $product ) as $variation ) {
			$variant = array(
				'ref'       => (string) $variation->get_id(),
				'title'     => self::plain( wc_get_formatted_variation( $variation, true, false ) ),
				'options'   => self::variation_options( $variation ),
				'available' => $variation->is_in_stock() && $variation->is_purchasable(),
				'image'     => self::tryon_image( $variation ),
			);
			$vprice  = self::price( $variation );
			if ( $vprice ) {
				$variant['price'] = $vprice;
			}
			$variants[] = $variant;
		}
		if ( $variants ) {
			$data['variants'] = $variants;
		}
		return $data;
	}

	/**
	 * Product in the platform API's sync format (PUT /v1/platform/products).
	 *
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	public static function api_product( $product ) {
		$widget   = self::widget_product( $product );
		$variants = array();
		foreach ( self::variations( $product ) as $variation ) {
			$own        = self::image_url( (int) $variation->get_meta( self::META_IMAGE ) );
			$variants[] = array(
				'external_id'     => (string) $variation->get_id(),
				'title'           => self::plain( wc_get_formatted_variation( $variation, true, false ) ),
				'options'         => (object) self::variation_options( $variation ),
				'tryon_image_url' => '' !== $own ? $own : self::image_url( (int) $variation->get_image_id() ),
				'available'       => $variation->is_in_stock() && $variation->is_purchasable(),
			);
		}
		$price = self::price( $product );
		return array(
			'external_id'     => (string) $product->get_id(),
			'title'           => $widget['title'],
			'url'             => $widget['url'],
			'category'        => $widget['category'],
			'tryon_enabled'   => self::enabled( $product ),
			'price_minor'     => $price ? $price['amount'] : null,
			'currency'        => get_woocommerce_currency(),
			'image_urls'      => array_slice( $widget['images'], 0, 30 ),
			'tryon_image_url' => '' !== $widget['tryonImage'] ? $widget['tryonImage'] : null,
			'variants'        => array_slice( $variants, 0, 300 ),
		);
	}

	/**
	 * Store API attribute list for adding a variation to the cart.
	 *
	 * @param \WC_Product $product Variable product.
	 * @return array<string, array<int, array{attribute:string, value:string}>>
	 */
	public static function store_api_attributes( $product ) {
		$out = array();
		foreach ( self::variations( $product ) as $variation ) {
			$attrs = array();
			foreach ( $variation->get_variation_attributes( false ) as $taxonomy => $value ) {
				$attrs[] = array(
					'attribute' => wc_attribute_label( $taxonomy, $variation ),
					'value'     => (string) $value,
				);
			}
			$out[ (string) $variation->get_id() ] = $attrs;
		}
		return $out;
	}
}
