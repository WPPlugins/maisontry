<?php
/**
 * Lets the MaisonTry API confirm that this store runs the plugin with its key.
 *
 * @package TryOnMe
 */

namespace TryOnMe\Rest;

use TryOnMe\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * GET /wp-json/tryonme/v1/verify?challenge=… → { signature }
 *
 * signature = HMAC-SHA256(challenge, key = SHA-256(secret key)). The API stores only
 * SHA-256(secret key), so it can check the answer, while nobody without the secret
 * key can produce it. The secret key itself never leaves this site.
 */
final class VerifyController {

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes() {
		register_rest_route(
			'tryonme/v1',
			'/verify',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'verify' ),
				'permission_callback' => '__return_true', // Public by design: the answer proves key possession, it reveals nothing.
				'args'                => array(
					'challenge' => array(
						'required'          => true,
						'type'              => 'string',
						'validate_callback' => static function ( $value ) {
							return is_string( $value ) && (bool) preg_match( '/^[A-Za-z0-9]{16,128}$/', $value );
						},
					),
				),
			)
		);
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function verify( $request ) {
		$secret = Settings::secret_key();
		if ( '' === $secret ) {
			return new \WP_Error( 'tryonme_not_connected', 'Not connected', array( 'status' => 404 ) );
		}
		$response = new \WP_REST_Response(
			array(
				'signature' => hash_hmac( 'sha256', (string) $request->get_param( 'challenge' ), hash( 'sha256', $secret ) ),
				'plugin'    => TRYONME_VERSION,
			)
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
