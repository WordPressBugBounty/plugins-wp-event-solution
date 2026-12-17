<?php
/**
 * Installs a template's theme and plugins.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

use Eventin\Vendor\Arraytics\ThemeManager\Sources\StoreSource;
use Eventin\Vendor\Arraytics\ThemeManager\Steps\FinishStep;
use Eventin\Vendor\Arraytics\ThemeManager\Sources\WporgSource;
use Automatic_Upgrader_Skin;
use Plugin_Upgrader;
use Theme_Upgrader;
use WP_Error;

/**
 * Installs missing items and activates inactive plugins, for one run.
 *
 * Sources come from the `{product}_tm_sources` filter as
 * `[ name => [ 'fetch' => callable ] ]`. `fetch( $item, $download )` gets the
 * catalog item plus `type` (theme|plugin) and returns a local zip path or a
 * WP_Error. `$download( $url, $headers )` is this class's download().
 */
final class Installer {

	/**
	 * Largest single download (theme bundle or demo file), in bytes.
	 */
	const MAX_DOWNLOAD_BYTES = 524288000;

	/**
	 * Extensions a download keeps on disk: zips and the demo files.
	 */
	const DOWNLOAD_EXTENSIONS = array( 'zip', 'xml', 'dat', 'wie', 'json' );

	/**
	 * Largest total size, and most files, a bundle may unzip to.
	 */
	const MAX_UNZIPPED_BYTES = 1610612736;
	const MAX_UNZIPPED_FILES = 20000;

	/**
	 * Checked settings of the host plugin.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * The run's own folder; every download goes here.
	 *
	 * @var string
	 */
	private $folder;

	/**
	 * Unzipped bundle folder keyed by bundle URL.
	 *
	 * @var string[]
	 */
	private $bundles;

	/**
	 * Checks the site after each plugin this run turns on; null skips the check.
	 *
	 * @var SiteHealth|null
	 */
	private $health;

	/**
	 * Set up the installer for one run.
	 *
	 * @param Config          $config  Checked settings of the host plugin.
	 * @param string          $folder  The run's folder (Package::create_folder()).
	 * @param string[]        $bundles Saved bundles() of this run, so a bundle is fetched once per run.
	 * @param SiteHealth|null $health  Site check after activation, or null where the site cannot be checked.
	 */
	public function __construct( Config $config, $folder, array $bundles = array(), $health = null ) {
		$this->config  = $config;
		$this->folder  = untrailingslashit( $folder );
		$this->bundles = $bundles;
		$this->health  = $health instanceof SiteHealth ? $health : null;
	}

	/**
	 * Whether an item can be installed here. v1: Pro active is enough.
	 *
	 * @param array $item Catalog theme or plugin.
	 * @return string ready, or needs_pro when no source handles the item.
	 */
	public function status( array $item ) {
		$sources = $this->sources();
		return isset( $sources[ $item['source'] ] ) ? 'ready' : 'needs_pro';
	}

	/**
	 * Install the item when missing and activate it when it is an inactive plugin.
	 *
	 * Never updates an installed item and never switches the theme.
	 *
	 * @param string $type theme or plugin.
	 * @param array  $item Catalog theme or plugin.
	 * @return true|WP_Error Any error from the source or the upgrader, unchanged.
	 */
	public function ensure( $type, array $item ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		$plugin = 'plugin' === $type ? $this->plugin_file( $item['slug'] ) : null;
		if ( 'theme' === $type ? wp_get_theme( $item['slug'] )->exists() : null !== $plugin ) {
			return $plugin ? $this->activate( $plugin, $item ) : true;
		}

		$sources = $this->sources();
		if ( ! isset( $sources[ $item['source'] ] ) ) {
			return new WP_Error( 'needs_pro', 'This template needs Pro.' );
		}
		$item['type'] = $type;
		$package      = empty( $item['inner'] ) ? $this->fetch( $item, $sources[ $item['source'] ] ) : $this->from_bundle( $item, $sources[ $item['source'] ] );
		if ( is_wp_error( $package ) ) {
			return $package;
		}
		// A direct theme or plugin zip can also unpack to far more than its size. A bundle's inner zip was already checked as part of the bundle, so only check what came straight from a source.
		if ( empty( $item['inner'] ) ) {
			$too_big = $this->zip_problem( $package );
			if ( $too_big ) {
				return $too_big;
			}
		}

		/*
		 * install() returns null when the download or unzip fails and hands the
		 * WP_Error only to the skin (class-wp-upgrader.php run()), so keep it here.
		 */
		$skin     = new class() extends Automatic_Upgrader_Skin {
			/**
			 * Last WP_Error the upgrader reported.
			 *
			 * @var WP_Error|null
			 */
			public $wp_error;

			/**
			 * Keep the error object, then report it as usual.
			 *
			 * @param string|WP_Error $errors Error from the upgrader.
			 * @return void
			 */
			public function error( $errors ) {
				if ( is_wp_error( $errors ) ) {
					$this->wp_error = $errors;
				}
				// run() already opened the buffer; this skin's header() never sets the flag, so a second one would leak.
				$this->done_header = true;
				parent::error( $errors );
			}
		};
		$upgrader = 'theme' === $type ? new Theme_Upgrader( $skin ) : new Plugin_Upgrader( $skin );

		// Later steps find the item by its catalog slug. Refusing here, before core
		// moves the files (class-wp-upgrader.php:632), leaves nothing on the site.
		$check_slug = function ( $source ) use ( $item ) {
			if ( ! is_wp_error( $source ) && basename( untrailingslashit( $source ) ) !== $item['slug'] ) {
				return $this->slug_mismatch( $item );
			}
			return $source;
		};
		add_filter( 'upgrader_source_selection', $check_slug, 20 );
		$result = $upgrader->install( $package );
		remove_filter( 'upgrader_source_selection', $check_slug, 20 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! $result ) {
			return $skin->wp_error ? $skin->wp_error : new WP_Error( 'tm_install_failed', implode( ' ', $skin->get_upgrade_messages() ) );
		}

		// Later steps find the item by its catalog slug, so a zip with another folder name would break them.
		if ( 'theme' === $type ) {
			return wp_get_theme( $item['slug'] )->exists() ? true : $this->slug_mismatch( $item );
		}
		$plugin = $this->plugin_file( $item['slug'] );
		return $plugin ? $this->activate( $plugin, $item ) : $this->slug_mismatch( $item );
	}

	/**
	 * Unzipped bundles of this run, for the run's saved state.
	 *
	 * @return string[] Unzipped folder keyed by bundle URL.
	 */
	public function bundles() {
		return $this->bundles;
	}

	/**
	 * Download a file into the run folder. Given to every source's fetch().
	 *
	 * @param string   $url     File URL.
	 * @param string[] $headers Request headers, e.g. X-TM-License.
	 * @return string|WP_Error Local path; license_invalid only when the server
	 *                         says so in X-TM-Error, else tm_download_failed with the HTTP status.
	 */
	public function download( $url, array $headers = array() ) {
		$extension = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		// Only file types the import reads: a signed link like /index.php?file=… must not
		// leave a .php file in the web-reachable uploads folder.
		$file = $this->folder . '/' . md5( $url ) . ( in_array( $extension, self::DOWNLOAD_EXTENSIONS, true ) ? ".$extension" : '' );
		$args      = array(
			// Above the 20 s work budget on purpose (a zip cannot be resumed), but well below a host's gateway limit.
			'timeout'             => 120,
			'limit_response_size' => self::MAX_DOWNLOAD_BYTES,
			'stream'              => true,
			'filename'            => $file,
			'headers'             => $headers,
			'user-agent'          => $this->config->product() . '-site-templates',
		);
		// Local test sites resolve to 127.0.0.1, which the safe variant refuses.
		$get      = $this->config->dev_mode() ? 'wp_remote_get' : 'wp_safe_remote_get';
		$deadline = microtime( true ) + $args['timeout'];
		$response = $get( $url, $args );
		// Retry a transient failure once, using only the time left from the first request.
		$remaining = (int) floor( $deadline - microtime( true ) );
		if ( $remaining > 0 && $this->can_retry_download( $response ) ) {
			$args['timeout'] = $remaining;
			$response       = $get( $url, $args );
		}
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'tm_download_failed', $response->get_error_message(), array( 'status' => 0 ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 === $code ) {
			// The transport cuts a longer body off at the limit without an error.
			clearstatcache( true, $file );
			if ( filesize( $file ) >= self::MAX_DOWNLOAD_BYTES ) {
				return new WP_Error( 'tm_download_too_big', 'The download is larger than the allowed size.' );
			}
			return $file;
		}
		// A firewall or a missing file also answers 401/403: only an explicit header means a bad license.
		if ( 'license_invalid' === wp_remote_retrieve_header( $response, 'x-tm-error' ) ) {
			return new WP_Error( 'license_invalid', 'The license was refused.', array( 'status' => $code ) );
		}
		return new WP_Error( 'tm_download_failed', "Download failed (HTTP $code).", array( 'status' => $code ) );
	}

	/**
	 * Only retry connection interruptions and gateway errors.
	 *
	 * @param array|WP_Error $response WordPress HTTP response.
	 * @return bool
	 */
	private function can_retry_download( $response ) {
		if ( is_wp_error( $response ) ) {
			return 'http_request_failed' === $response->get_error_code()
				&& 1 === preg_match( '/^cURL error (18|28|52|56):/i', $response->get_error_message() );
		}
		return 'license_invalid' !== wp_remote_retrieve_header( $response, 'x-tm-error' )
			&& in_array( (int) wp_remote_retrieve_response_code( $response ), array( 502, 503, 504 ), true );
	}

	/**
	 * Sources by name. The built-in wporg source always wins over the filter;
	 * `licensed` comes from the filter, else from the Pro plugin's store settings.
	 *
	 * @return array[] Each: [ 'fetch' => callable ].
	 */
	private function sources() {
		$sources = apply_filters( $this->config->product() . '_tm_sources', array() );
		$sources = is_array( $sources ) ? $sources : array();
		foreach ( $sources as $name => $source ) {
			if ( ! is_array( $source ) || ! isset( $source['fetch'] ) || ! is_callable( $source['fetch'] ) ) {
				unset( $sources[ $name ] );
			}
		}
		// A Pro plugin may hand over only its store settings; a source it adds itself wins.
		if ( ! isset( $sources['licensed'] ) ) {
			$store = StoreSource::from_filter( $this->config );
			if ( $store ) {
				$sources['licensed'] = array( 'fetch' => array( $store, 'fetch' ) );
			}
		}
		// A wporg item must never come from another host.
		$sources['wporg'] = array( 'fetch' => array( WporgSource::class, 'fetch' ) );
		return $sources;
	}

	/**
	 * Ask a source for the item's zip.
	 *
	 * @param array $item   Catalog item with type.
	 * @param array $source [ 'fetch' => callable ].
	 * @return string|WP_Error Local zip path.
	 */
	private function fetch( array $item, array $source ) {
		$path = call_user_func( $source['fetch'], $item, array( $this, 'download' ) );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		if ( ! is_string( $path ) || ! is_file( $path ) ) {
			return new WP_Error( 'tm_download_failed', "No file for {$item['slug']}.", array( 'status' => 0 ) );
		}
		// The signed catalog names the exact file; a swapped zip on the server is refused before it is unzipped.
		if ( ! empty( $item['sha256'] ) && ! Integrity::matches( $path, $item['sha256'] ) ) {
			wp_delete_file( $path );
			return new WP_Error( 'tm_file_changed', "The file for {$item['slug']} is not the one the catalog lists." );
		}
		return $path;
	}

	/**
	 * The item's zip from inside its bundle; the bundle is fetched and unzipped once per run.
	 *
	 * @param array $item   Catalog item with url and inner.
	 * @param array $source [ 'fetch' => callable ].
	 * @return string|WP_Error Local zip path, or tm_inner_missing.
	 */
	private function from_bundle( array $item, array $source ) {
		$url = $item['url'];
		if ( empty( $this->bundles[ $url ] ) || ! is_dir( $this->bundles[ $url ] ) ) {
			$zip = $this->fetch( $item, $source );
			if ( is_wp_error( $zip ) ) {
				return $zip;
			}
			if ( ! WP_Filesystem() ) {
				return new WP_Error( 'tm_filesystem', 'The site cannot write files directly.' );
			}
			$dir     = $this->folder . '/bundle-' . md5( $url );
			$problem = $this->zip_problem( $zip );
			if ( $problem ) {
				return $problem;
			}
			$unzipped = unzip_file( $zip, $dir );
			if ( is_wp_error( $unzipped ) ) {
				return $unzipped;
			}
			$this->bundles[ $url ] = $dir;
		}

		// Second check after the catalog's: the resolved file must stay inside the bundle folder.
		$dir  = realpath( $this->bundles[ $url ] );
		$path = realpath( $this->bundles[ $url ] . '/' . $item['inner'] );
		if ( ! $dir || ! $path || 0 !== strpos( $path, $dir . DIRECTORY_SEPARATOR ) || ! is_file( $path ) ) {
			return new WP_Error( 'tm_inner_missing', "{$item['inner']} is not in the download for {$item['slug']}." );
		}
		return $path;
	}

	/**
	 * Whether this zip may be unpacked: it must be readable and stay under the size and file limits.
	 * A zip can be tiny and unpack to gigabytes, and WordPress's fallback unzipper has no limit of its own, so a zip that cannot be measured is refused.
	 *
	 * @param string $zip Local zip path.
	 * @return WP_Error|null Null when fine; tm_bundle_too_big, or tm_zip_unreadable when it could not be measured.
	 */
	private function zip_problem( $zip ) {
		$archive = class_exists( 'ZipArchive' ) ? new \ZipArchive() : null;
		if ( ! $archive || true !== $archive->open( $zip ) ) {
			return new WP_Error( 'tm_zip_unreadable', 'The download could not be checked, so it was not installed.' );
		}
		$total = 0;
		$count = $archive->count();
		for ( $i = 0; $i < $count && $count <= self::MAX_UNZIPPED_FILES; $i++ ) {
			$stat   = $archive->statIndex( $i );
			$total += $stat ? (int) $stat['size'] : 0;
		}
		$archive->close();
		if ( $count > self::MAX_UNZIPPED_FILES || $total > self::MAX_UNZIPPED_BYTES ) {
			return new WP_Error( 'tm_bundle_too_big', 'The download would take more disk space than allowed.' );
		}
		return null;
	}

	/**
	 * Main file of an installed plugin, found by its folder (or single-file) name.
	 *
	 * @param string $slug Plugin slug.
	 * @return string|null e.g. elementor/elementor.php, or null when not installed.
	 */
	private function plugin_file( $slug ) {
		foreach ( array_keys( get_plugins() ) as $file ) {
			$folder = dirname( $file );
			if ( ( '.' === $folder ? basename( $file, '.php' ) : $folder ) === $slug ) {
				return $file;
			}
		}
		return null;
	}

	/**
	 * Activate a plugin unless it is active already, then check the site still loads.
	 *
	 * A clash often shows only on the next page load (code that runs on
	 * plugins_loaded), so activate_plugin()'s own check passes. Turned off
	 * silently: its deactivation code may be what fails.
	 *
	 * @param string $file Plugin main file.
	 * @param array  $item Catalog item, for its name in the error.
	 * @return true|WP_Error tm_plugin_breaks_site when the site stopped loading.
	 */
	private function activate( $file, array $item ) {
		if ( is_plugin_active( $file ) ) {
			return true;
		}
		$result = activate_plugin( $file );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $this->health && $this->health->broken() ) {
			deactivate_plugins( $file, true );
			$php_error = $this->health->php_error();
			$other     = $php_error ? Run::plugin_of( $php_error['declared_in'] ) : '';
			// The error can be in this plugin's own file; it does not clash with itself.
			if ( $other === Run::plugin_of( WP_PLUGIN_DIR . '/' . $file ) ) {
				$other = '';
			}
			return new WP_Error(
				'tm_plugin_breaks_site',
				'' !== $other ? Run::clash_message( $item['name'], $other ) : "Turning on {$item['name']} stopped the site from loading, so it was turned off again.",
				array(
					'plugin'       => $item['name'],
					'slug'         => $item['slug'],
					'clashes_with' => $other,
					'php_error'    => $php_error ? $php_error['message'] : '',
				)
			);
		}
		// A theme's companion plugin; the next design's switch turns it off again.
		if ( 'licensed' === $item['source'] ) {
			$companions = (array) get_option( FinishStep::COMPANIONS, array() );
			update_option( FinishStep::COMPANIONS, array_values( array_unique( array_merge( $companions, array( $file ) ) ) ), false );
		}
		return true;
	}

	/**
	 * Error for a zip that installed under another folder name than the catalog slug.
	 *
	 * @param array $item Catalog item.
	 * @return WP_Error
	 */
	private function slug_mismatch( array $item ) {
		return new WP_Error( 'tm_slug_mismatch', "The download for {$item['slug']} installed under another name." );
	}
}
