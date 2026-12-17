<?php
/**
 * A template's demo files, fetched and checked.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

use WP_Error;
use XMLReader;

/**
 * Downloads a template's demo files into the run folder and refuses a bad
 * package before any import step. Writes nothing outside the run folder.
 */
final class Package {

	/**
	 * Options a template may never set (D6c).
	 */
	const BLOCKED_OPTIONS = array(
		'blogname',
		'blogdescription',
		'siteurl',
		'home',
		'users_can_register',
		'default_role',
		'active_plugins',
		'template',
		'stylesheet',
	);

	/**
	 * Also blocked: anything email or payment related, WooCommerce checkout
	 * rules and the roles option ({prefix}user_roles).
	 */
	const BLOCKED_PATTERN = '/mail|payment|gateway|stripe|paypal|^woocommerce_(checkout|cod|bacs|cheque)_|user_roles$/';

	/**
	 * Make a new run folder: `uploads/{product}-tm-{32 random characters}/`.
	 *
	 * The random name keeps the public uploads folder from being guessed; the
	 * empty index.php stops folder listing. The run deletes it when it ends.
	 *
	 * @param Config $config Checked settings of the host plugin.
	 * @return string|WP_Error Folder path, or tm_folder_failed.
	 */
	public static function create_folder( Config $config ) {
		$uploads = wp_upload_dir( null, false );
		$folder  = $uploads['basedir'] . '/' . $config->product() . '-tm-' . wp_generate_password( 32, false );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Direct filesystem is a SiteCheck requirement.
		if ( ! empty( $uploads['error'] ) || ! wp_mkdir_p( $folder ) || false === file_put_contents( $folder . '/index.php', '' ) ) {
			return new WP_Error( 'tm_folder_failed', 'Could not create a folder in uploads.' );
		}
		return $folder;
	}

	/**
	 * Download and check a template's demo files.
	 *
	 * @param Config $config   Checked settings of the host plugin.
	 * @param array  $template Checked catalog template (files, setup).
	 * @param string $theme    Stylesheet of the theme the template belongs to.
	 * @param string $folder   The run's folder (create_folder()).
	 * @return array|WP_Error {
	 *     For the run's saved state.
	 *
	 *     @type array    $files                Local path keyed by content, customizer, widgets;
	 *                                          sliders holds a list of paths.
	 *     @type int|null $front_page_source_id wp:post_id of setup.front_page in the export.
	 *     @type int|null $blog_page_source_id  wp:post_id of setup.blog_page in the export.
	 * }
	 */
	public static function open( Config $config, array $template, $theme, $folder ) {
		$setup   = $template['setup'];
		$options = isset( $setup['options'] ) ? array_keys( $setup['options'] ) : array();
		// A host may name the only options its templates can set. Null (no filter) means only the blocklist applies; an empty array means none.
		$allowed = apply_filters( $config->product() . '_tm_allowed_options', null );
		foreach ( $options as $name ) {
			if ( self::is_blocked_option( $name ) || ( is_array( $allowed ) && ! in_array( $name, $allowed, true ) ) ) {
				return new WP_Error( 'tm_package_blocked_option', "The template may not change the option $name." );
			}
		}

		// Public demo data, not code, so the SDK downloads it itself, not through Pro.
		$installer = new Installer( $config, $folder );
		$files     = array();
		foreach ( array( 'content', 'customizer', 'widgets' ) as $key ) {
			if ( isset( $template['files'][ $key ] ) ) {
				$files[ $key ] = $installer->download( $template['files'][ $key ] );
				if ( is_wp_error( $files[ $key ] ) ) {
					return $files[ $key ];
				}
				if ( ! empty( $template['sha256'][ $key ] ) && ! Integrity::matches( $files[ $key ], $template['sha256'][ $key ] ) ) {
					return new WP_Error( 'tm_file_changed', "The demo $key file is not the one the catalog lists." );
				}
			}
		}

		foreach ( isset( $template['files']['sliders'] ) ? $template['files']['sliders'] : array() as $i => $url ) {
			$path = $installer->download( $url );
			if ( is_wp_error( $path ) ) {
				return $path;
			}
			if ( ! empty( $template['sha256']['sliders'][ $i ] ) && ! Integrity::matches( $path, $template['sha256']['sliders'][ $i ] ) ) {
				return new WP_Error( 'tm_file_changed', 'A demo slider file is not the one the catalog lists.' );
			}
			$files['sliders'][] = $path;
		}

		$pages = self::source_ids( $files['content'] );
		if ( null === $pages ) {
			return new WP_Error( 'tm_package_bad_content', 'The demo content is not a WordPress export file.' );
		}

		// Found by source ID, never by slug on the site: the customer may own a page "home" (C8).
		$ids = array();
		foreach ( array( 'front_page', 'blog_page' ) as $key ) {
			$ids[ $key ] = null;
			if ( isset( $setup[ $key ] ) ) {
				$matches = isset( $pages[ $setup[ $key ] ] ) ? $pages[ $setup[ $key ] ] : array();
				if ( 1 !== count( $matches ) ) {
					$problem = $matches ? 'ambiguous' : 'missing';
					return new WP_Error( "tm_package_{$key}_$problem", "The demo content has no single page \"{$setup[ $key ]}\"." );
				}
				$ids[ $key ] = $matches[0];
			}
		}

		if ( isset( $files['customizer'] ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- allowed_classes false: no object is ever created.
			$data = unserialize( (string) file_get_contents( $files['customizer'] ), array( 'allowed_classes' => false ) );
			if ( ! is_array( $data ) || ! isset( $data['template'] ) || ! is_array( $data['mods'] ?? null ) ) {
				return new WP_Error( 'tm_package_bad_customizer', 'The demo theme settings cannot be read.' );
			}
			if ( $theme !== $data['template'] ) {
				return new WP_Error( 'tm_package_wrong_theme', 'The demo theme settings belong to another theme.' );
			}
		}

		if ( isset( $files['widgets'] ) && ! is_array( json_decode( (string) file_get_contents( $files['widgets'] ), true ) ) ) {
			return new WP_Error( 'tm_package_bad_widgets', 'The demo widgets cannot be read.' );
		}

		return array(
			'files'                => $files,
			'front_page_source_id' => $ids['front_page'],
			'blog_page_source_id'  => $ids['blog_page'],
		);
	}

	/**
	 * Whether a template may never set this option.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	public static function is_blocked_option( $name ) {
		return in_array( $name, self::BLOCKED_OPTIONS, true ) || (bool) preg_match( self::BLOCKED_PATTERN, $name );
	}

	/**
	 * Source IDs of the export's items of one type, by slug. Reads the file as a stream, so a big export stays cheap.
	 *
	 * @param string $file Downloaded content file.
	 * @param string $type Post type, e.g. page or elementor_library.
	 * @return array|null int[] keyed by wp:post_name, or null when the file is not a WordPress export.
	 */
	public static function source_ids( $file, $type = 'page' ) {
		$reader   = new XMLReader();
		$previous = libxml_use_internal_errors( true );
		libxml_clear_errors();
		$pages    = array();
		$is_wxr   = false;
		$root     = null;

		// LIBXML_NONET: an export file must never make the server fetch other URLs.
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader and DOM property names.
		$more = $reader->open( $file, null, LIBXML_NONET ) && $reader->read();
		while ( $more ) {
			if ( XMLReader::ELEMENT !== $reader->nodeType ) {
				$more = $reader->read();
				continue;
			}
			if ( null === $root ) {
				$root = $reader->name;
			}
			if ( 'wp:wxr_version' === $reader->name ) {
				$is_wxr = true;
			} elseif ( 'item' === $reader->name ) {
				$fields = array();
				$node   = $reader->expand();
				foreach ( $node ? $node->childNodes : array() as $child ) {
					$fields[ $child->nodeName ] = $child->textContent;
				}
				if ( isset( $fields['wp:post_type'], $fields['wp:post_name'], $fields['wp:post_id'] ) && $type === $fields['wp:post_type'] ) {
					$pages[ $fields['wp:post_name'] ][] = (int) $fields['wp:post_id'];
				}
				$more = $reader->next();
				continue;
			}
			$more = $reader->read();
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

		$broken = (bool) libxml_get_errors();
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$reader->close();

		return ( 'rss' === $root && $is_wxr && ! $broken ) ? $pages : null;
	}
}
