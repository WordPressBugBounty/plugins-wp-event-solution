<?php
/**
 * The theme settings step of an import run.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager\Steps;

use Eventin\Vendor\Arraytics\ThemeManager\Run;
use Eventin\Vendor\Arraytics\ThemeManager\Sliders;
use Eventin\Vendor\Arraytics\ThemeManager\Snapshot;
use WP_Error;
use WP_Term;

/**
 * Imports the demo's sliders, then writes its customizer.dat mods into
 * `theme_mods_{new theme}` only. Core keeps settings per theme and
 * switch_theme() keeps them (theme.php:818-823), so the live site does not
 * change until Finish. Site options and widgets wait for Finish too.
 */
final class SettingsStep {

	/**
	 * Core mods that hold a post ID from the demo site.
	 */
	const ID_MODS = array( 'custom_logo', 'custom_css_post_id' );

	/**
	 * Write the new theme's settings. Safe to run again: the same file and map give the same result.
	 *
	 * @param Run $run The run being imported.
	 * @return array|WP_Error Progress {done, total, current}; tm_snapshot_missing,
	 *                        tm_slider_plugin_missing, tm_slider_import_failed.
	 */
	public function __invoke( Run $run ) {
		$state    = $run->state();
		$sliders  = isset( $state['package']['files']['sliders'] ) ? $state['package']['files']['sliders'] : array();
		$imported = isset( $state['sliders'] ) ? $state['sliders'] : array();
		$done     = array(
			'done'    => count( $sliders ) + 1,
			'total'   => count( $sliders ) + 1,
			'current' => '',
		);
		// Sliders first, one per pass: each is a large zip, and the links step maps their new aliases.
		while ( count( $imported ) < count( $sliders ) ) {
			$slider = Sliders::import( $sliders[ count( $imported ) ] );
			if ( is_wp_error( $slider ) ) {
				return $slider;
			}
			$imported[] = $slider;
			$run->save( array( 'sliders' => $imported ) );
			if ( count( $imported ) < count( $sliders ) && ! $run->time_left() ) {
				return array(
					'done'    => count( $imported ),
					'total'   => $done['total'],
					'current' => $slider['to'],
				);
			}
		}
		if ( empty( $state['package']['files']['customizer'] ) ) {
			return $done;
		}

		// Package::open() checked the file: an array for this theme, no objects.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- allowed_classes false: no object is ever created.
		$data = unserialize( (string) file_get_contents( $state['package']['files']['customizer'] ), array( 'allowed_classes' => false ) );
		if ( ! is_array( $data ) || ! isset( $data['mods'] ) || ! is_array( $data['mods'] ) ) {
			return new WP_Error( 'tm_package_bad_customizer', 'The demo theme settings cannot be read.' );
		}

		$name = 'theme_mods_' . $state['theme']['slug'];
		$old  = get_option( $name );
		$mods = array_merge( is_array( $old ) ? $old : array(), self::remap( $run, $data['mods'] ) );

		$planned = Snapshot::plan( $run, $name, $mods );
		if ( is_wp_error( $planned ) ) {
			return $planned;
		}
		// On a re-import onto the live theme these are the live look: the
		// finish step writes the planned value with the other visible changes.
		if ( get_stylesheet() === $state['theme']['slug'] ) {
			return $run->save( array( 'settings_pending' => true ) ) ? $done : new WP_Error( 'tm_lock_lost', 'Another import took over.' );
		}
		// Never set_theme_mod(): it writes the active theme's settings.
		update_option( $name, $mods );
		return $done;
	}

	/**
	 * Demo IDs to the IDs this run created. An ID the import did not create is
	 * dropped, so the theme's old value or default stays instead of a random
	 * post of the customer.
	 *
	 * @param Run   $run  The run.
	 * @param array $mods Mods from customizer.dat.
	 * @return array
	 */
	private static function remap( Run $run, array $mods ) {
		$map = ContentStep::map( $run );
		/**
		 * Theme mods that hold a post ID, such as a theme's banner image. Only
		 * the theme knows them; any number could be a count or a size.
		 *
		 * @param string[] $names Mod names.
		 * @param Run      $run   The run.
		 */
		$names = (array) apply_filters( $run->config()->product() . '_tm_id_mods', self::ID_MODS, $run );

		foreach ( $names as $key ) {
			if ( ! isset( $mods[ $key ] ) || ! is_numeric( $mods[ $key ] ) ) {
				continue;
			}
			$source = (int) $mods[ $key ];
			if ( isset( $map['post'][ $source ] ) ) {
				$mods[ $key ] = $map['post'][ $source ];
			} else {
				unset( $mods[ $key ] );
			}
		}

		if ( isset( $mods['nav_menu_locations'] ) && is_array( $mods['nav_menu_locations'] ) ) {
			$locations = array();
			foreach ( $mods['nav_menu_locations'] as $location => $menu ) {
				// The demo can name a term that is not a menu (Cafesio's 30 and 31 are a product category and tag).
				if ( isset( $map['term'][ (int) $menu ] ) && get_term( (int) $map['term'][ (int) $menu ], 'nav_menu' ) instanceof WP_Term ) {
					$locations[ $location ] = $map['term'][ (int) $menu ];
				}
			}
			$mods['nav_menu_locations'] = $locations;
			// Fastfood's file has an empty list; that must not wipe the theme's old menu places.
			if ( ! $locations ) {
				unset( $mods['nav_menu_locations'] );
			}
		}
		return $mods;
	}
}
