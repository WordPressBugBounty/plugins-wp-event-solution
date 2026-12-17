<?php
/**
 * The template list of one host plugin.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

use WP_Error;

/**
 * Fetches the template list, caches it, and keeps the last good copy for when
 * the server is down. Fetches only when called, so it adds no hooks.
 */
final class Catalog {

	/**
	 * Highest catalog `schema` this SDK understands.
	 */
	const SCHEMA = 1;

	/**
	 * Checked settings of the host plugin.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Set up the list for one host plugin.
	 *
	 * @param Config $config Checked settings of the host plugin.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * The checked template list: cached 12 h; after a failure the last good copy is kept for an hour.
	 *
	 * @param bool $force Skip the cache and the wait after a failure. Honoured once per 60 s.
	 * @return array|WP_Error The list, the last good copy when a fetch fails, or
	 *                        tm_catalog_unavailable when there is no good copy yet.
	 */
	public function get( $force = false ) {
		$key = $this->key();

		// A Retry button clicked again and again must not hammer the server.
		if ( $force && get_transient( $key . '_forced' ) ) {
			$force = false;
		}
		if ( $force ) {
			set_transient( $key . '_forced', 1, MINUTE_IN_SECONDS );
		} else {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
			// The wait after a failure only spares the server while there is a copy to
			// show; with none the page is empty anyway, so try again.
			if ( get_transient( $key . '_backoff' ) ) {
				$last = $this->last_good();
				if ( ! is_wp_error( $last ) ) {
					return $last;
				}
			}
		}

		$catalog = $this->fetch();
		if ( null === $catalog ) {
			set_transient( $key . '_backoff', 1, HOUR_IN_SECONDS );
			return $this->last_good();
		}

		set_transient( $key, $catalog, 12 * HOUR_IN_SECONDS );
		update_option( $key . '_last', $catalog, false );
		return $catalog;
	}

	/**
	 * Cache name. A strict site keeps its own: a list saved without the seal check
	 * (older package version, or a development URL) has no fingerprints and must
	 * not be used for imports, so the site fetches a checked one instead.
	 *
	 * @return string
	 */
	private function key() {
		return $this->config->product() . ( $this->config->strict() ? '_tm_catalog_signed' : '_tm_catalog' );
	}

	/**
	 * Last good copy, or the error the page shows when there is none.
	 *
	 * @return array|WP_Error
	 */
	private function last_good() {
		$last = get_option( $this->key() . '_last' );
		if ( is_array( $last ) ) {
			return $last;
		}
		return new WP_Error( 'tm_catalog_unavailable', 'Templates are temporarily unavailable.' );
	}

	/**
	 * Download and check the list.
	 *
	 * @return array|null Checked list, or null when the server, the JSON or its schema is not usable.
	 */
	private function fetch() {
		$body = $this->download( $this->config->catalog_url() );
		if ( null === $body ) {
			return null;
		}
		// A changed list (hacked demo server) must not reach the site; the last good copy stays.
		if ( $this->config->strict() && ! Integrity::signed( $body, (string) $this->download( $this->config->catalog_url() . '.sig' ), $this->config->catalog_key() ) ) {
			return null;
		}
		$data = json_decode( $body, true );

		if ( ! is_array( $data )
			|| ! isset( $data['schema'], $data['product'], $data['updated'], $data['themes'] )
			|| ! is_int( $data['schema'] ) || $data['schema'] < 1 || $data['schema'] > self::SCHEMA
			|| $this->config->product() !== $data['product']
			|| ! is_string( $data['updated'] ) || ! is_array( $data['themes'] )
		) {
			return null;
		}

		$themes = array();
		foreach ( $data['themes'] as $raw ) {
			$theme = $this->check_theme( $raw );
			if ( $theme ) {
				$themes[] = $theme;
			}
		}
		// The list is uploaded by hand: a typo that breaks every theme must not
		// replace the last good copy with an empty page for 12 hours.
		if ( $data['themes'] && ! $themes ) {
			return null;
		}

		return array(
			'schema'  => $data['schema'],
			'product' => $data['product'],
			'updated' => $data['updated'],
			'themes'  => $themes,
		);
	}

	/**
	 * Body of a catalog file.
	 *
	 * @param string $url The catalog or its signature.
	 * @return string|null Null when the server gave no 200.
	 */
	private function download( $url ) {
		$args = array(
			'timeout'    => 10,
			// WordPress's default User-Agent carries the site URL (class-wp-http.php:211).
			'user-agent' => $this->config->product() . '-site-templates',
		);
		// Local test sites resolve to 127.0.0.1, which the safe variant refuses.
		$response = $this->config->dev_mode() ? wp_remote_get( $url, $args ) : wp_safe_remote_get( $url, $args );
		return 200 === (int) wp_remote_retrieve_response_code( $response ) ? wp_remote_retrieve_body( $response ) : null;
	}

	/**
	 * Check one theme and its templates.
	 *
	 * @param mixed $raw Theme from the JSON.
	 * @return array|null Theme with only known fields, or null when it is invalid or has no valid template.
	 */
	private function check_theme( $raw ) {
		$theme = $this->check_source_item( $raw );
		if ( ! $theme || ! isset( $raw['version'], $raw['templates'] ) || ! $this->is_version( $raw['version'] ) || ! is_array( $raw['templates'] ) ) {
			$this->dropped( $raw, 'slug' );
			return null;
		}
		$theme['version'] = $raw['version'];
		// Lowest installed version of this theme the demos work with; checked before an import.
		if ( isset( $raw['min_version'] ) ) {
			if ( ! $this->is_version( $raw['min_version'] ) ) {
				$this->dropped( $raw, 'slug' );
				return null;
			}
			$theme['min_version'] = $raw['min_version'];
		}

		if ( isset( $raw['screenshot'] ) ) {
			if ( ! $this->is_url( $raw['screenshot'], false ) ) {
				$this->dropped( $raw, 'slug' );
				return null;
			}
			$theme['screenshot'] = $raw['screenshot'];
		}

		// Every template needs the theme's plugins, so one bad plugin drops them all.
		$theme['plugins'] = $this->check_plugins( isset( $raw['plugins'] ) ? $raw['plugins'] : array() );
		if ( null === $theme['plugins'] ) {
			$this->dropped( $raw, 'slug' );
			return null;
		}

		$theme['templates'] = array();
		foreach ( $raw['templates'] as $raw_template ) {
			$template = $this->check_template( $raw_template );
			if ( $template ) {
				$theme['templates'][] = $template;
			} else {
				$this->dropped( $raw_template, 'id' );
			}
		}
		return $theme['templates'] ? $theme : null;
	}

	/**
	 * Check one template.
	 *
	 * @param mixed $raw Template from the JSON.
	 * @return array|null Template with only known fields, or null when a field is missing or wrong.
	 */
	private function check_template( $raw ) {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		foreach ( array( 'id', 'name', 'description', 'preview_image', 'preview_url', 'access', 'revision', 'requires', 'files', 'setup' ) as $key ) {
			if ( ! isset( $raw[ $key ] ) ) {
				return null;
			}
		}
		$requires = $raw['requires'];
		$files    = $raw['files'];
		$setup    = $raw['setup'];

		if ( ! $this->is_slug( $raw['id'] ) || ! $this->is_text( $raw['name'] ) || ! is_string( $raw['description'] )
			|| ! $this->is_url( $raw['preview_image'], false ) || ! $this->is_url( $raw['preview_url'], false )
			|| ! in_array( $raw['access'], array( 'pro', 'free' ), true )
			|| ! is_int( $raw['revision'] ) || $raw['revision'] < 1
			|| ! is_array( $requires ) || ! is_array( $files ) || ! is_array( $setup )
		) {
			return null;
		}

		$template = array(
			'id'            => $raw['id'],
			'name'          => $raw['name'],
			'description'   => $raw['description'],
			'preview_image' => $raw['preview_image'],
			'preview_url'   => $raw['preview_url'],
			'access'        => $raw['access'],
			'revision'      => $raw['revision'],
			'requires'      => array(),
			'files'         => array(),
			'setup'         => array(),
		);

		foreach ( array( 'wp', 'php', 'host_plugin' ) as $key ) {
			if ( ! isset( $requires[ $key ] ) || ! $this->is_version( $requires[ $key ] ) ) {
				return null;
			}
			$template['requires'][ $key ] = $requires[ $key ];
		}

		$hashes = isset( $raw['sha256'] ) && is_array( $raw['sha256'] ) ? $raw['sha256'] : array();
		foreach ( array( 'content', 'customizer', 'widgets' ) as $key ) {
			if ( isset( $files[ $key ] ) ) {
				if ( ! $this->is_url( $files[ $key ], true ) ) {
					return null;
				}
				$template['files'][ $key ] = $files[ $key ];
				$hash                      = $this->hash_for( $hashes, $key );
				if ( false === $hash ) {
					return null;
				}
				if ( $hash ) {
					$template['sha256'][ $key ] = $hash;
				}
			}
		}
		if ( ! isset( $template['files']['content'] ) ) {
			return null;
		}
		// Slider Revolution export zips, in the order their hashes are listed.
		if ( isset( $files['sliders'] ) ) {
			$sliders = $files['sliders'];
			$sums    = isset( $hashes['sliders'] ) ? $hashes['sliders'] : null;
			if ( ! is_array( $sliders ) || ! $sliders || array_values( $sliders ) !== $sliders
				|| ( null !== $sums && ( ! is_array( $sums ) || count( $sums ) !== count( $sliders ) ) ) ) {
				return null;
			}
			foreach ( $sliders as $i => $url ) {
				$hash = $this->hash_for( null === $sums ? array() : array_values( $sums ), $i );
				if ( ! $this->is_url( $url, true ) || false === $hash ) {
					return null;
				}
				$template['files']['sliders'][] = $url;
				if ( $hash ) {
					$template['sha256']['sliders'][] = $hash;
				}
			}
		}

		$setup_checks = array(
			'demo_url'        => 'url',
			'front_page'      => 'text',
			'blog_page'       => 'text',
			'elementor_kit'   => 'text',
			'menus'           => 'map',
			'system_pages'    => 'map',
			'skip_post_types' => 'list',
			'options'         => 'options',
		);
		if ( ! isset( $setup['demo_url'] ) ) {
			return null;
		}
		foreach ( $setup_checks as $key => $type ) {
			if ( isset( $setup[ $key ] ) ) {
				if ( ! $this->is_setup_value( $setup[ $key ], $type ) ) {
					return null;
				}
				$template['setup'][ $key ] = $setup[ $key ];
			}
		}

		if ( isset( $raw['plugins'] ) ) {
			$template['plugins'] = $this->check_plugins( $raw['plugins'] );
			if ( null === $template['plugins'] ) {
				return null;
			}
		}

		if ( isset( $raw['adds'] ) ) {
			if ( ! is_array( $raw['adds'] ) ) {
				return null;
			}
			$template['adds'] = array();
			foreach ( array( 'pages', 'products', 'posts', 'images' ) as $key ) {
				if ( isset( $raw['adds'][ $key ] ) ) {
					if ( ! is_int( $raw['adds'][ $key ] ) || $raw['adds'][ $key ] < 0 ) {
						return null;
					}
					$template['adds'][ $key ] = $raw['adds'][ $key ];
				}
			}
		}

		if ( isset( $raw['download_mb'] ) ) {
			if ( ! is_int( $raw['download_mb'] ) && ! is_float( $raw['download_mb'] ) ) {
				return null;
			}
			$template['download_mb'] = $raw['download_mb'];
		}

		return $template;
	}

	/**
	 * Check a plugin list.
	 *
	 * @param mixed $raw Plugin list from the JSON.
	 * @return array|null Plugins with only known fields, or null when any plugin is invalid.
	 */
	private function check_plugins( $raw ) {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$plugins = array();
		foreach ( $raw as $raw_plugin ) {
			$plugin = $this->check_source_item( $raw_plugin );
			if ( ! $plugin ) {
				return null;
			}
			if ( isset( $raw_plugin['min_version'] ) ) {
				if ( ! $this->is_version( $raw_plugin['min_version'] ) ) {
					return null;
				}
				$plugin['min_version'] = $raw_plugin['min_version'];
			}
			$plugins[] = $plugin;
		}
		return $plugins;
	}

	/**
	 * Check the fields a theme and a plugin share: where the zip comes from.
	 *
	 * @param mixed $raw Theme or plugin from the JSON.
	 * @return array|null slug, name, source, and for licensed items url and optional inner.
	 */
	private function check_source_item( $raw ) {
		if ( ! is_array( $raw ) || ! isset( $raw['slug'], $raw['name'], $raw['source'] )
			|| ! $this->is_slug( $raw['slug'] ) || ! $this->is_text( $raw['name'] )
			|| ! in_array( $raw['source'], array( 'wporg', 'licensed' ), true )
		) {
			return null;
		}
		$item = array(
			'slug'   => $raw['slug'],
			'name'   => $raw['name'],
			'source' => $raw['source'],
		);
		// A wporg item installs from wordpress.org, so url and inner mean nothing there.
		if ( 'wporg' === $raw['source'] ) {
			return $item;
		}

		if ( ! isset( $raw['url'] ) || ! $this->is_url( $raw['url'], true ) ) {
			return null;
		}
		$item['url'] = $raw['url'];
		$hash        = $this->hash_for( $raw, 'sha256' );
		if ( false === $hash ) {
			return null;
		}
		if ( $hash ) {
			$item['sha256'] = $hash;
		}
		if ( isset( $raw['inner'] ) ) {
			if ( ! $this->is_inner_path( $raw['inner'] ) ) {
				return null;
			}
			$item['inner'] = $raw['inner'];
		}
		return $item;
	}

	/**
	 * The sha256 a file must match.
	 *
	 * @param array  $list Where the hash sits (an item, or a template's sha256 map).
	 * @param string $key  Its key.
	 * @return string|false|null The hash; null when none is needed; false when it is
	 *                           missing on a strict site or not a sha256.
	 */
	private function hash_for( array $list, $key ) {
		if ( ! isset( $list[ $key ] ) ) {
			return $this->config->strict() ? false : null;
		}
		return Integrity::is_hash( $list[ $key ] ) ? $list[ $key ] : false;
	}

	/**
	 * Whether a path stays inside the bundle once it is unzipped.
	 *
	 * The catalog is a public file, so a typo or a tampered entry must never
	 * point the installer at a file outside the unzip folder.
	 *
	 * @param mixed $path Path of the zip inside the bundle.
	 * @return bool
	 */
	private function is_inner_path( $path ) {
		return $this->is_text( $path )
			&& '/' !== $path[0]
			&& false === strpos( $path, '\\' )
			&& ! in_array( '..', explode( '/', $path ), true );
	}

	/**
	 * Whether a value is a usable URL.
	 *
	 * @param mixed $url      Value from the JSON.
	 * @param bool  $download True for files the SDK downloads: these must be https,
	 *                        because a zip swapped on the way would be installed as code.
	 * @return bool
	 */
	private function is_url( $url, $download ) {
		if ( ! is_string( $url ) || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return false;
		}
		$allowed = ( $download && ! $this->config->dev_mode() ) ? array( 'https' ) : array( 'http', 'https' );
		return in_array( wp_parse_url( $url, PHP_URL_SCHEME ), $allowed, true );
	}

	/**
	 * Check one `setup` value by its expected type.
	 *
	 * @param mixed  $value Value from the JSON.
	 * @param string $type  url, text, map (string to string), list (of strings) or options.
	 * @return bool
	 */
	private function is_setup_value( $value, $type ) {
		switch ( $type ) {
			case 'url':
				return $this->is_url( $value, false );
			case 'text':
				return $this->is_text( $value );
			case 'list':
				return is_array( $value ) && array_values( $value ) === $value
					&& count( array_filter( $value, 'is_string' ) ) === count( $value );
			case 'map':
				return is_array( $value ) && count( array_filter( $value, 'is_string' ) ) === count( $value )
					&& count( array_filter( array_keys( $value ), 'is_string' ) ) === count( $value );
			default:
				// Option values may be any JSON value; the names must be option names.
				return is_array( $value ) && count( array_filter( array_keys( $value ), 'is_string' ) ) === count( $value );
		}
	}

	/**
	 * Whether a value is a slug or id: lower case letters, digits, - and _.
	 *
	 * @param mixed $value Value from the JSON.
	 * @return bool
	 */
	private function is_slug( $value ) {
		return is_string( $value ) && (bool) preg_match( '/^[a-z0-9_-]{1,100}$/', $value );
	}

	/**
	 * Whether a value is a non-empty string.
	 *
	 * @param mixed $value Value from the JSON.
	 * @return bool
	 */
	private function is_text( $value ) {
		return is_string( $value ) && '' !== trim( $value );
	}

	/**
	 * Whether a value is a version number.
	 *
	 * @param mixed $value Value from the JSON.
	 * @return bool
	 */
	private function is_version( $value ) {
		return is_string( $value ) && (bool) preg_match( Config::VERSION_PATTERN, $value );
	}

	/**
	 * Tell a developer why a theme or template is missing from the page.
	 *
	 * @param mixed  $raw      The dropped theme or template.
	 * @param string $id_field Field that names it: slug or id.
	 * @return void
	 */
	private function dropped( $raw, $id_field ) {
		$name = ( is_array( $raw ) && isset( $raw[ $id_field ] ) && is_string( $raw[ $id_field ] ) ) ? $raw[ $id_field ] : '';
		do_action( $this->config->product() . '_tm_catalog_dropped', $name, 'slug' === $id_field ? 'theme' : 'template' );
	}
}
