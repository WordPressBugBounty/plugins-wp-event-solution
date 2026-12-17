<?php
/**
 * Removing what an import run made.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

use Eventin\Vendor\Arraytics\ThemeManager\Steps\FinishStep;
use WP_Error;
use WP_Post;
use WP_Term;

/**
 * Re-import, "Remove demo content" and "Clean up" after a failed import.
 *
 * Finds items only by the run's labels, so a customer's own item is never a
 * candidate. A labelled item is still left alone when the customer edited it,
 * the host keeps it (`{product}_tm_keep_item`) or the site uses it; those
 * are listed in the result for the page.
 */
final class Cleanup {

	/**
	 * Post types "Remove demo content" deletes; designed pages stay.
	 */
	const DEMO_CONTENT_TYPES = array( 'post', 'product' );

	/**
	 * Left in place on re-import: a customer may have reused an image, and a menu cannot be trashed.
	 */
	const RETIRE_SKIP = array( 'attachment', 'nav_menu_item' );

	/**
	 * Elementor answers a trash or delete of a kit with wp_die(), which would end the whole request.
	 * The demo's kit stays in the library, unused unless the customer picks it.
	 *
	 * @param WP_Post $post A labelled post.
	 * @return bool
	 */
	private static function is_kit( WP_Post $post ) {
		return 'kit' === get_post_meta( $post->ID, '_elementor_template_type', true );
	}

	/**
	 * Options that point at one post; deleting it would change the live site.
	 */
	const SITE_POSTS = array( 'page_on_front', 'page_for_posts', 'elementor_active_kit' );

	/**
	 * After a new run finished: move the site's previous design, the last
	 * finished run of any product, to the Trash, or to hidden drafts when Trash
	 * is off (wp_trash_post() would delete them, post.php:4084-4087). Images
	 * and menus stay.
	 *
	 * @param Run $run The run that just finished; it still holds the lock.
	 * @return array removed (count), kept (items left alone, for the page).
	 */
	public static function retire_previous( Run $run ) {
		$state  = $run->state();
		$result = array(
			'removed' => 0,
			'kept'    => array(),
			'failed'  => array(),
		);
		if ( empty( $state['previous']['run_id'] ) ) {
			return $result;
		}
		/**
		 * Whether a re-import may use the Trash. False keeps the old demo as drafts.
		 *
		 * @param bool $use_trash Default true.
		 * @param Run  $run       The run that just finished.
		 */
		$trash   = EMPTY_TRASH_DAYS && apply_filters( $run->config()->product() . '_tm_use_trash', true, $run );
		$since   = (int) $state['previous']['finished_at'];
		$product = isset( $state['previous']['product'] ) ? $state['previous']['product'] : $run->config()->product();
		// Another product's keep rules (its booked events, say) only answer while its plugin is on.
		if ( $product !== $run->config()->product() && ! has_filter( $product . '_tm_keep_item' ) ) {
			return $result;
		}

		foreach ( self::posts( $product, $state['previous']['run_id'] ) as $post ) {
			if ( in_array( $post->post_type, self::RETIRE_SKIP, true ) || self::is_kit( $post ) || 'trash' === $post->post_status || ( ! $trash && 'draft' === $post->post_status ) ) {
				continue;
			}
			$reason = self::keep_reason( $post, $since, $run, false, $product );
			if ( $reason ) {
				$result['kept'][] = self::item( $post, $reason );
				continue;
			}
			if ( $trash ? wp_trash_post( $post->ID ) : self::hide( $post ) ) {
				++$result['removed'];
			} else {
				// Trashing a parent trashes its children (product variations), so one may be done already.
				$now = get_post_status( $post->ID );
				if ( false !== $now && ( $trash ? 'trash' !== $now : 'draft' !== $now ) ) {
					$result['failed'][] = self::item( $post, 'delete_failed' );
				}
			}
		}
		return $result;
	}

	/**
	 * "Remove demo content": delete the finished run's posts and products the
	 * customer did not touch, then its images nothing else uses.
	 *
	 * @param Run $run A finished run.
	 * @return array|WP_Error removed (count), kept (items); tm_cleanup_not_done, tm_lock_busy.
	 */
	public static function remove_demo_content( Run $run ) {
		$state = $run->state();
		if ( 'done' !== $state['status'] ) {
			return new WP_Error( 'tm_cleanup_not_done', 'Only a finished import has demo content to remove.' );
		}
		$token = self::take_lock( $run );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		try {
			/**
			 * Post types "Remove demo content" deletes, e.g. a host's events.
			 *
			 * @param string[] $types Post types.
			 * @param Run      $run   The run.
			 */
			$types = (array) apply_filters( $run->config()->product() . '_tm_demo_content_types', self::DEMO_CONTENT_TYPES, $run );
			return self::delete_items( $run, (int) $state['finished_at'], $types );
		} finally {
			Lock::release( $token );
		}
	}

	/**
	 * "Clean up" a failed or abandoned run: put back the settings it changed,
	 * then delete everything it made, its folder too. Plugins and the theme stay installed.
	 *
	 * @param Run $run A failed run, or a running one whose lock went stale.
	 * @return array|WP_Error removed, kept, failed (items that could not be
	 *                        deleted; the run then stays failed), settings_kept
	 *                        (option names someone changed since);
	 *                        tm_cleanup_not_failed, tm_lock_busy.
	 */
	public static function clean_up_failed( Run $run ) {
		$state = $run->state();
		// Terms of a stand-in taxonomy cannot be deleted while it is unknown.
		$run->stand_in_types();
		if ( ! in_array( $state['status'], array( 'failed', 'running' ), true ) ) {
			return new WP_Error( 'tm_cleanup_not_failed', 'Only a failed import can be cleaned up.' );
		}
		// A failed run keeps its lock; a running one must have gone stale for take() to win,
		// unless its step died (wp_die, fatal) or nobody drives it any more.
		if ( 'failed' === $state['status'] || Lock::step_died( $run->id() ) || Lock::idle( $run->id() ) ) {
			Lock::release( $run->id() );
		}
		$token = self::take_lock( $run );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		try {
			$settings_kept = self::restore( $run );
			$since         = max( (int) $state['started_at'], isset( $state['saved_at'] ) ? (int) $state['saved_at'] : 0 );
			$result        = self::delete_items( $run, $since, null );
			self::delete_terms( $run, $result );
			$sliders = isset( $state['sliders'] ) ? wp_list_pluck( $state['sliders'], 'id' ) : array();
			foreach ( Sliders::delete( $sliders ) as $id ) {
				$result['failed'][] = array(
					'id'     => $id,
					'type'   => 'slider',
					'title'  => '',
					'reason' => 'delete_failed',
				);
			}

			// Partly cleaned stays "failed", so Clean up can run again for what is left.
			if ( ! $result['failed'] ) {
				$run->delete_folder();
				$saved = get_option( $run->config()->product() . '_tm_import' );
				if ( is_array( $saved ) && $saved['run_id'] === $run->id() ) {
					$saved['status'] = 'cleaned';
					update_option( $run->config()->product() . '_tm_import', $saved, false );
				}
			}
			$result['settings_kept'] = $settings_kept;
			return $result;
		} finally {
			Lock::release( $token );
		}
	}

	/**
	 * Delete the run's posts, then its images that nothing left uses.
	 *
	 * @param Run           $run   The run.
	 * @param int           $since Unix time of the run's last write; later changes are the customer's.
	 * @param string[]|null $types Post types to delete; null for all.
	 * @return array removed, kept, failed.
	 */
	private static function delete_items( Run $run, $since, $types ) {
		$result = array(
			'removed' => 0,
			'kept'    => array(),
			'failed'  => array(),
		);
		$images = array();
		foreach ( self::posts( $run->config()->product(), $run->id() ) as $post ) {
			if ( 'attachment' === $post->post_type ) {
				$images[] = $post;
				continue;
			}
			if ( self::is_kit( $post ) || ( null !== $types && ! in_array( $post->post_type, $types, true ) ) ) {
				continue;
			}
			$reason = self::keep_reason( $post, $since, $run, true );
			if ( $reason ) {
				$result['kept'][] = self::item( $post, $reason );
			} elseif ( wp_delete_post( $post->ID, true ) ) {
				++$result['removed'];
			} elseif ( false !== get_post_status( $post->ID ) ) {
				// A plugin's hook can refuse the delete; the page must not call that cleaned.
				// An item already gone (a variation deleted with its product) is not a failure.
				$result['failed'][] = self::item( $post, 'delete_failed' );
			}
		}
		// After the posts: an image only they used is free now.
		foreach ( $images as $image ) {
			$reason = self::keep_reason( $image, $since, $run, true );
			if ( ! $reason && self::image_in_use( $image->ID, $run->config()->product() ) ) {
				$reason = 'in_use';
			}
			if ( $reason ) {
				$result['kept'][] = self::item( $image, $reason );
			} elseif ( wp_delete_attachment( $image->ID, true ) ) {
				++$result['removed'];
			} elseif ( false !== get_post_status( $image->ID ) ) {
				$result['failed'][] = self::item( $image, 'delete_failed' );
			}
		}
		return $result;
	}

	/**
	 * Delete the run's terms and menus that hold nothing after its posts are gone.
	 *
	 * @param Run   $run    The run.
	 * @param array $result Result to add to.
	 * @return void
	 */
	private static function delete_terms( Run $run, array &$result ) {
		global $wpdb;
		$rows      = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, tt.taxonomy, tt.term_taxonomy_id FROM $wpdb->termmeta m
				JOIN $wpdb->term_taxonomy tt ON tt.term_id = m.term_id
				WHERE m.meta_key = %s AND m.meta_value = %s",
				'_' . $run->config()->product() . '_tm_run',
				$run->id()
			)
		);
		$locations = array_map( 'intval', get_nav_menu_locations() );
		foreach ( $rows as $row ) {
			$term = get_term( (int) $row->term_id, $row->taxonomy );
			if ( ! $term instanceof WP_Term ) {
				continue;
			}
			// Objects left are kept run posts or the customer's own; either would lose its term.
			$used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->term_relationships WHERE term_taxonomy_id = %d", $row->term_taxonomy_id ) );
			if ( self::host_keeps( $term, $run ) ) {
				$result['kept'][] = self::item( $term, 'kept_by_host' );
			} elseif ( $used || ( 'nav_menu' === $term->taxonomy && in_array( $term->term_id, $locations, true ) ) ) {
				$result['kept'][] = self::item( $term, 'in_use' );
			} elseif ( true === wp_delete_term( $term->term_id, $term->taxonomy ) ) {
				++$result['removed'];
			} elseif ( get_term( (int) $term->term_id, $term->taxonomy ) instanceof WP_Term ) {
				$result['failed'][] = self::item( $term, 'delete_failed' );
			}
		}
	}

	/**
	 * Put back each setting the run changed, only while it still holds what
	 * the run wrote. Options go first: switch_theme() writes the theme's mods.
	 *
	 * @param Run $run The run.
	 * @return string[] Options someone changed since; they stay as they are.
	 */
	private static function restore( Run $run ) {
		$snapshot = Snapshot::of( $run );
		if ( ! $snapshot ) {
			return array();
		}
		$kept = array();
		foreach ( $snapshot->planned_names() as $name ) {
			if ( 'stylesheet' === $name ) {
				continue;
			}
			$now     = Snapshot::read( array( $name ) )[ $name ];
			$existed = $snapshot->existed( $name );
			$old     = $snapshot->old( $name );
			$planned = $snapshot->planned( $name );
			// Theme mods and widgets: core adds keys at a theme switch, so compare key by key.
			if ( is_array( $planned ) && is_array( $now['value'] ) && ( ! $existed || is_array( $old ) ) ) {
				list( $value, $changed ) = self::restore_keys( $now['value'], $planned, $existed ? $old : array() );
				if ( $changed ) {
					$kept[] = $name;
				}
				if ( ! $existed && ! $value ) {
					delete_option( $name );
				} elseif ( ! self::same( $value, $now['value'] ) ) {
					update_option( $name, $value );
				}
				continue;
			}
			if ( $existed ? $now['exists'] && self::same( $now['value'], $old ) : ! $now['exists'] ) {
				continue;
			}
			// Also a value the run planned but never wrote: then someone else changed it.
			if ( ! $now['exists'] || ! self::same( $now['value'], $planned ) ) {
				$kept[] = $name;
				continue;
			}
			if ( $existed ) {
				update_option( $name, $old );
			} else {
				delete_option( $name );
			}
		}

		$old = (string) $snapshot->old( 'stylesheet' );
		$now = get_option( 'stylesheet' );
		if ( $now !== $old ) {
			// switch_theme() calls wp_die() on a failed requirement (theme.php:760).
			if ( $now === $snapshot->planned( 'stylesheet' ) && wp_get_theme( $old )->exists() && true === validate_theme_requirements( $old ) ) {
				switch_theme( $old );
			} else {
				$kept[] = 'stylesheet';
			}
		}
		return $kept;
	}

	/**
	 * Put back each key of an array option that still holds what the run wrote.
	 *
	 * @param array $now     Value now.
	 * @param array $planned Value the run wrote.
	 * @param array $old     Value before the run; empty when the option did not exist.
	 * @return array [ value to store, whether some key was changed by someone else ].
	 */
	private static function restore_keys( array $now, array $planned, array $old ) {
		$changed = false;
		foreach ( $planned as $key => $wrote ) {
			$had = array_key_exists( $key, $old );
			$has = array_key_exists( $key, $now );
			if ( $has ? $had && self::same( $now[ $key ], $old[ $key ] ) : ! $had ) {
				continue;
			}
			if ( ! $has || ! self::same( $now[ $key ], $wrote ) ) {
				$changed = true;
				continue;
			}
			if ( $had ) {
				$now[ $key ] = $old[ $key ];
			} else {
				unset( $now[ $key ] );
			}
		}
		return array( $now, $changed );
	}

	/**
	 * Why a labelled post must stay, or '' when it may go.
	 *
	 * @param WP_Post $post     Post of the run.
	 * @param int     $since    Unix time of the run's last write.
	 * @param Run     $run      The run doing the clean-up.
	 * @param bool    $deleting True for a permanent delete, which also removes menu items pointing at it.
	 * @param string  $product  Product whose run made the post; empty for the run's own.
	 * @return string edited, kept_by_host, in_use or ''.
	 */
	private static function keep_reason( WP_Post $post, $since, Run $run, $deleting, $product = '' ) {
		if ( strtotime( $post->post_modified_gmt . ' UTC' ) > $since ) {
			return 'edited';
		}
		if ( self::host_keeps( $post, $run, $product ) ) {
			return 'kept_by_host';
		}
		foreach ( self::SITE_POSTS as $option ) {
			if ( (int) get_option( $option ) === $post->ID ) {
				return 'in_use';
			}
		}
		if ( $deleting ) {
			global $wpdb;
			// Core deletes every menu item that points at a deleted post (_wp_delete_post_menu_item).
			$customer_item = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT 1 FROM $wpdb->postmeta o
					JOIN $wpdb->posts p ON p.ID = o.post_id
					WHERE o.meta_key = '_menu_item_object_id' AND o.meta_value = %s
					AND p.post_type = 'nav_menu_item' AND p.guid NOT LIKE %s LIMIT 1",
					(string) $post->ID,
					$wpdb->esc_like( self::marker( $run->config()->product(), $run->id() ) ) . '%'
				)
			);
			if ( $customer_item ) {
				return 'in_use';
			}
		}
		return '';
	}

	/**
	 * Whether the host keeps an item, e.g. a product that took an order (its stock changes skip post_modified).
	 *
	 * @param WP_Post|WP_Term $item    Labelled item.
	 * @param Run             $run     The run doing the clean-up.
	 * @param string          $product Product whose run made the item; empty for the run's own.
	 * @return bool
	 */
	private static function host_keeps( $item, Run $run, $product = '' ) {
		/**
		 * Keep a labelled item the clean-up would otherwise remove.
		 *
		 * @param bool            $keep Default false.
		 * @param WP_Post|WP_Term $item The item.
		 * @param Run             $run  The run doing the clean-up.
		 */
		return (bool) apply_filters( ( '' !== $product ? $product : $run->config()->product() ) . '_tm_keep_item', false, $item, $run );
	}

	/**
	 * Whether anything left on the site uses an image: a featured image or
	 * gallery, its file path in any post, meta or option, or its ID in a
	 * theme setting or the site icon. A false match only keeps the image.
	 *
	 * @param int    $id      Attachment ID.
	 * @param string $product Host product, whose own state options list the image URLs.
	 * @return bool
	 */
	private static function image_in_use( $id, $product ) {
		global $wpdb;
		$file = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( '' === $file ) {
			return true;
		}
		// "2026/12/burger" also matches the resized copies, and the \/ form JSON uses.
		$stem  = preg_replace( '/\.[^.\/]*$/', '', $file );
		$plain = '%' . $wpdb->esc_like( $stem ) . '%';
		$json  = '%' . $wpdb->esc_like( str_replace( '/', '\/', $stem ) ) . '%';

		$queries = array(
			$wpdb->prepare(
				"SELECT 1 FROM $wpdb->postmeta WHERE post_id <> %d AND ( ( meta_key = '_thumbnail_id' AND meta_value = %s ) OR ( meta_key = '_product_image_gallery' AND FIND_IN_SET( %s, meta_value ) ) ) LIMIT 1",
				$id,
				(string) $id,
				(string) $id
			),
			$wpdb->prepare( "SELECT 1 FROM $wpdb->posts WHERE post_type <> 'attachment' AND ( post_content LIKE %s OR post_content LIKE %s ) LIMIT 1", $plain, $json ),
			$wpdb->prepare(
				"SELECT 1 FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE p.post_type <> 'attachment' AND ( m.meta_value LIKE %s OR m.meta_value LIKE %s ) LIMIT 1",
				$plain,
				$json
			),
			// Our own run state lists the new image URLs, and caches are not uses.
			$wpdb->prepare(
				"SELECT 1 FROM $wpdb->options WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND ( option_value LIKE %s OR option_value LIKE %s ) LIMIT 1",
				$wpdb->esc_like( $product . '_tm_' ) . '%',
				$wpdb->esc_like( '_transient_' ) . '%',
				$wpdb->esc_like( '_site_transient_' ) . '%',
				$plain,
				$json
			),
		);
		foreach ( $queries as $query ) {
			if ( $wpdb->get_var( $query ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
				return true;
			}
		}

		if ( (int) get_option( 'site_icon' ) === $id ) {
			return true;
		}
		$mods = $wpdb->get_col( "SELECT option_value FROM $wpdb->options WHERE option_name LIKE 'theme\_mods\_%'" );
		foreach ( $mods as $raw ) {
			$values = maybe_unserialize( $raw );
			foreach ( is_array( $values ) ? $values : array() as $value ) {
				if ( is_scalar( $value ) && (string) $value === (string) $id ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Hide a published item without deleting it: Trash is off on this site.
	 * Straight to the row, so the content is not re-filtered on save.
	 *
	 * @param WP_Post $post Post of the previous run.
	 * @return bool
	 */
	private static function hide( WP_Post $post ) {
		global $wpdb;
		if ( ! $wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $post->ID ) ) ) {
			return false;
		}
		clean_post_cache( $post->ID );
		wp_transition_post_status( 'draft', $post->post_status, get_post( $post->ID ) );
		return true;
	}

	/**
	 * Take the site's lock, so a clean-up never runs beside an import or a second click.
	 *
	 * @param Run $run The run to clean up.
	 * @return string|WP_Error The lock's token; tm_lock_busy.
	 */
	private static function take_lock( Run $run ) {
		$token = wp_generate_uuid4();
		if ( ! Lock::take( $run->config()->product(), $token ) ) {
			return new WP_Error( 'tm_lock_busy', 'Another import is running.' );
		}
		return $token;
	}

	/**
	 * Posts carrying a run's guid marker, the label saved in the same row as the post.
	 *
	 * @param string $product Product whose run made the posts.
	 * @param string $run_id  The run's ID.
	 * @return WP_Post[]
	 */
	private static function posts( $product, $run_id ) {
		global $wpdb;
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE guid LIKE %s ORDER BY ID", $wpdb->esc_like( self::marker( $product, $run_id ) ) . '%' ) );
		$posts = array();
		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( $post instanceof WP_Post ) {
				$posts[] = $post;
			}
		}
		return $posts;
	}

	/**
	 * Guid prefix of a run's posts, as the content step writes it.
	 *
	 * @param string $product Product whose run made the posts.
	 * @param string $run_id  The run's ID.
	 * @return string
	 */
	private static function marker( $product, $run_id ) {
		// Fixed https: the scheme of a request (CLI, proxy, cron) must not change which posts belong to a run.
		return home_url( '/?tm=' . $product . ':' . $run_id . ':', 'https' );
	}

	/**
	 * Whether two option values are equal as the options table stores them.
	 *
	 * @param mixed $a A value.
	 * @param mixed $b Another value.
	 * @return bool
	 */
	private static function same( $a, $b ) {
		return FinishStep::stored( $a ) === FinishStep::stored( $b );
	}

	/**
	 * A kept item, for the page.
	 *
	 * @param WP_Post|WP_Term $item   Item left alone.
	 * @param string          $reason edited, kept_by_host, in_use or delete_failed.
	 * @return array id, type (post type or taxonomy), title, reason.
	 */
	private static function item( $item, $reason ) {
		if ( $item instanceof WP_Term ) {
			return array(
				'id'     => $item->term_id,
				'type'   => $item->taxonomy,
				'title'  => $item->name,
				'reason' => $reason,
			);
		}
		return array(
			'id'     => $item->ID,
			'type'   => $item->post_type,
			'title'  => $item->post_title,
			'reason' => $reason,
		);
	}
}
