<?php
/**
 * Entry point a host plugin calls.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

use WP_Error;

/**
 * One registered host plugin.
 */
final class Manager {

	/**
	 * Registered products in this request, keyed by product name.
	 *
	 * @var Manager[]
	 */
	private static $registered = array();

	/**
	 * Checked settings.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Use register().
	 *
	 * @param Config $config Checked settings.
	 */
	private function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Register a host plugin and its REST routes. Touches neither the database
	 * nor the network, apart from one transient read in the SDK's own site check.
	 *
	 * @param array $config Keys: product, catalog_url, host_version.
	 * @return Manager|WP_Error tm_bad_config, or tm_already_registered when
	 *                          the same product registers twice.
	 */
	public static function register( array $config ) {
		$checked = Config::from_array( $config );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}

		// Two registrations would add the same routes and hooks twice.
		$product = $checked->product();
		if ( isset( self::$registered[ $product ] ) ) {
			return new WP_Error( 'tm_already_registered', "Theme Manager: product \"$product\" is already registered." );
		}

		// The list is fetched only when its route is called.
		add_action( 'rest_api_init', array( new RestController( $checked ), 'register_routes' ) );
		SiteHealth::listen( $product );
		self::$registered[ $product ] = new self( $checked );
		return self::$registered[ $product ];
	}

	/**
	 * Checked settings of this host plugin.
	 *
	 * @return Config
	 */
	public function config() {
		return $this->config;
	}

	/**
	 * Whether the browser asked for this page without its cache (Ctrl+Shift+R,
	 * "Empty cache and hard reload"). A normal reload sends max-age=0 instead.
	 * Hosts pass this to the page, which then calls POST /refresh for a fresh list.
	 *
	 * @return bool
	 */
	public static function hard_reload() {
		$headers = '';
		foreach ( array( 'HTTP_CACHE_CONTROL', 'HTTP_PRAGMA' ) as $key ) {
			$headers .= isset( $_SERVER[ $key ] ) ? ' ' . sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) : '';
		}
		return false !== stripos( $headers, 'no-cache' );
	}
}
