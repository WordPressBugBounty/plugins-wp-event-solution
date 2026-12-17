<?php
/**
 * A host plugin's settings for the SDK.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

use WP_Error;

/**
 * Checked, read-only settings of one host plugin.
 */
final class Config {

	const KEYS = array( 'product', 'catalog_url', 'host_version' );

	/**
	 * Settings a host may leave out. catalog_key: base64 Ed25519 public key; the
	 * catalog must be signed with its private key and every downloaded file must
	 * match its sha256. Left out, Themewinter's key applies; '' turns the check off (tests).
	 */
	const OPTIONAL_KEYS = array( 'catalog_key' );

	/**
	 * Themewinter's public key, shared by every product that uses this package.
	 * Its private key signs the catalogs (docs/update-the-catalog.md).
	 */
	const THEMEWINTER_KEY = 'fPhb3jbcL2P8KgbUbFMis6rTFHUC4q3OxR84y77XI5s=';

	const VERSION_PATTERN = '/^\d+(\.\d+){0,3}(-[0-9A-Za-z.]+)?$/';

	/**
	 * Settings, keyed by KEYS.
	 *
	 * @var array
	 */
	private $values;

	/**
	 * Use from_array(), which checks the values first.
	 *
	 * @param array $values Checked settings.
	 */
	private function __construct( array $values ) {
		$this->values = $values;
	}

	/**
	 * Check a host plugin's settings. Touches neither the database nor the network.
	 *
	 * `{PRODUCT}_TM_CATALOG_URL` (e.g. WPCAFE_TM_CATALOG_URL) replaces the
	 * catalog URL on development sites and may be plain http.
	 *
	 * @param array $config Keys: product, catalog_url, host_version; optional catalog_key.
	 * @return Config|WP_Error WP_Error code tm_bad_config when a value is wrong.
	 */
	public static function from_array( array $config ) {
		$unknown = array_diff( array_keys( $config ), self::KEYS, self::OPTIONAL_KEYS );
		if ( $unknown ) {
			return self::refuse( 'unknown setting: ' . implode( ', ', $unknown ) );
		}
		foreach ( self::KEYS as $key ) {
			if ( ! isset( $config[ $key ] ) || ! is_string( $config[ $key ] ) ) {
				return self::refuse( "missing setting: $key" );
			}
		}

		// Every option, hook, route and constant name is built from this.
		if ( ! preg_match( '/^[a-z0-9_]{2,20}$/', $config['product'] ) ) {
			return self::refuse( 'product must be 2 to 20 of a-z, 0-9 and _' );
		}

		$override = strtoupper( $config['product'] ) . '_TM_CATALOG_URL';
		if ( defined( $override ) ) {
			$config['catalog_url'] = (string) constant( $override );
			$allowed               = array( 'http', 'https' );
		} else {
			$allowed = array( 'https' );
		}
		$scheme = wp_parse_url( $config['catalog_url'], PHP_URL_SCHEME );
		if ( ! filter_var( $config['catalog_url'], FILTER_VALIDATE_URL ) || ! in_array( $scheme, $allowed, true ) ) {
			return self::refuse( 'catalog_url must be an https URL' );
		}

		if ( ! preg_match( self::VERSION_PATTERN, $config['host_version'] ) ) {
			return self::refuse( 'host_version must be a version number' );
		}

		$config['catalog_key'] = array_key_exists( 'catalog_key', $config ) ? $config['catalog_key'] : self::THEMEWINTER_KEY;
		if ( '' !== $config['catalog_key'] ) {
			$key = is_string( $config['catalog_key'] ) ? base64_decode( $config['catalog_key'], true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The public key is stored as base64.
			if ( false === $key || 32 !== strlen( $key ) ) {
				return self::refuse( 'catalog_key must be a base64 Ed25519 public key' );
			}
			$config['catalog_key'] = $key;
		}

		return new self( $config );
	}

	/**
	 * Host plugin's short name.
	 *
	 * @return string Host plugin's short name, e.g. "wpcafe".
	 */
	public function product() {
		return $this->values['product'];
	}

	/**
	 * Where the template list is fetched from.
	 *
	 * @return string URL of the template list.
	 */
	public function catalog_url() {
		return $this->values['catalog_url'];
	}

	/**
	 * Whether `{PRODUCT}_TM_CATALOG_URL` is set, which also allows plain http downloads.
	 *
	 * @return bool True on a development site.
	 */
	public function dev_mode() {
		return defined( strtoupper( $this->product() ) . '_TM_CATALOG_URL' );
	}

	/**
	 * The catalog's public key (32 raw bytes), or '' when the host set none.
	 *
	 * @return string
	 */
	public function catalog_key() {
		return $this->values['catalog_key'];
	}

	/**
	 * Whether the catalog must be signed and every file must match its sha256.
	 * A development catalog ({PRODUCT}_TM_CATALOG_URL) is never signed.
	 *
	 * @return bool
	 */
	public function strict() {
		return '' !== $this->values['catalog_key'] && ! $this->dev_mode();
	}

	/**
	 * Host plugin's version.
	 *
	 * @return string Host plugin's version, compared with a template's requires.host_plugin.
	 */
	public function host_version() {
		return $this->values['host_version'];
	}

	/**
	 * Refusal for a bad setting.
	 *
	 * @param string $why What is wrong, for the developer wiring the SDK in.
	 * @return WP_Error
	 */
	private static function refuse( $why ) {
		return new WP_Error( 'tm_bad_config', 'Theme Manager: ' . $why );
	}
}
