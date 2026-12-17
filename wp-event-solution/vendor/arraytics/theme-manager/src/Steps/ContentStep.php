<?php
/**
 * The content step of an import run.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager\Steps;

use Eventin\Vendor\Arraytics\ThemeManager\Run;
use Eventin\Vendor\Arraytics\ThemeManager\ThemeTypes;
use Exception;
use WP_Error;
use XMLReader;

/**
 * Imports the demo's main.xml, a time-boxed chunk per request, as drafts
 * labelled with the run (see ContentImporter). Safe to call again after a
 * crash: items this run already made are reused, half-saved ones made again.
 */
final class ContentStep {

	/**
	 * Run one chunk of the import.
	 *
	 * @param Run $run The run being imported.
	 * @return array|WP_Error Progress {done, total, current}; tm_type_missing,
	 *                        tm_import_item_failed, or the importer's own error.
	 * @throws Exception A real crash inside the import, passed on unchanged.
	 */
	public function __invoke( Run $run ) {
		$state = $run->state();
		$file  = $state['package']['files']['content'];
		$setup = $state['template']['setup'];
		$skip  = isset( $setup['skip_post_types'] ) ? $setup['skip_post_types'] : array();

		/**
		 * Let trusted plugin code register demo content types for this request.
		 *
		 * Runs for every content batch while the old theme is still active.
		 *
		 * @param string $theme_slug Target theme slug.
		 * @param Run    $run        Current import run.
		 */
		do_action( $run->config()->product() . '_tm_before_content', $state['theme']['slug'], $run );

		$total = self::check_types( $file, $skip );
		if ( is_wp_error( $total ) && 'tm_type_missing' === $total->get_error_code() ) {
			$total = self::stand_in_theme_types( $run, $total, $file, $skip );
		}
		if ( is_wp_error( $total ) ) {
			return $total;
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-importer.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/post.php';

		$importer = new ContentImporter( $run, $skip, $total );
		$result   = null;
		try {
			$result = $importer->import( $file );
		} catch ( Exception $e ) {
			// Only our own pause or item error; anything else is a real crash.
			if ( ! $importer->stopped() ) {
				throw $e;
			}
		} finally {
			$importer->detach();
		}

		$stopped = $importer->stopped();
		if ( is_wp_error( $stopped ) ) {
			return $stopped;
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 'pause' === $stopped ) {
			return array(
				'done'    => min( $importer->seen(), $total - 1 ),
				'total'   => $total,
				'current' => $run->state()['current'],
			);
		}

		// Remapping ran at the end of the import; keep its result.
		$run->save( array( 'content' => $importer->data() ) );
		do_action( $run->config()->product() . '_tm_remap', self::map( $run ), $run );
		return array(
			'done'    => $total,
			'total'   => $total,
			'current' => '',
		);
	}

	/**
	 * The run's ID map, for the steps after this one.
	 *
	 * @param Run $run The run.
	 * @return array post (source post ID to new ID), term (source term ID to new
	 *               ID), url (demo file URL to new URL).
	 */
	public static function map( Run $run ) {
		$state   = $run->state();
		$content = isset( $state['content'] ) ? $state['content'] : array();
		return array(
			'post' => isset( $content['mapping']['post'] ) ? $content['mapping']['post'] : array(),
			'term' => isset( $content['mapping']['term_id'] ) ? $content['mapping']['term_id'] : array(),
			'url'  => isset( $content['url_remap'] ) ? $content['url_remap'] : array(),
		);
	}

	/**
	 * When the new theme itself registers every missing type, stand in for
	 * them now and in each later request of the run (Run::stand_in_types()).
	 *
	 * @param Run      $run     The run.
	 * @param WP_Error $missing tm_type_missing from check_types().
	 * @param string   $file    Path to main.xml.
	 * @param string[] $skip    Post types never imported.
	 * @return int|WP_Error Number of items, or $missing unchanged.
	 */
	private static function stand_in_theme_types( Run $run, WP_Error $missing, $file, array $skip ) {
		$data       = $missing->get_error_data();
		$slug       = $run->state()['theme']['slug'];
		$post_types = ThemeTypes::declared( $slug, $data['post_types'] );
		$taxonomies = ThemeTypes::declared( $slug, $data['taxonomies'] );
		if ( count( $post_types ) < count( $data['post_types'] ) || count( $taxonomies ) < count( $data['taxonomies'] ) ) {
			return $missing;
		}
		ThemeTypes::stand_in( $post_types, $taxonomies );
		$run->save(
			array(
				'stand_ins' => array(
					'post_types' => $post_types,
					'taxonomies' => $taxonomies,
				),
			)
		);
		return self::check_types( $file, $skip );
	}

	/**
	 * Every post type and taxonomy main.xml uses must be registered, checked
	 * before anything is imported. A theme can register its own types (Exhibz
	 * does), and the importer would only log the items it drops.
	 *
	 * @param string   $file Path to main.xml.
	 * @param string[] $skip Post types never imported.
	 * @return int|WP_Error Number of items or all missing content types.
	 */
	private static function check_types( $file, array $skip ) {
		$reader     = new XMLReader();
		$total      = 0;
		$types      = array();
		$taxonomies = array();
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader and DOM property names.
		$more = $reader->open( $file, null, LIBXML_NONET ) && $reader->read();
		while ( $more ) {
			if ( XMLReader::ELEMENT !== $reader->nodeType ) {
				$more = $reader->read();
				continue;
			}
			if ( 'wp:term_taxonomy' === $reader->name ) {
				$taxonomies[] = $reader->readString();
			} elseif ( 'wp:category' === $reader->name ) {
				$taxonomies[] = 'category';
			} elseif ( 'wp:tag' === $reader->name ) {
				$taxonomies[] = 'post_tag';
			} elseif ( 'item' === $reader->name ) {
				++$total;
				$type    = '';
				$domains = array();
				$node    = $reader->expand();
				foreach ( $node ? $node->childNodes : array() as $child ) {
					if ( 'wp:post_type' === $child->nodeName ) {
						$type = $child->textContent;
					} elseif ( 'category' === $child->nodeName && $child->attributes->getNamedItem( 'domain' ) ) {
						$domains[] = $child->attributes->getNamedItem( 'domain' )->nodeValue;
					}
				}
				if ( ! in_array( $type, $skip, true ) ) {
					$types[]    = $type;
					$taxonomies = array_merge( $taxonomies, $domains );
				}
				$more = $reader->next();
				continue;
			}
			$more = $reader->read();
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$reader->close();

		$missing_types      = array();
		$missing_taxonomies = array();
		foreach ( array_unique( $types ) as $type ) {
			if ( ! post_type_exists( $type ) ) {
				$missing_types[] = $type;
			}
		}
		foreach ( array_unique( $taxonomies ) as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				$missing_taxonomies[] = $taxonomy;
			}
		}
		$missing = array_merge( $missing_types, $missing_taxonomies );
		if ( ! $missing ) {
			return $total;
		}
		return new WP_Error(
			'tm_type_missing',
			sprintf( 'The template needs content types or taxonomies that are not registered: %s.', implode( ', ', $missing ) ),
			array(
				'name'       => $missing[0],
				'post_types' => $missing_types,
				'taxonomies' => $missing_taxonomies,
			)
		);
	}
}
