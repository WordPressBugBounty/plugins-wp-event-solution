<?php
/**
 * Slider Revolution sliders that come with a demo.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

use WP_Error;

/**
 * A demo page shows a slider with [rev_slider alias="home-1"], but the
 * slider itself lives in Slider Revolution's own tables, not in main.xml.
 * The catalog lists its export zip under files.sliders; this imports it with
 * Slider Revolution's own importer, the one its "Import Module" button uses.
 */
final class Sliders {

	/**
	 * Import one export zip.
	 *
	 * @param string $file Path to the downloaded zip.
	 * @return array|WP_Error id, and the alias the demo used and the one it got
	 *                        here (Slider Revolution adds a number when the alias
	 *                        is taken); tm_slider_plugin_missing, tm_slider_import_failed.
	 */
	public static function import( $file ) {
		// Version 6 keeps its importer in a file only the admin loads; version 7 autoloads it.
		if ( ! class_exists( 'RevSliderSliderImport' ) && defined( 'RS_PLUGIN_PATH' ) && file_exists( RS_PLUGIN_PATH . 'admin/includes/import.class.php' ) ) {
			require_once RS_PLUGIN_PATH . 'admin/includes/import.class.php';
		}
		if ( ! class_exists( 'RevSliderSliderImport' ) ) {
			return new WP_Error( 'tm_slider_plugin_missing', 'Slider Revolution is not active, so the demo sliders cannot be imported.' );
		}
		$result = ( new \RevSliderSliderImport() )->import_slider( true, $file );
		if ( ! is_array( $result ) || empty( $result['success'] ) || empty( $result['sliderID'] ) ) {
			$reason = is_array( $result ) && ! empty( $result['error'] ) ? ' ' . $result['error'] : '';
			return new WP_Error( 'tm_slider_import_failed', 'A demo slider could not be imported.' . $reason, array( 'file' => basename( $file ) ) );
		}
		// Version 7 reports the rename; version 6 does not, so its shortcodes keep the demo alias.
		$aliases = isset( $result['map']['slider']['aliases'] ) && is_array( $result['map']['slider']['aliases'] ) ? $result['map']['slider']['aliases'] : array();
		return array(
			'id'   => (int) $result['sliderID'],
			'from' => $aliases ? (string) key( $aliases ) : '',
			'to'   => $aliases ? (string) current( $aliases ) : '',
		);
	}

	/**
	 * Delete sliders a failed run imported.
	 *
	 * @param int[] $ids Slider IDs.
	 * @return int[] The IDs that could not be deleted; all of them when the plugin is off.
	 */
	public static function delete( array $ids ) {
		if ( ! $ids || ! class_exists( 'RevSliderSlider' ) ) {
			return $ids;
		}
		$left = array();
		foreach ( $ids as $id ) {
			$slider = new \RevSliderSlider();
			try {
				$slider->init_by_id( (int) $id, false );
				// Not found leaves the object empty, and delete_slider() would then run without an ID.
				if ( (int) $slider->get_id() === (int) $id ) {
					$slider->delete_slider();
				}
			} catch ( \Exception $e ) {
				$left[] = $id;
			}
		}
		return $left;
	}
}
