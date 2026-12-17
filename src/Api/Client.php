<?php
/**
 * MaisonTry platform API client.
 *
 * @package TryOnMe
 */

namespace TryOnMe\Api;

use TryOnMe\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper over wp_remote_request() for the platform API (docs/api.md §3).
 * Every call returns array{ok:bool, status:int, data:mixed, error:?string}.
 */
final class Client {

	/**
	 * Send a request.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path under the API base, e.g. /v1/platform/status.
	 * @param array|null $body   JSON body.
	 * @param bool       $auth   Send the secret key.
	 * @return array
	 */
	public function request( $method, $path, $body = null, $auth = true ) {
		$headers = array(
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
			'User-Agent'   => 'TryOnMe-WooCommerce/' . TRYONME_VERSION . '; ' . home_url(),
		);
		if ( $auth ) {
			$secret = Settings::secret_key();
			if ( '' === $secret ) {
				return array(
					'ok'     => false,
					'status' => 0,
					'data'   => null,
					'error'  => __( 'Not connected to MaisonTry.', 'maisontry' ),
				);
			}
			$headers['Authorization'] = 'Bearer ' . $secret;
		}

		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => $headers,
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$res = wp_remote_request( Settings::api_base() . $path, $args );
		if ( is_wp_error( $res ) ) {
			return array(
				'ok'     => false,
				'status' => 0,
				'data'   => null,
				'error'  => $res->get_error_message(),
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$data   = json_decode( wp_remote_retrieve_body( $res ), true );
		return array(
			'ok'     => $status >= 200 && $status < 300,
			'status' => $status,
			'data'   => $data,
			'error'  => isset( $data['error']['message'] ) ? (string) $data['error']['message'] : ( $status >= 400 ? 'HTTP ' . $status : null ),
		);
	}

	/**
	 * Swap a one-time connect code for keys.
	 *
	 * @param string $code Connect code.
	 * @return array
	 */
	public function connect( $code ) {
		return $this->request( 'POST', '/v1/platform/connect', array( 'code' => $code ), false );
	}

	/**
	 * Ask the API to confirm this site really runs the plugin with our key.
	 *
	 * @return array
	 */
	public function verify() {
		return $this->request( 'POST', '/v1/platform/verify', array( 'site_url' => home_url() ) );
	}

	/** @return array */
	public function status() {
		return $this->request( 'GET', '/v1/platform/status' );
	}

	/**
	 * Create or update up to 100 products.
	 *
	 * @param array $products Product payloads.
	 * @return array
	 */
	public function upsert_products( array $products ) {
		return $this->request( 'PUT', '/v1/platform/products', array( 'products' => $products ) );
	}

	/**
	 * Remove a product.
	 *
	 * @param string $external_id WooCommerce product ID.
	 * @return array
	 */
	public function delete_product( $external_id ) {
		return $this->request( 'DELETE', '/v1/platform/products/' . rawurlencode( $external_id ) );
	}

	/**
	 * Report an order for try-on attribution.
	 *
	 * @param array $order Order payload.
	 * @return array
	 */
	public function report_order( array $order ) {
		return $this->request( 'POST', '/v1/platform/orders', $order );
	}

	/**
	 * Versions, for support and update notices.
	 *
	 * @param array $info Version info.
	 * @return array
	 */
	public function heartbeat( array $info ) {
		return $this->request( 'POST', '/v1/platform/heartbeat', $info );
	}
}
