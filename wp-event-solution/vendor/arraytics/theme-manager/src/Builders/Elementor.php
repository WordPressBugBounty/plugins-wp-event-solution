<?php
/**
 * Elementor parts of an import run.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager\Builders;

/**
 * Elementor keeps a page's design as JSON in post meta `_elementor_data`
 * (saved with plain wp_json_encode(), elementor/core/base/document.php:1384).
 * The link step fixes that JSON like any other; this class adds what only Elementor needs.
 */
final class Elementor {

	/**
	 * Meta key of a page's Elementor design.
	 */
	const DATA = '_elementor_data';

	/**
	 * Clear Elementor's generated CSS files, which still hold the old links.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		// Same call as Elementor's own link replace (elementor/includes/utils.php:271).
		if ( did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
	}
}
