<?php
/**
 * Plugin settings and service endpoints.
 *
 * @package TryOnMe
 */

namespace TryOnMe;

defined( 'ABSPATH' ) || exit;

/**
 * Stores everything in one autoloaded option. The secret key is kept encrypted.
 */
final class Settings {

	const OPTION = 'tryonme_settings';

	/** Garment categories the try-on service understands. */
	const CATEGORIES = array( 'top', 'bottom', 'full', 'eastern', 'outerwear', 'footwear', 'accessory' );

	/** Where the button goes on product pages. */
	const PLACEMENTS = array( 'after_add_to_cart', 'before_add_to_cart', 'after_summary', 'manual' );

	/**
	 * All settings with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'enabled'         => true,
				'site_id'         => '',
				'publishable_key' => '',
				'secret_key'      => '', // Encrypted.
				'verified'        => false,
				'placement'       => 'after_add_to_cart',
				'category_map'    => array(), // product_cat term_id => garment category.
			)
		);
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Update several settings at once.
	 *
	 * @param array<string,mixed> $values New values.
	 */
	public static function update( array $values ) {
		update_option( self::OPTION, array_merge( self::all(), $values ), true );
	}

	/**
	 * Save keys returned by the connect flow.
	 *
	 * @param string $site_id         Site ID.
	 * @param string $publishable_key Public key used by the widget.
	 * @param string $secret_key      Secret key for server-to-server calls.
	 */
	public static function save_keys( $site_id, $publishable_key, $secret_key ) {
		self::update(
			array(
				'site_id'         => $site_id,
				'publishable_key' => $publishable_key,
				'secret_key'      => Crypto::encrypt( $secret_key ),
				'verified'        => false,
			)
		);
	}

	/** Forget the connection. */
	public static function disconnect() {
		self::update(
			array(
				'site_id'         => '',
				'publishable_key' => '',
				'secret_key'      => '',
				'verified'        => false,
			)
		);
		delete_transient( 'tryonme_status' );
	}

	/**
	 * Decrypted secret key, or '' if not connected.
	 *
	 * @return string
	 */
	public static function secret_key() {
		$enc = (string) self::get( 'secret_key' );
		return '' === $enc ? '' : Crypto::decrypt( $enc );
	}

	/** @return bool */
	public static function is_connected() {
		return '' !== (string) self::get( 'publishable_key' ) && '' !== self::secret_key();
	}

	/**
	 * Service URLs. Overridable in wp-config.php for staging/dev:
	 * TRYONME_API_BASE, TRYONME_LOADER_URL, TRYONME_PORTAL_URL.
	 *
	 * @return string
	 */
	public static function api_base() {
		return untrailingslashit( defined( 'TRYONME_API_BASE' ) ? TRYONME_API_BASE : 'https://api.maisontry.com' );
	}

	/** @return string */
	public static function loader_url() {
		return defined( 'TRYONME_LOADER_URL' ) ? TRYONME_LOADER_URL : 'https://cdn.maisontry.com/v1/loader.js';
	}

	/** @return string */
	public static function portal_url() {
		return untrailingslashit( defined( 'TRYONME_PORTAL_URL' ) ? TRYONME_PORTAL_URL : 'https://app.maisontry.com' );
	}
}
