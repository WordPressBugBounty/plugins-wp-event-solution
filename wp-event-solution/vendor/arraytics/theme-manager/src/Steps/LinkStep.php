<?php
/**
 * The link fixing step of an import run.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager\Steps;

use Eventin\Vendor\Arraytics\ThemeManager\Builders\Elementor;
use Eventin\Vendor\Arraytics\ThemeManager\Run;
use WP_Error;
use XMLReader;

/**
 * Points demo links at this site in the posts this run created, never in a
 * customer's post. Runs after `publish`, so permalinks are final. Serialized
 * and JSON data is decoded, fixed string by string and saved again; text
 * replace would break it. The guid is never touched.
 */
final class LinkStep {

	/**
	 * Fix the next posts of the run.
	 *
	 * @param Run $run The run being imported.
	 * @return array|WP_Error Progress {done, total, current}; tm_links_no_content.
	 */
	public function __invoke( Run $run ) {
		$pairs = self::pairs( $run );
		if ( is_wp_error( $pairs ) ) {
			return $pairs;
		}
		$demo    = isset( $run->state()['template']['setup']['demo_url'] ) ? untrailingslashit( $run->state()['template']['setup']['demo_url'] ) : '';
		$replace = function ( $text ) use ( $pairs, $demo ) {
			// A bare "https://demo.site" has no slash for the address pair to match.
			return '' !== $demo && $text === $demo ? home_url() : strtr( $text, $pairs );
		};

		$posts     = self::posts( $run );
		$post_map  = ContentStep::map( $run )['post'];
		$menus     = self::renamed_menus( $run );
		$state     = $run->state();
		$done      = (int) $state['done'];
		$total     = count( $posts );
		$elementor = ! empty( $state['links_elementor'] );
		$current   = '';
		while ( $done < $total ) {
			$current   = get_the_title( $posts[ $done ] );
			$elementor = self::fix_post( $posts[ $done ], $replace, $run->config()->product(), $post_map, $menus ) || $elementor;
			self::fix_menu_parent( $posts[ $done ], $post_map, $run->config()->product() );
			++$done;
			$saved = $run->save(
				array(
					'done'            => $done,
					'total'           => $total,
					'current'         => $current,
					'links_elementor' => $elementor,
				)
			);
			if ( ! $saved || ! $run->time_left() ) {
				break;
			}
		}
		if ( $done >= $total && $elementor ) {
			Elementor::clear_cache();
		}
		return array(
			'done'    => $done,
			'total'   => $total,
			'current' => $current,
		);
	}

	/**
	 * Point a menu item at its parent's new ID. The importer fixes the page a
	 * menu item links to, but not its parent: when the demo's parent ID was
	 * already taken here, the children kept the old ID and the dropdown broke.
	 *
	 * @param int    $post_id  Post of this run.
	 * @param array  $post_map Demo post ID to new ID.
	 * @param string $product  Host product, for the label key.
	 * @return void
	 */
	private static function fix_menu_parent( $post_id, array $post_map, $product ) {
		if ( 'nav_menu_item' !== get_post_type( $post_id ) ) {
			return;
		}
		// The label stops a resumed step from mapping an already fixed ID a second time.
		$label  = '_' . $product . '_tm_parent_fixed';
		$parent = (int) get_post_meta( $post_id, '_menu_item_menu_item_parent', true );
		if ( $parent <= 0 || get_post_meta( $post_id, $label, true ) || ! isset( $post_map[ $parent ] ) ) {
			return;
		}
		update_post_meta( $post_id, '_menu_item_menu_item_parent', (int) $post_map[ $parent ] );
		update_post_meta( $post_id, $label, 1 );
	}

	/**
	 * Old text to new text, plain and in the `\/` form JSON inside content uses.
	 * strtr() tries the longest key first and never touches a replaced part
	 * again, so an exact page address wins over the bare demo address.
	 *
	 * @param Run $run The run.
	 * @return array|WP_Error tm_links_no_content when main.xml is gone.
	 */
	private static function pairs( Run $run ) {
		$state = $run->state();
		$map   = ContentStep::map( $run );
		$demo  = isset( $state['template']['setup']['demo_url'] ) ? trailingslashit( $state['template']['setup']['demo_url'] ) : '';
		$links = self::links( $state['package']['files']['content'] );
		if ( is_wp_error( $links ) ) {
			return $links;
		}

		$pairs = $map['url'];
		foreach ( $links as $source_id => $link ) {
			// The demo's front page lives at the bare address, which the last rule maps.
			if ( ! isset( $map['post'][ $source_id ] ) || trailingslashit( $link ) === $demo ) {
				continue;
			}
			$permalink = get_permalink( $map['post'][ $source_id ] );
			if ( $permalink ) {
				$pairs[ $link ] = $permalink;
			}
		}
		if ( '' !== $demo ) {
			$pairs[ $demo ] = home_url( '/' );
		}
		// A slider whose alias was taken here got a number added; the demo's shortcodes still name the old one.
		foreach ( isset( $state['sliders'] ) ? $state['sliders'] : array() as $slider ) {
			if ( '' !== $slider['from'] && $slider['from'] !== $slider['to'] ) {
				foreach ( array( '"', "'" ) as $quote ) {
					$pairs[ 'alias=' . $quote . $slider['from'] . $quote ] = 'alias=' . $quote . $slider['to'] . $quote;
				}
			}
		}

		foreach ( $pairs as $old => $new ) {
			$pairs[ str_replace( '/', '\/', $old ) ] = str_replace( '/', '\/', $new );
		}
		// strtr() returns false for an empty key on PHP 7.
		unset( $pairs[''] );
		return $pairs;
	}

	/**
	 * Demo menus saved here under another slug, because a menu of that slug
	 * was already on the site (a customer's "Main Menu", or the last import's).
	 *
	 * @param Run $run The run.
	 * @return array Demo slug to the slug here; only the ones that changed.
	 */
	private static function renamed_menus( Run $run ) {
		$terms   = ContentStep::map( $run )['term'];
		$renamed = array();
		$reader  = new XMLReader();
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader and DOM property names.
		$more = $reader->open( $run->state()['package']['files']['content'], null, LIBXML_NONET ) && $reader->read();
		while ( $more ) {
			if ( XMLReader::ELEMENT !== $reader->nodeType || 'wp:term' !== $reader->name ) {
				$more = $reader->read();
				continue;
			}
			$fields = array();
			$node   = $reader->expand();
			foreach ( $node ? $node->childNodes : array() as $child ) {
				$fields[ $child->nodeName ] = $child->textContent;
			}
			if ( isset( $fields['wp:term_taxonomy'], $fields['wp:term_id'], $fields['wp:term_slug'], $terms[ (int) $fields['wp:term_id'] ] ) && 'nav_menu' === $fields['wp:term_taxonomy'] ) {
				$term = get_term( (int) $terms[ (int) $fields['wp:term_id'] ], 'nav_menu' );
				if ( $term instanceof \WP_Term && $term->slug !== $fields['wp:term_slug'] ) {
					$renamed[ $fields['wp:term_slug'] ] = $term->slug;
				}
			}
			$more = $reader->next();
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$reader->close();
		return $renamed;
	}

	/**
	 * Each item's old address from main.xml. Menu items are left out: their
	 * `<link>` is a `?p=` address nobody links to.
	 *
	 * @param string $file Path to main.xml.
	 * @return array|WP_Error Source post ID to `<link>`; tm_links_no_content.
	 */
	private static function links( $file ) {
		$reader = new XMLReader();
		if ( ! is_readable( $file ) || ! $reader->open( $file, null, LIBXML_NONET ) ) {
			return new WP_Error( 'tm_links_no_content', 'The demo content file is gone, so its links cannot be fixed. Please start the import again.' );
		}
		$links = array();
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader and DOM property names.
		$more = $reader->read();
		while ( $more ) {
			if ( XMLReader::ELEMENT !== $reader->nodeType || 'item' !== $reader->name ) {
				$more = $reader->read();
				continue;
			}
			$item = array();
			$node = $reader->expand();
			foreach ( $node ? $node->childNodes : array() as $child ) {
				if ( in_array( $child->nodeName, array( 'link', 'wp:post_id', 'wp:post_type' ), true ) ) {
					$item[ $child->nodeName ] = trim( $child->textContent );
				}
			}
			if ( ! empty( $item['link'] ) && isset( $item['wp:post_id'], $item['wp:post_type'] ) && 'nav_menu_item' !== $item['wp:post_type'] ) {
				$links[ (int) $item['wp:post_id'] ] = $item['link'];
			}
			$more = $reader->next();
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$reader->close();
		return $links;
	}

	/**
	 * IDs of the posts this run created, found by the guid marker only this run can carry.
	 *
	 * @param Run $run The run.
	 * @return int[] In ID order, so a resumed step continues at the same place.
	 */
	public static function posts( Run $run ) {
		global $wpdb;
		$marker = home_url( '/?tm=' . $run->config()->product() . ':' . $run->id() . ':', 'https' );
		$ids    = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE guid LIKE %s ORDER BY ID", $wpdb->esc_like( $marker ) . '%' ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * Fix one post's content and meta. Writes only what changed.
	 *
	 * @param int      $post_id Post of this run.
	 * @param callable $replace Fixes one string.
	 * @param string   $product Host product, for the label keys to skip.
	 * @param int[]    $post_map Source post ID to the new post ID.
	 * @param string[] $menus    Demo menu slug to the slug here.
	 * @return bool Whether the post has Elementor data.
	 */
	private static function fix_post( $post_id, callable $replace, $product, array $post_map, array $menus = array() ) {
		global $wpdb;
		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		$fixed   = call_user_func( $replace, $content );
		if ( $fixed !== $content ) {
			// Straight to the row: wp_update_post() would run kses on demo markup and make a revision.
			$wpdb->update( $wpdb->posts, array( 'post_content' => $fixed ), array( 'ID' => $post_id ) );
			clean_post_cache( $post_id );
		}

		$elementor = false;
		$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_key, meta_value FROM $wpdb->postmeta WHERE post_id = %d", $post_id ) );
		foreach ( $rows as $row ) {
			if ( 0 === strpos( $row->meta_key, '_' . $product . '_tm_' ) ) {
				continue;
			}
			$is_data   = Elementor::DATA === $row->meta_key;
			$elementor = $elementor || $is_data;
			// Image IDs and menu slugs are mapped once: a new one can equal another demo one, so a second pass would pick the wrong item.
			$label = '_' . $product . '_tm_media_fixed';
			$once  = $is_data && ! get_post_meta( $post_id, $label, true );
			$value = self::fix_value( $row->meta_value, $replace, $once ? $post_map : array(), $once ? $menus : array() );
			if ( null !== $value ) {
				update_metadata_by_mid( 'post', (int) $row->meta_id, $value );
			}
			if ( $is_data ) {
				update_post_meta( $post_id, $label, 1 );
			}
		}
		return $elementor;
	}

	/**
	 * Fixed form of a stored meta value.
	 *
	 * @param string   $raw     Value as stored.
	 * @param callable $replace Fixes one string.
	 * @param int[]    $post_map Source post ID to new ID, to fix image IDs; empty leaves them.
	 * @param string[] $menus    Demo menu slug to the slug here, for menu widgets; empty leaves them.
	 * @return mixed|null Value to save (update_metadata_by_mid() serializes arrays), or null when unchanged.
	 */
	private static function fix_value( $raw, callable $replace, array $post_map = array(), array $menus = array() ) {
		if ( is_serialized( $raw ) ) {
			// Objects stay as they are: a class the site lacks comes back incomplete and serializes back unchanged.
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- allowed_classes false: no object is ever created.
			$value = unserialize( $raw, array( 'allowed_classes' => false ) );
			return is_array( $value ) && self::walk( $value, $replace ) ? $value : null;
		}
		$json = in_array( substr( ltrim( $raw ), 0, 1 ), array( '[', '{' ), true ) ? json_decode( $raw, true ) : null;
		if ( is_array( $json ) ) {
			$changed = self::walk( $json, $replace );
			$changed = self::fix_image_ids( $json, $post_map ) || $changed;
			$changed = self::fix_menu_slugs( $json, $menus ) || $changed;
			return $changed ? wp_json_encode( $json ) : null;
		}
		$fixed = call_user_func( $replace, $raw );
		return $fixed !== $raw ? $fixed : null;
	}

	/**
	 * Point Elementor image controls at the imported image. A control holds the
	 * demo's `id` beside its `url`; the id is a number from the demo site, so on
	 * this site it may be another post, such as a font entry. The url is set from
	 * the imported image too, so the page does not load it from the demo server.
	 *
	 * @param array $data     Decoded Elementor data, changed in place.
	 * @param int[] $post_map Source post ID to the new post ID.
	 * @return bool Whether any ID changed.
	 */
	private static function fix_image_ids( array &$data, array $post_map ) {
		if ( ! $post_map ) {
			return false;
		}
		$changed = false;
		// Only an object with both a url and an id is an image control; Elementor's own element ids have no url beside them.
		if ( isset( $data['url'], $data['id'] ) && is_string( $data['url'] ) && is_numeric( $data['id'] ) ) {
			$source = (int) $data['id'];
			if ( isset( $post_map[ $source ] ) && 'attachment' === get_post_type( $post_map[ $source ] ) ) {
				$data['id'] = is_int( $data['id'] ) ? (int) $post_map[ $source ] : (string) $post_map[ $source ];
				// The control may hold the author's own host, which the demo address rule does not match.
				$url = wp_get_attachment_url( (int) $post_map[ $source ] );
				if ( $url ) {
					$data['url'] = $url;
				}
				$changed = true;
			}
		}
		foreach ( $data as &$child ) {
			if ( is_array( $child ) ) {
				$changed = self::fix_image_ids( $child, $post_map ) || $changed;
			}
		}
		return $changed;
	}

	/**
	 * Point menu widgets (ElementsKit's elementskit_nav_menu, Elementor Pro's
	 * menu) at the demo menu's slug here. A setting counts when its key says
	 * "menu" and its value is exactly a renamed demo slug.
	 *
	 * @param array    $data  Decoded Elementor data, changed in place.
	 * @param string[] $menus Demo slug to the slug here.
	 * @return bool Whether any setting changed.
	 */
	private static function fix_menu_slugs( array &$data, array $menus ) {
		if ( ! $menus ) {
			return false;
		}
		$changed = false;
		foreach ( $data as $key => &$value ) {
			if ( is_array( $value ) ) {
				$changed = self::fix_menu_slugs( $value, $menus ) || $changed;
			} elseif ( is_string( $value ) && isset( $menus[ $value ] ) && false !== stripos( (string) $key, 'menu' ) ) {
				$value   = $menus[ $value ];
				$changed = true;
			}
		}
		return $changed;
	}

	/**
	 * Fix every string inside an array.
	 *
	 * @param array    $data    Decoded data, changed in place.
	 * @param callable $replace Fixes one string.
	 * @return bool Whether any string changed.
	 */
	private static function walk( array &$data, callable $replace ) {
		$changed = false;
		array_walk_recursive(
			$data,
			function ( &$value ) use ( $replace, &$changed ) {
				if ( is_string( $value ) ) {
					$fixed   = call_user_func( $replace, $value );
					$changed = $changed || $fixed !== $value;
					$value   = $fixed;
				}
			}
		);
		return $changed;
	}
}
