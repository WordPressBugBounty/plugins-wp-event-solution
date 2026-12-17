<?php
/**
 * The built-in source for free themes and plugins.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager\Sources;

use WP_Error;

/**
 * Fetches a `wporg` item from wordpress.org and nowhere else.
 */
final class WporgSource {

	/**
	 * Look up the item on wordpress.org and download its zip.
	 *
	 * @param array    $item     Catalog item: slug, type (theme|plugin).
	 * @param callable $download Installer::download(), saves into the run folder.
	 * @return string|WP_Error Local zip path.
	 */
	public static function fetch( array $item, $download ) {
		$args = array(
			'slug'   => $item['slug'],
			'fields' => array( 'sections' => false ),
		);
		if ( 'theme' === $item['type'] ) {
			require_once ABSPATH . 'wp-admin/includes/theme.php';
			$info = themes_api( 'theme_information', $args );
		} else {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
			$info = plugins_api( 'plugin_information', $args );
		}
		if ( is_wp_error( $info ) ) {
			return $info;
		}

		$link = isset( $info->download_link ) ? (string) $info->download_link : '';
		if ( 'https' !== wp_parse_url( $link, PHP_URL_SCHEME ) || 'downloads.wordpress.org' !== wp_parse_url( $link, PHP_URL_HOST ) ) {
			return new WP_Error( 'tm_download_failed', "No wordpress.org download for {$item['slug']}.", array( 'status' => 0 ) );
		}
		return call_user_func( $download, $link );
	}
}
