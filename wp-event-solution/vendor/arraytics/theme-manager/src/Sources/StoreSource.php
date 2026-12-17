<?php
/**
 * The paid source: files attached to a Pro product in an EDD store.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager\Sources;

use Eventin\Vendor\Arraytics\ThemeManager\Config;
use WP_Error;

/**
 * Fetches `licensed` items with the license a Pro plugin hands over through
 * `{product}_tm_store`. A catalog url on the store's host names a file attached
 * to the Pro product (https://store.example.com/<EDD file name>); the store's
 * `get_version` answer lists those files with signed links in `extra_files`
 * for a valid license. Any other url is a plain public download without the key.
 */
final class StoreSource {

	/**
	 * Store address with a trailing slash.
	 *
	 * @var string
	 */
	private $store;

	/**
	 * EDD item ID of the Pro product.
	 *
	 * @var int
	 */
	private $item_id;

	/**
	 * The site's license key, possibly empty.
	 *
	 * @var string
	 */
	private $license;

	/**
	 * Use from_filter().
	 *
	 * @param string $store   Store address.
	 * @param int    $item_id EDD item ID.
	 * @param string $license License key.
	 */
	private function __construct( $store, $item_id, $license ) {
		$this->store   = $store;
		$this->item_id = $item_id;
		$this->license = $license;
	}

	/**
	 * The source a Pro plugin describes, or null when no Pro plugin gave usable settings.
	 *
	 * @param Config $config Host settings.
	 * @return self|null
	 */
	public static function from_filter( Config $config ) {
		/**
		 * Store settings of the product's Pro plugin.
		 *
		 * @param array|null $store url (https), item_id, license.
		 */
		$store = apply_filters( $config->product() . '_tm_store', null );
		if ( ! is_array( $store ) || ! isset( $store['url'], $store['item_id'] ) ) {
			return null;
		}
		$url     = (string) $store['url'];
		$item_id = absint( $store['item_id'] );
		// The license key goes to this address, so it must be a real https host.
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! wp_parse_url( $url, PHP_URL_HOST ) || ! $item_id ) {
			return null;
		}
		return new self( trailingslashit( $url ), $item_id, isset( $store['license'] ) ? (string) $store['license'] : '' );
	}

	/**
	 * Download a paid file: ask the store for its signed link, then download it.
	 *
	 * @param array    $item     Catalog theme or plugin with its `url`.
	 * @param callable $download Installer::download(), saves into the run folder.
	 * @return string|WP_Error Local path or an error from the store or download.
	 */
	public function fetch( array $item, $download ) {
		$url = isset( $item['url'] ) ? (string) $item['url'] : '';
		if ( wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( $this->store, PHP_URL_HOST ) ) {
			return call_user_func( $download, $url );
		}
		if ( '' === $this->license ) {
			return new WP_Error( 'license_invalid', 'No Pro license is configured.', array( 'status' => 403 ) );
		}

		// POST, like the Pro updaters, keeps the key out of the store's access logs.
		$response = wp_remote_post(
			$this->store,
			array(
				'timeout' => 15,
				'body'    => array(
					'edd_action' => 'get_version',
					'item_id'    => $this->item_id,
					'license'    => $this->license,
					'url'        => home_url(),
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'tm_download_failed', 'The store did not answer.', array( 'status' => 0 ) );
		}

		$body  = json_decode( wp_remote_retrieve_body( $response ), true );
		$files = is_array( $body ) && ! empty( $body['extra_files'] ) && is_array( $body['extra_files'] ) ? $body['extra_files'] : array();
		if ( ! $files ) {
			/*
			 * A store without the extra_files code omits the list even for a valid
			 * license. EDD puts a refused key's reason in `msg` ("License key is not
			 * valid for ...") and leaves it empty for a valid one.
			 */
			$msg      = is_array( $body ) && isset( $body['msg'] ) && is_string( $body['msg'] ) ? trim( wp_strip_all_tags( $body['msg'] ) ) : '';
			$refusals = array( 'invalid', 'expired', 'disabled', 'revoked', 'key_mismatch', 'site_inactive', 'item_name_mismatch', 'license_invalid', 'license_expired', 'invalid_item_id' );
			$refused  = '' !== $msg;
			foreach ( array( 'license_check', 'license', 'error' ) as $field ) {
				$refused = $refused || in_array( $body[ $field ] ?? null, $refusals, true );
			}
			if ( $refused ) {
				$reason = '' !== $msg ? ' ' . substr( $msg, 0, 200 ) : '';
				return new WP_Error( 'license_invalid', 'The license was refused.' . $reason, array( 'status' => 403 ) );
			}
			return new WP_Error( 'tm_store_file_unavailable', 'The store did not provide any Site Templates download links for this product.', array( 'status' => 404 ) );
		}

		$name = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		foreach ( $files as $file ) {
			if ( is_array( $file ) && isset( $file['name'], $file['url'] ) && $name === $file['name'] && is_string( $file['url'] ) ) {
				return call_user_func( $download, $file['url'] );
			}
		}
		return new WP_Error( 'tm_store_file_unavailable', "The store has no file named {$name}.", array( 'status' => 404 ) );
	}
}
