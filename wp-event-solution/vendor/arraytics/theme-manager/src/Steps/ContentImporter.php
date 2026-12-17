<?php
/**
 * The copied WXR importer, made to label, pause and resume per run.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager\Steps;

use Eventin\Vendor\Arraytics\ThemeManager\Run;
use Eventin\Vendor\AwesomeMotive\WPContentImporter2\WPImporterLogger;
use Eventin\Vendor\AwesomeMotive\WPContentImporter2\WXRImporter;
use Exception;
use WP_Error;

/**
 * Imports main.xml as drafts labelled with the run. The `guid` marker
 * `{home_url, https}/?tm={product}:{run_id}:{source_id}` is saved by the row's own INSERT;
 * `_{product}_tm_run` meta comes last, so guid without it means half saved.
 * Needs wp-admin/includes/class-wp-importer.php loaded first (ContentStep does it).
 */
class ContentImporter extends WXRImporter {

	/**
	 * Largest demo image download, in bytes.
	 */
	const MAX_IMAGE_BYTES = 52428800;

	/**
	 * The run being imported.
	 *
	 * @var Run
	 */
	private $run;

	/**
	 * Product name used in labels and hooks.
	 *
	 * @var string
	 */
	private $product;

	/**
	 * Post types never imported.
	 *
	 * @var string[]
	 */
	private $skip;

	/**
	 * Number of items in main.xml.
	 *
	 * @var int
	 */
	private $total;

	/**
	 * Items reached in this request, for progress.
	 *
	 * @var int
	 */
	private $seen = 0;

	/**
	 * Items created in this request.
	 *
	 * @var int
	 */
	private $created = 0;

	/**
	 * Complete posts of this run, source ID to post ID.
	 *
	 * @var int[]
	 */
	private $own_posts = array();

	/**
	 * Terms of this run, "{taxonomy}:{source_id}" to term ID.
	 *
	 * @var int[]
	 */
	private $own_terms = array();

	/**
	 * Images the demo server would not give us, source ID to {id, name, reason}.
	 *
	 * @var array
	 */
	private $skipped = array();

	/**
	 * Why the import stopped early: 'pause', a WP_Error, or null.
	 *
	 * @var string|WP_Error|null
	 */
	private $stop;

	/**
	 * Whether the importer reached its own clean-up.
	 *
	 * @var bool
	 */
	private $ended = false;

	/**
	 * Set up the importer from the run's saved state and hook it in.
	 *
	 * @param Run      $run   The run being imported.
	 * @param string[] $skip  Post types never imported.
	 * @param int      $total Number of items in main.xml.
	 */
	public function __construct( Run $run, array $skip, $total ) {
		parent::__construct(
			array(
				'fetch_attachments'         => true,
				// The stock checks match by guid or slug across the whole site, so a
				// re-import would skip everything and a customer's term would be reused.
				'prefill_existing_posts'    => false,
				'prefill_existing_comments' => false,
				'prefill_existing_terms'    => false,
				'default_author'            => get_current_user_id(),
			)
		);
		$this->set_logger( new WPImporterLogger() );
		$this->run     = $run;
		$this->product = $run->config()->product();
		$this->skip    = $skip;
		$this->total   = (int) $total;

		$state = $run->state();
		if ( ! empty( $state['content'] ) ) {
			$this->mapping            = $state['content']['mapping'];
			$this->requires_remapping = $state['content']['requires_remapping'];
			$this->url_remap          = $state['content']['url_remap'];
			$this->featured_images    = $state['content']['featured_images'];
			$this->skipped            = isset( $state['content']['skipped'] ) ? $state['content']['skipped'] : array();
		}
		$user = wp_get_current_user();
		if ( $user->exists() ) {
			$this->mapping['user_slug'][ $user->user_login ] = $user->ID;
		}

		foreach ( $this->hooks() as $hook => $callback ) {
			add_filter( $hook, array( $this, $callback[0] ), 10, $callback[1] );
		}
	}

	/**
	 * Why the import stopped early.
	 *
	 * @return string|WP_Error|null 'pause' when out of time, the item's error, or null.
	 */
	public function stopped() {
		return $this->stop;
	}

	/**
	 * Items reached so far in this request.
	 *
	 * @return int
	 */
	public function seen() {
		return $this->seen;
	}

	/**
	 * The ID maps saved in run state after every item.
	 *
	 * @return array mapping, requires_remapping, url_remap, featured_images, skipped.
	 */
	public function data() {
		return array(
			'mapping'            => $this->mapping,
			'requires_remapping' => $this->requires_remapping,
			'url_remap'          => $this->url_remap,
			'featured_images'    => $this->featured_images,
			'skipped'            => $this->skipped,
		);
	}

	/**
	 * One slow demo image must not hold a request for the importer's default 60 s.
	 * A failed image is skipped and reported, so a short limit is safe.
	 *
	 * @param int $val Seconds core would use.
	 * @return int
	 */
	public function bump_request_timeout( $val ) {
		return 25;
	}

	/**
	 * Skip the importer's "has image links" flag. With it, the importer swaps
	 * image URLs in the content and saves it without slashes, which strips the
	 * backslash from block escapes (backslash-u003c becomes u003c). The link step
	 * swaps the same URLs safely.
	 *
	 * @param string $key Meta key from main.xml.
	 * @return string|false The key, or false to skip it.
	 */
	public function is_valid_meta_key( $key ) {
		if ( '_wxr_import_has_attachment_refs' === $key ) {
			return false;
		}
		return parent::is_valid_meta_key( $key );
	}

	/**
	 * Blank a saved value that would create a PHP object when the importer
	 * unserializes it (maybe_unserialize allows objects). Demo meta holds arrays
	 * and strings; an object there can only be an attack.
	 *
	 * @param array $meta_item key, value. Never returned empty: the importer would drop every meta of the post.
	 * @return array
	 */
	public static function no_objects_in_meta( $meta_item ) {
		if ( is_array( $meta_item ) && isset( $meta_item['value'] ) && self::holds_object( $meta_item['value'] ) ) {
			$meta_item['value'] = '';
		}
		return $meta_item;
	}

	/**
	 * Same for a comment's meta, which has no filter of its own.
	 *
	 * @param array $comment Comment with commentmeta.
	 * @return array
	 */
	public static function no_objects_in_comment( $comment ) {
		if ( is_array( $comment ) && ! empty( $comment['commentmeta'] ) && is_array( $comment['commentmeta'] ) ) {
			$comment['commentmeta'] = array_map( array( self::class, 'no_objects_in_meta' ), $comment['commentmeta'] );
		}
		return $comment;
	}

	/**
	 * Whether a serialized string contains an object at any depth.
	 *
	 * @param mixed $value Raw value from main.xml.
	 * @return bool
	 */
	public static function holds_object( $value ) {
		if ( ! is_string( $value ) || ! is_serialized( $value ) ) {
			return false;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- allowed_classes false: no object is ever created.
		$data = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken value is not an object.
		$found = false;
		$walk  = function ( $item ) use ( &$walk, &$found ) {
			if ( is_object( $item ) ) {
				$found = true;
			} elseif ( is_array( $item ) ) {
				array_walk( $item, $walk );
			}
		};
		$walk( $data );
		return $found;
	}

	/**
	 * Demo images: only public addresses, a size cap, and no site URL in the
	 * User-Agent. The stock importer fetches any URL main.xml names.
	 *
	 * Downloaded first and then handed to wp_handle_sideload(), like a media
	 * upload. The stock importer creates an empty file and fills it later, so
	 * upload checks (GutenKit's SVG cleaner) saw nothing and refused the file.
	 *
	 * @param string $url  Image URL from main.xml.
	 * @param array  $post Attachment details.
	 * @return array|WP_Error file, url, type.
	 */
	protected function fetch_remote_file( $url, $post ) {
		$product = $this->product;
		$safe    = function ( $args ) use ( $product ) {
			$args['reject_unsafe_urls']  = true;
			$args['limit_response_size'] = self::MAX_IMAGE_BYTES;
			$args['user-agent']          = $product . '-site-templates';
			return $args;
		};
		// A local test catalog serves images from 127.0.0.1, which the safe check refuses.
		if ( ! $this->run->config()->dev_mode() ) {
			add_filter( 'http_request_args', $safe );
		}
		if ( ! function_exists( 'wp_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp      = wp_tempnam( $url );
		$response = wp_remote_get(
			$url,
			array(
				'stream'   => true,
				'filename' => $tmp,
			)
		);
		remove_filter( 'http_request_args', $safe );

		$code  = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$size  = file_exists( $tmp ) ? (int) filesize( $tmp ) : 0;
		$error = null;
		if ( is_wp_error( $response ) ) {
			$error = $response;
		} elseif ( 200 !== $code ) {
			$error = new WP_Error( 'import_file_error', sprintf( 'Remote server returned %1$d %2$s for %3$s', $code, get_status_header_desc( $code ), $url ) );
		} elseif ( 0 === $size ) {
			$error = new WP_Error( 'import_file_error', 'Zero size file downloaded' );
		} elseif ( $size > (int) $this->max_attachment_size() ) {
			$error = new WP_Error( 'import_file_error', sprintf( 'Remote file is too large, limit is %s', size_format( $this->max_attachment_size() ) ) );
		}
		if ( $error ) {
			wp_delete_file( $tmp );
			return $error;
		}

		$file   = array(
			'name'     => basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ),
			'tmp_name' => $tmp,
		);
		$upload = wp_handle_sideload( $file, array( 'test_form' => false ), $post['upload_date'] );
		if ( ! empty( $upload['error'] ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'upload_dir_error', $upload['error'] );
		}
		return $upload;
	}

	/**
	 * Largest demo image, unless a site sets import_attachment_size_limit itself.
	 *
	 * @return int Bytes.
	 */
	protected function max_attachment_size() {
		$limit = (int) parent::max_attachment_size();
		return $limit > 0 ? $limit : self::MAX_IMAGE_BYTES;
	}

	/**
	 * Remove every hook this import added and undo core's import mode.
	 *
	 * @return void
	 */
	public function detach() {
		foreach ( $this->hooks() as $hook => $callback ) {
			remove_filter( $hook, array( $this, $callback[0] ), 10 );
		}
		remove_filter( 'import_post_meta_key', array( $this, 'is_valid_meta_key' ) );
		remove_filter( 'http_request_timeout', array( $this, 'bump_request_timeout' ) );
		// A pause or crash skips the importer's import_end(), which turns these back on.
		if ( ! $this->ended ) {
			wp_suspend_cache_invalidation( false );
			wp_defer_term_counting( false );
			wp_defer_comment_counting( false );
			wp_cache_flush();
		}
	}

	/**
	 * Hook name to [ method, accepted args ].
	 *
	 * @return array
	 */
	private function hooks() {
		return array(
			'wxr_importer.pre_process.user'     => array( 'skip_user', 1 ),
			'wxr_importer.pre_process.post'     => array( 'before_post', 1 ),
			'wp_import_post_data_processed'     => array( 'mark_post', 2 ),
			'wxr_importer.processed.post'       => array( 'label_post', 2 ),
			'wxr_importer.process_failed.post'  => array( 'post_failed', 2 ),
			'wxr_importer.pre_process.term'     => array( 'before_term', 1 ),
			'wp_import_insert_term'             => array( 'label_term', 2 ),
			'wxr_importer.processed.term'       => array( 'term_done', 2 ),
			'wxr_importer.process_failed.term'  => array( 'term_failed', 2 ),
			'wxr_importer.pre_process.post_meta' => array( 'no_objects_in_meta', 1 ),
			'wxr_importer.pre_process.term_meta' => array( 'no_objects_in_meta', 1 ),
			'wxr_importer.pre_process.comment'  => array( 'no_objects_in_comment', 1 ),
		);
	}

	/**
	 * Find this run's items before the import starts, and remove half-saved posts.
	 *
	 * @param string $file Path to main.xml.
	 * @return void|WP_Error
	 */
	protected function import_start( $file ) {
		global $wpdb;
		// The guid column has no index: one scan per request, not one per item.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.guid, m.meta_value AS run_id FROM $wpdb->posts p
				LEFT JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key = %s
				WHERE p.guid LIKE %s",
				$this->meta_key( 'run' ),
				$wpdb->esc_like( $this->marker( '' ) ) . '%'
			)
		);
		foreach ( $rows as $row ) {
			$source = substr( $row->guid, strlen( $this->marker( '' ) ) );
			if ( ! ctype_digit( $source ) ) {
				continue;
			}
			// Saved by a crashed request without its meta and terms: make it again.
			if ( $row->run_id !== $this->run->id() ) {
				$this->delete_half_saved( (int) $row->ID );
				continue;
			}
			$this->own_posts[ (int) $source ] = (int) $row->ID;
		}

		$terms = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, tt.taxonomy, s.meta_value AS source FROM $wpdb->termmeta r
				JOIN $wpdb->termmeta s ON s.term_id = r.term_id AND s.meta_key = %s
				JOIN $wpdb->term_taxonomy tt ON tt.term_id = r.term_id
				WHERE r.meta_key = %s AND r.meta_value = %s",
				$this->meta_key( 'source' ),
				$this->meta_key( 'run' ),
				$this->run->id()
			)
		);
		foreach ( $terms as $term ) {
			$this->own_terms[ $term->taxonomy . ':' . $term->source ] = (int) $term->term_id;
		}

		return parent::import_start( $file );
	}

	/**
	 * Delete a post a crash left half saved, without core's clean-up in other posts.
	 * That clean-up removes featured images and menu items pointing at this ID, and
	 * our own posts may still hold a demo ID (not remapped yet) that equals it.
	 *
	 * @param int $post_id Half-saved post of this run.
	 * @return void
	 */
	private function delete_half_saved( $post_id ) {
		$keep_links = function ( $check, $object_id, $meta_key, $meta_value, $delete_all ) {
			return $delete_all ? false : $check;
		};
		add_filter( 'delete_post_metadata', $keep_links, 10, 5 );
		$menu_hook = remove_action( 'delete_post', '_wp_delete_post_menu_item' );
		wp_delete_post( $post_id, true );
		remove_filter( 'delete_post_metadata', $keep_links, 10 );
		if ( $menu_hook ) {
			add_action( 'delete_post', '_wp_delete_post_menu_item' );
		}
	}

	/**
	 * Remember that the importer turned core's import mode off itself.
	 *
	 * @return void
	 */
	protected function import_end() {
		parent::import_end();
		$this->ended = true;
	}

	/**
	 * A post "exists" only when this run made it. Its map entries may be
	 * missing when a crash came before the run state was saved, so rebuild them.
	 *
	 * @param array $data Post data from main.xml.
	 * @return int|false
	 */
	protected function post_exists( $data ) {
		$source = (int) $data['post_id'];
		if ( ! isset( $this->own_posts[ $source ] ) ) {
			return false;
		}
		$post_id                                     = $this->own_posts[ $source ];
		$this->mapping['post'][ $source ]            = $post_id;
		$this->requires_remapping['post'][ $post_id ] = true;
		$thumbnail                                   = get_post_meta( $post_id, '_thumbnail_id', true );
		if ( $thumbnail ) {
			$this->featured_images[ $post_id ] = (int) $thumbnail;
		}
		if ( 'attachment' === $data['post_type'] ) {
			// Same keys process_attachment() would have added.
			$remote = ! empty( $data['attachment_url'] ) ? $data['attachment_url'] : $data['guid'];
			if ( preg_match( '|^/[\w\W]+$|', $remote ) ) {
				$remote = rtrim( $this->base_url, '/' ) . $remote;
			}
			$this->url_remap[ $remote ] = wp_get_attachment_url( $post_id );
			if ( 0 === strpos( $remote, 'https://' ) ) {
				$this->url_remap[ 'http' . substr( $remote, 5 ) ] = $this->url_remap[ $remote ];
			}
		}
		$this->save( $data['post_title'] );
		return $post_id;
	}

	/**
	 * A term "exists" only when this run made it, never a customer's term with the same slug.
	 *
	 * @param array $data Term data from main.xml.
	 * @return int|false
	 */
	protected function term_exists( $data ) {
		$key = $data['taxonomy'] . ':' . (int) $data['id'];
		return isset( $this->own_terms[ $key ] ) ? $this->own_terms[ $key ] : false;
	}

	/**
	 * Never create users: demo posts belong to the current user.
	 *
	 * @return array Empty, which skips the user.
	 */
	public function skip_user() {
		return array();
	}

	/**
	 * Pause when out of time, skip unwanted items, and import the rest as drafts.
	 *
	 * @param array $data Post data from main.xml.
	 * @return array Empty to skip.
	 * @throws Exception To pause; the step catches it.
	 */
	public function before_post( $data ) {
		// At least one new item per request, so a tiny time budget still moves on.
		if ( $this->created > 0 && ! $this->run->time_left() ) {
			$this->stop = 'pause';
			throw new Exception( 'Paused until the next request.' );
		}
		++$this->seen;
		if ( empty( $data ) || in_array( $data['post_type'], $this->skip, true ) ) {
			return array();
		}
		if ( ! apply_filters( $this->product . '_tm_import_item', true, $data, $this->run ) ) {
			return array();
		}
		$data['post_author'] = wp_get_current_user()->user_login;
		// Nothing shows on the live site before the theme switch; the publish step restores this.
		if ( 'attachment' !== $data['post_type'] ) {
			$data['tm_status']   = $data['post_status'];
			$data['post_status'] = 'draft';
		}
		return $data;
	}

	/**
	 * Put the run marker in the post's guid, saved in the same row INSERT.
	 *
	 * @param array $postdata Data for wp_insert_post().
	 * @param array $data     Post data from main.xml.
	 * @return array
	 */
	public function mark_post( $postdata, $data ) {
		$postdata['guid'] = $this->marker( (int) $data['post_id'] );
		return $postdata;
	}

	/**
	 * Label a finished post, then save progress.
	 *
	 * @param int   $post_id New post ID.
	 * @param array $data    Post data from main.xml.
	 * @return void
	 */
	public function label_post( $post_id, $data ) {
		if ( isset( $data['tm_status'] ) ) {
			update_post_meta( $post_id, $this->meta_key( 'status' ), $data['tm_status'] );
		}
		update_post_meta( $post_id, $this->meta_key( 'source' ), (int) $data['post_id'] );
		// Written last: resume treats a post without it as half saved.
		update_post_meta( $post_id, $this->meta_key( 'run' ), $this->run->id() );
		$this->own_posts[ (int) $data['post_id'] ] = (int) $post_id;
		++$this->created;
		$this->save( $data['post_title'] );
	}

	/**
	 * Stop the import on an item the importer could not create. An image is the
	 * exception: it is skipped and listed, so one dead link does not end the import.
	 *
	 * @param WP_Error $error The importer's error.
	 * @param array    $data  Post data from main.xml.
	 * @return void
	 * @throws Exception Always; the step returns the error.
	 */
	public function post_failed( $error, $data ) {
		if ( 'attachment' === $data['post_type'] ) {
			// A broken image link on the demo server is common and the site works without it.
			$this->skipped[ (int) $data['post_id'] ] = array(
				'id'     => (int) $data['post_id'],
				'name'   => (string) $data['post_title'],
				'reason' => $error->get_error_message(),
			);
			$this->save( $data['post_title'] );
			return;
		}
		$this->fail( $error, $data['post_title'], (int) $data['post_id'] );
	}

	/**
	 * Give a new term its own slug when the slug is taken: core refuses a second
	 * term with the same name and slug, and the stock importer would reuse it.
	 *
	 * @param array $data Term data from main.xml.
	 * @return array
	 */
	public function before_term( $data ) {
		if ( empty( $data ) || false !== $this->term_exists( $data ) || ! get_term_by( 'slug', $data['slug'], $data['taxonomy'] ) ) {
			return $data;
		}
		$data['tm_source_slug'] = $data['slug'];
		$data['slug']           = wp_unique_term_slug(
			$data['slug'],
			(object) array(
				'taxonomy' => $data['taxonomy'],
				'parent'   => 0,
			)
		);
		return $data;
	}

	/**
	 * Label a new term with the run and its source ID.
	 *
	 * @param int   $term_id New term ID.
	 * @param array $data    Term data from main.xml.
	 * @return void
	 */
	public function label_term( $term_id, $data ) {
		update_term_meta( $term_id, $this->meta_key( 'source' ), (int) $data['id'] );
		update_term_meta( $term_id, $this->meta_key( 'run' ), $this->run->id() );
		$this->own_terms[ $data['taxonomy'] . ':' . (int) $data['id'] ] = (int) $term_id;
	}

	/**
	 * Map a renamed term's demo slug too, since posts name terms by slug; then save progress.
	 *
	 * @param int   $term_id New term ID.
	 * @param array $data    Term data from main.xml.
	 * @return void
	 */
	public function term_done( $term_id, $data ) {
		if ( isset( $data['tm_source_slug'] ) ) {
			$this->mapping['term'][ sha1( $data['taxonomy'] . ':' . $data['tm_source_slug'] ) ] = $term_id;
			$this->mapping['term_slug'][ $data['tm_source_slug'] ]                            = $term_id;
		}
		$this->save( $data['name'] );
	}

	/**
	 * Stop the import on a term the importer could not create.
	 *
	 * @param WP_Error $error The importer's error.
	 * @param array    $data  Term data from main.xml.
	 * @return void
	 * @throws Exception Always; the step returns the error.
	 */
	public function term_failed( $error, $data ) {
		$this->fail( $error, $data['name'], (int) $data['id'] );
	}

	/**
	 * Keep the item's error for the step and stop the importer, which would only log it.
	 *
	 * @param WP_Error $error     The importer's error.
	 * @param string   $name      Item title.
	 * @param int      $source_id Item ID in main.xml.
	 * @return void
	 * @throws Exception Always.
	 */
	private function fail( $error, $name, $source_id ) {
		$this->stop = new WP_Error(
			'tm_import_item_failed',
			sprintf( 'Could not import "%s": %s', $name, $error->get_error_message() ),
			array(
				'source_id' => $source_id,
				'code'      => $error->get_error_code(),
			)
		);
		throw new Exception( 'Import item failed.' );
	}

	/**
	 * Save the maps and progress in run state.
	 *
	 * @param string $current Name of the last item.
	 * @return void
	 */
	private function save( $current ) {
		$this->run->save(
			array(
				'content' => $this->data(),
				'done'    => min( $this->seen, $this->total ),
				'total'   => $this->total,
				'current' => (string) $current,
			)
		);
	}

	/**
	 * The guid marker of a source item.
	 *
	 * @param int|string $source_id Item ID in main.xml; '' for the run's prefix.
	 * @return string
	 */
	private function marker( $source_id ) {
		// Fixed https, like Cleanup::marker(): the request's scheme must not change the label.
		return home_url( '/?tm=' . $this->product . ':' . $this->run->id() . ':' . $source_id, 'https' );
	}

	/**
	 * Name of a label meta key.
	 *
	 * @param string $name run, source or status.
	 * @return string
	 */
	private function meta_key( $name ) {
		return '_' . $this->product . '_tm_' . $name;
	}
}
