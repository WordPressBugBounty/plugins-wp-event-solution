<?php
/**
 * Whether this site can import a template.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

/**
 * Lists every reason a template cannot be imported here, before anything is
 * downloaded. Changes nothing on the site.
 */
final class SiteCheck {

	/**
	 * Checked settings of the host plugin.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Set up the check for one host plugin.
	 *
	 * @param Config $config Checked settings of the host plugin.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Check the current user and site against one template.
	 *
	 * @param array $template A checked catalog template. `plugins` must already
	 *                        hold the theme's plugins plus the template's own.
	 * @param array $theme    The template's catalog theme (slug, min_version); empty skips the theme check.
	 * @return array {
	 *     @type bool     $ok           True when nothing stops the import.
	 *     @type string[] $reasons      Reason keys, e.g. php_too_old or plugin_update_required:elementor.
	 *     @type array[]  $plugins      Each: slug, installed_version, needed, action (none|activate|install|update_required).
	 *     @type int[]    $site_content Published pages and products, for the live-site warning.
	 * }
	 */
	public function run( array $template, array $theme = array() ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! function_exists( 'get_filesystem_method' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$reasons = array();
		$caps    = array(
			'manage_options' => 'no_permission',
			'install_themes' => 'cannot_install_themes',
			'switch_themes'  => 'cannot_switch_themes',
		);
		foreach ( $caps as $cap => $reason ) {
			if ( ! current_user_can( $cap ) ) {
				$reasons[] = $reason;
			}
		}

		$plugins = $this->plugins( isset( $template['plugins'] ) ? $template['plugins'] : array() );
		$actions = wp_list_pluck( $plugins, 'action' );
		if ( ( in_array( 'install', $actions, true ) && ! current_user_can( 'install_plugins' ) )
			|| ( in_array( 'activate', $actions, true ) && ! current_user_can( 'activate_plugins' ) )
		) {
			$reasons[] = 'cannot_install_plugins';
		}

		// Other methods need FTP details the import cannot ask for mid-run.
		if ( 'direct' !== get_filesystem_method() ) {
			$reasons[] = 'filesystem_not_direct';
		}

		$requires = isset( $template['requires'] ) ? $template['requires'] : array();
		$versions = array(
			'wp_too_old'   => array( get_bloginfo( 'version' ), 'wp' ),
			'php_too_old'  => array( PHP_VERSION, 'php' ),
			'host_too_old' => array( $this->config->host_version(), 'host_plugin' ),
		);
		foreach ( $versions as $reason => $pair ) {
			if ( ! empty( $requires[ $pair[1] ] ) && version_compare( $pair[0], $requires[ $pair[1] ], '<' ) ) {
				$reasons[] = $reason;
			}
		}

		foreach ( $plugins as $plugin ) {
			if ( 'update_required' === $plugin['action'] ) {
				$reasons[] = 'plugin_update_required:' . $plugin['slug'];
			}
		}

		// An installed theme is never replaced, so an old copy would get the demo's settings meant for a newer one.
		if ( ! empty( $theme['slug'] ) && ! empty( $theme['min_version'] ) ) {
			$installed = wp_get_theme( $theme['slug'] );
			if ( $installed->exists() && version_compare( (string) $installed->get( 'Version' ), $theme['min_version'], '<' ) ) {
				$reasons[] = 'theme_update_required:' . $theme['slug'];
			}
		}

		$products = post_type_exists( 'product' ) ? (int) wp_count_posts( 'product' )->publish : 0;

		return array(
			'ok'           => ! $reasons,
			'reasons'      => $reasons,
			'plugins'      => $plugins,
			'site_content' => array(
				'pages'    => (int) wp_count_posts( 'page' )->publish,
				'products' => $products,
			),
		);
	}

	/**
	 * What each needed plugin requires on this site.
	 *
	 * @param array $needed Catalog plugins: slug, optional min_version.
	 * @return array[] Each: slug, installed_version, needed, action.
	 */
	private function plugins( array $needed ) {
		$installed = array();
		foreach ( get_plugins() as $file => $data ) {
			$slug               = '.' === dirname( $file ) ? basename( $file, '.php' ) : dirname( $file );
			$installed[ $slug ] = array( $file, $data['Version'] );
		}

		$result = array();
		foreach ( $needed as $plugin ) {
			$slug    = $plugin['slug'];
			$min     = isset( $plugin['min_version'] ) ? $plugin['min_version'] : null;
			$version = isset( $installed[ $slug ] ) ? $installed[ $slug ][1] : null;

			// v1 never updates a plugin the customer has: that could change their live site.
			if ( null === $version ) {
				$action = 'install';
			} elseif ( null !== $min && version_compare( $version, $min, '<' ) ) {
				$action = 'update_required';
			} elseif ( ! is_plugin_active( $installed[ $slug ][0] ) ) {
				$action = 'activate';
			} else {
				$action = 'none';
			}

			$result[] = array(
				'slug'              => $slug,
				'installed_version' => $version,
				'needed'            => $min,
				'action'            => $action,
			);
		}
		return $result;
	}
}
