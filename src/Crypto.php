<?php
/**
 * Encryption for the stored secret key.
 *
 * @package TryOnMe
 */

namespace TryOnMe;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts with a key derived from this site's WordPress salts, so a database dump
 * alone doesn't reveal the secret key. Uses libsodium (bundled with PHP 7.2+), with
 * OpenSSL AES-256-GCM as a fallback.
 */
final class Crypto {

	/** @return string 32-byte key */
	private static function key() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|tryonme|' . wp_salt( 'secure_auth' ), true );
	}

	/**
	 * Encrypt a string.
	 *
	 * @param string $plain Plain text.
	 * @return string
	 */
	public static function encrypt( $plain ) {
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return 's1:' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		$iv     = random_bytes( 12 );
		$tag    = '';
		$cipher = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		return 'o1:' . base64_encode( $iv . $tag . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt a string from encrypt(). Returns '' if it can't be decrypted
	 * (e.g. the site's salts changed — the merchant then reconnects).
	 *
	 * @param string $value Encrypted value.
	 * @return string
	 */
	public static function decrypt( $value ) {
		$raw = base64_decode( substr( $value, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw ) {
			return '';
		}
		if ( 0 === strpos( $value, 's1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, self::key() );
			return false === $plain ? '' : $plain;
		}
		if ( 0 === strpos( $value, 'o1:' ) ) {
			$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
			return false === $plain ? '' : $plain;
		}
		return '';
	}
}
