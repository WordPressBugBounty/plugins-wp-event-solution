<?php
/**
 * Proof that the catalog and the files it lists are the ones we published.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

/**
 * The catalog is signed with a private key that never leaves the publisher;
 * the plugin holds the public key. The signed catalog carries a sha256 for
 * every file, so a changed file on the demo server is refused too.
 */
final class Integrity {

	/**
	 * Whether a value looks like a sha256 in hex.
	 *
	 * @param mixed $value Value from the catalog.
	 * @return bool
	 */
	public static function is_hash( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/', $value );
	}

	/**
	 * Whether the signature fits the exact bytes of the catalog.
	 *
	 * @param string $body      Catalog file as downloaded.
	 * @param string $signature Base64 Ed25519 signature (the .sig file).
	 * @param string $key       Public key, 32 raw bytes.
	 * @return bool
	 */
	public static function signed( $body, $signature, $key ) {
		$raw = base64_decode( trim( (string) $signature ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The .sig file is base64.
		if ( false === $raw || 64 !== strlen( $raw ) || 32 !== strlen( $key ) ) {
			return false;
		}
		try {
			// WordPress loads sodium_compat when PHP has no sodium (compat.php).
			return sodium_crypto_sign_verify_detached( $raw, (string) $body, $key );
		} catch ( \Exception $e ) {
			return false;
		}
	}

	/**
	 * Whether a downloaded file is the one the catalog names.
	 *
	 * @param string $path   Local file.
	 * @param string $sha256 Expected hash from the catalog.
	 * @return bool
	 */
	public static function matches( $path, $sha256 ) {
		$actual = is_file( $path ) ? hash_file( 'sha256', $path ) : false;
		return is_string( $actual ) && hash_equals( strtolower( $sha256 ), $actual );
	}
}
