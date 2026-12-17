<?php
/**
 * Stand-ins for content types the target theme registers itself.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

/**
 * Themes like Induxo and Exhibz register their types in the theme, and the
 * import runs while the old theme is active, so WordPress cannot save those
 * items yet. A hidden stand-in for a name the new theme registers lets them
 * be saved; the theme's own registration takes over once it is active.
 */
final class ThemeTypes {

	/**
	 * Most PHP files read from one theme; a theme folder is never this big.
	 */
	const MAX_FILES = 5000;

	/**
	 * Larger files are skipped: generated code, not where types are registered.
	 */
	const MAX_FILE_BYTES = 1048576;

	/**
	 * The names the theme's own PHP passes as the first argument of a call,
	 * such as register_post_type( 'ts-team', ... ) or a theme helper's
	 * xs_init( 'ts-team', ... ). A mere mention like is_singular( 'product' )
	 * does not count, nor do plugin copies bundled inside the theme folder.
	 *
	 * @param string   $theme_slug Installed theme.
	 * @param string[] $names      Post types and taxonomies to look for.
	 * @return string[] The names found, in the order given.
	 */
	public static function declared( $theme_slug, array $names ) {
		$theme = wp_get_theme( $theme_slug );
		if ( ! $names || ! $theme->exists() ) {
			return array();
		}
		$root  = wp_normalize_path( $theme->get_stylesheet_directory() );
		$left  = array_values( array_unique( $names ) );
		$found = array();
		$files = 0;
		$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $items as $file ) {
			$path = wp_normalize_path( $file->getPathname() );
			if ( 'php' !== strtolower( $file->getExtension() ) || $file->getSize() > self::MAX_FILE_BYTES
				|| preg_match( '#/(plugins|vendor|node_modules)/#i', substr( $path, strlen( $root ) ) ) ) {
				continue;
			}
			if ( ++$files > self::MAX_FILES ) {
				break;
			}
			$code = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
			foreach ( $left as $i => $name ) {
				if ( preg_match( '/\(\s*[\'"]' . preg_quote( $name, '/' ) . '[\'"]\s*,/', $code ) ) {
					$found[] = $name;
					unset( $left[ $i ] );
				}
			}
			if ( ! $left ) {
				break;
			}
		}
		return array_values( array_intersect( $names, $found ) );
	}

	/**
	 * Register hidden stand-ins for the names not registered yet.
	 *
	 * @param string[] $post_types Post types.
	 * @param string[] $taxonomies Taxonomies.
	 * @return void
	 */
	public static function stand_in( array $post_types, array $taxonomies ) {
		$hidden = array(
			'public'       => false,
			'hierarchical' => true,
			'rewrite'      => false,
			'query_var'    => false,
		);
		foreach ( $post_types as $type ) {
			if ( ! post_type_exists( $type ) ) {
				register_post_type( $type, array_merge( $hidden, array( 'label' => $type ) ) );
			}
		}
		foreach ( $taxonomies as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				register_taxonomy( $taxonomy, array(), array_merge( $hidden, array( 'label' => $taxonomy ) ) );
			}
		}
	}
}
