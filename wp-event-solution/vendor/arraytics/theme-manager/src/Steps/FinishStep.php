<?php
/**
 * The finish steps of an import run: switch, publish, set up.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager\Steps;

use Eventin\Vendor\Arraytics\ThemeManager\Builders\Elementor;
use Eventin\Vendor\Arraytics\ThemeManager\Package;
use Eventin\Vendor\Arraytics\ThemeManager\Run;
use Eventin\Vendor\Arraytics\ThemeManager\SiteCheck;
use Eventin\Vendor\Arraytics\ThemeManager\SiteHealth;
use Eventin\Vendor\Arraytics\ThemeManager\Snapshot;
use WP_Error;
use WP_Term;

/**
 * Makes the import visible. The switch runs alone and the request ends:
 * core maps menus and widgets to the new theme on the next load
 * (check_theme_switched(), theme.php:3483-3519), so menus, widgets and the
 * front page are set after that, then read back.
 */
final class FinishStep {

	/**
	 * Setup wizard redirects that would take the admin away after the import.
	 */
	const REDIRECT_TRANSIENTS = array( '_wc_activation_redirect', 'elementor_activation_redirect' );

	/**
	 * Option listing the theme companion plugins imports turned on, shared by every product.
	 */
	const COMPANIONS = 'arraytics_tm_companions';

	/**
	 * Step `finish_switch`: re-check the theme and plugins, then switch the theme.
	 *
	 * @param Run $run The run being imported.
	 * @return array|WP_Error Progress; tm_finish_theme_missing, core's theme_*_incompatible, tm_finish_plugins.
	 */
	public function switch_site( Run $run ) {
		$state = $run->state();
		$slug  = $state['theme']['slug'];
		// switch_theme() would happily point the site at a missing folder.
		if ( ! wp_get_theme( $slug )->exists() ) {
			return new WP_Error( 'tm_finish_theme_missing', 'The template theme is no longer installed.' );
		}
		// switch_theme() runs this too, but calls wp_die() on failure (theme.php:760).
		$requirements = validate_theme_requirements( $slug );
		if ( is_wp_error( $requirements ) ) {
			return $requirements;
		}

		// Someone may have removed or turned off a plugin since the check step.
		$check     = ( new SiteCheck( $run->config() ) )->run( $state['template'] );
		$not_ready = array();
		foreach ( $check['plugins'] as $plugin ) {
			if ( 'none' !== $plugin['action'] ) {
				$not_ready[] = $plugin['slug'];
			}
		}
		if ( $not_ready ) {
			return new WP_Error( 'tm_finish_plugins', 'A plugin the template needs is no longer installed and active.', array( 'plugins' => $not_ready ) );
		}

		// On a re-import onto the live theme, switching again would remap its own menus and widgets.
		if ( get_stylesheet() !== $slug ) {
			$old = get_stylesheet();
			switch_theme( $slug );
			$off = self::turn_off_old_companions( $state['template'] );
			// The new theme's functions.php can clash with an active plugin; go back before anyone sees a blank site.
			$health = new SiteHealth( $run->config() );
			if ( ! empty( $state['loopback'] ) && $health->broken() ) {
				switch_theme( $old );
				activate_plugins( array_keys( $off ), '', false, true );
				$php_error = $health->php_error();
				$other     = $php_error ? Run::plugin_of( $php_error['declared_in'] ) : '';
				return new WP_Error(
					'tm_theme_breaks_site',
					'' !== $other ? Run::clash_message( $state['theme']['name'], $other ) : "Switching to {$state['theme']['name']} stopped the site from loading, so the old theme is back.",
					array(
						'theme'        => $state['theme']['name'],
						'clashes_with' => $other,
						'php_error'    => $php_error ? $php_error['message'] : '',
					)
				);
			}
			if ( $off ) {
				update_option( self::COMPANIONS, array_values( array_diff( (array) get_option( self::COMPANIONS, array() ), array_keys( $off ) ) ), false );
				$run->save( array( 'plugins_off' => array_values( $off ) ) );
			}
		}
		return self::one_done();
	}

	/**
	 * Turn off the companion plugins an earlier import turned on that this design does not use.
	 *
	 * Theme companions share widget ids and call functions only their own theme
	 * defines, so one left on crashes the next theme's pages. WordPress.org
	 * plugins stay on: the customer may use them on their own.
	 *
	 * @param array $template Template with its plugins.
	 * @return string[] Names of the plugins turned off, by plugin file.
	 */
	private static function turn_off_old_companions( array $template ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$needed = array_column( isset( $template['plugins'] ) ? $template['plugins'] : array(), 'slug' );
		$off    = array();
		foreach ( (array) get_option( self::COMPANIONS, array() ) as $file ) {
			// A network-wide plugin is the network admin's; deactivate_plugins() would turn it off for every site.
			if ( ! is_string( $file ) || in_array( dirname( $file ), $needed, true ) || ! is_plugin_active( $file ) || is_plugin_active_for_network( $file ) ) {
				continue;
			}
			$data         = get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false );
			$off[ $file ] = '' !== $data['Name'] ? $data['Name'] : dirname( $file );
		}
		// Silent, as on a failed activation: a theme-only deactivation hook can fail without its theme.
		deactivate_plugins( array_keys( $off ), true );
		return $off;
	}

	/**
	 * Step `publish`: give the run's drafts their status from the demo.
	 *
	 * Uses wp_update_post(), never wp_publish_post(): that only flips the status
	 * (post.php:5446), and drafts skipped the slug check (post.php:5560-5564),
	 * so our "contact" could share /contact/ with the customer's page.
	 *
	 * @param Run $run The run being imported.
	 * @return array|WP_Error Progress, or wp_update_post()'s error.
	 */
	public function publish( Run $run ) {
		$posts   = LinkStep::posts( $run );
		$key     = '_' . $run->config()->product() . '_tm_status';
		$done    = (int) $run->state()['done'];
		$total   = count( $posts );
		$current = '';
		while ( $done < $total ) {
			$post_id = $posts[ $done ];
			$status  = (string) get_post_meta( $post_id, $key, true );
			$current = get_the_title( $post_id );
			// Checks the live status, so a resumed request skips what it already published.
			if ( '' !== $status && 'draft' !== $status && 'draft' === get_post_status( $post_id ) ) {
				/*
				 * The re-save re-checks the template the post already has. Elementor and form
				 * items keep elementor_canvas though their type offers none, and core would
				 * refuse them. Allow only that saved template, so the meta stays as it was.
				 */
				$allow_saved = static function ( $templates, $theme, $post ) {
					if ( $post && ! empty( $post->page_template ) ) {
						$templates[ $post->page_template ] = $post->page_template;
					}
					return $templates;
				};
				add_filter( 'theme_templates', $allow_saved, 10, 3 );
				$result = wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => $status,
					),
					true
				);
				remove_filter( 'theme_templates', $allow_saved, 10 );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
			++$done;
			$saved = $run->save(
				array(
					'done'    => $done,
					'total'   => $total,
					'current' => $current,
				)
			);
			if ( ! $saved || ! $run->time_left() ) {
				break;
			}
		}
		return array(
			'done'    => $done,
			'total'   => $total,
			'current' => $current,
		);
	}

	/**
	 * Step `finish_setup`: site options, theme settings, menus, widgets, front
	 * and blog page, kit, system pages, then read every value back.
	 *
	 * @param Run $run The run being imported.
	 * @return array|WP_Error Progress; tm_finish_verify with data {options}, or an error from writes().
	 */
	public function setup( Run $run ) {
		$state = $run->state();
		// Worked out once and saved: a resumed request must not add the demo widgets twice.
		if ( isset( $state['finish_writes'] ) ) {
			$writes = $state['finish_writes'];
		} else {
			$writes = self::writes( $run );
			if ( is_wp_error( $writes ) ) {
				return $writes;
			}
			if ( ! $run->save( array( 'finish_writes' => $writes ) ) ) {
				return new WP_Error( 'tm_lock_lost', 'Another import took over.' );
			}
		}

		foreach ( $writes as $name => $value ) {
			$planned = Snapshot::plan( $run, $name, $value );
			if ( is_wp_error( $planned ) ) {
				return $planned;
			}
			update_option( $name, $value );
		}

		$product = $run->config()->product();
		/**
		 * Setup wizard redirects to clear, such as a theme's own.
		 *
		 * @param string[] $names Transient names.
		 * @param Run      $run   The run.
		 */
		$transients = (array) apply_filters( $product . '_tm_redirect_transients', self::REDIRECT_TRANSIENTS, $run );
		foreach ( $transients as $transient ) {
			delete_transient( $transient );
		}

		$pages = self::system_pages( $run );
		if ( is_wp_error( $pages ) ) {
			return $pages;
		}
		foreach ( $pages as $key => $demo_id ) {
			/**
			 * A page the host plugin already has for this job, e.g. its reservation page.
			 *
			 * @param int    $page_id Existing page ID to use instead, or 0 for the demo page.
			 * @param string $key     Key in setup.system_pages.
			 * @param int    $demo_id The demo page, 0 when the demo has none.
			 * @param Run    $run     The run.
			 */
			$page_id = (int) apply_filters( $product . '_tm_system_page', 0, $key, $demo_id, $run );
			$page_id = $page_id > 0 ? $page_id : $demo_id;
			if ( $page_id > 0 ) {
				do_action( $product . '_tm_system_page_ready', $page_id, $key, $run );
			}
		}

		if ( isset( $writes['elementor_active_kit'] ) ) {
			Elementor::clear_cache();
		}

		$failed = array();
		foreach ( $writes as $name => $value ) {
			if ( self::stored( get_option( $name ) ) !== self::stored( $value ) ) {
				$failed[] = $name;
			}
		}
		foreach ( $transients as $transient ) {
			if ( false !== get_transient( $transient ) ) {
				$failed[] = $transient;
			}
		}
		if ( $failed ) {
			return new WP_Error( 'tm_finish_verify', 'Some site settings did not save.', array( 'options' => $failed ) );
		}
		// Something may have put the old theme back since the switch; never end "done" on it.
		if ( get_stylesheet() !== $state['theme']['slug'] ) {
			return new WP_Error( 'tm_finish_theme_not_active', 'The site is not on the new theme.' );
		}
		return self::one_done();
	}

	/**
	 * Every option finish_setup writes, worked out before anything is written.
	 *
	 * @param Run $run The run.
	 * @return array|WP_Error Option name to value; tm_snapshot_missing,
	 *                        tm_package_blocked_option, tm_finish_*_missing.
	 */
	private static function writes( Run $run ) {
		$state    = $run->state();
		$setup    = $state['template']['setup'];
		$map      = ContentStep::map( $run );
		$snapshot = Snapshot::of( $run );
		if ( ! $snapshot ) {
			return new WP_Error( 'tm_snapshot_missing', 'The site settings were not saved before the import changed them.' );
		}

		$writes = array();
		// The package check refused these too; checked again because state is only an option.
		foreach ( isset( $setup['options'] ) ? $setup['options'] : array() as $name => $value ) {
			if ( Package::is_blocked_option( $name ) ) {
				return new WP_Error( 'tm_package_blocked_option', "The template may not change the option $name." );
			}
			$writes[ $name ] = $value;
		}

		$name    = 'theme_mods_' . $state['theme']['slug'];
		$planned = $snapshot->planned( $name );
		$pending = ! empty( $state['settings_pending'] );
		$mods    = $pending ? $planned : get_option( $name );
		$mods    = is_array( $mods ) ? $mods : array();

		$locations = self::menu_locations( $setup, is_array( $planned ) ? $planned : array(), $map );
		if ( is_wp_error( $locations ) ) {
			return $locations;
		}
		if ( $locations ) {
			// Our places win; the customer's other places, mapped by core at the switch, stay.
			$old                        = isset( $mods['nav_menu_locations'] ) && is_array( $mods['nav_menu_locations'] ) ? $mods['nav_menu_locations'] : array();
			$mods['nav_menu_locations'] = array_merge( $old, $locations );
		}
		if ( $pending || $locations ) {
			$writes[ $name ] = $mods;
		}

		$writes = array_merge( $writes, self::widgets( $state, $map ) );

		$pages = array(
			'front_page_source_id' => 'page_on_front',
			'blog_page_source_id'  => 'page_for_posts',
		);
		foreach ( $pages as $key => $option ) {
			// No page named in setup: the site keeps its own front or blog page.
			if ( empty( $state['package'][ $key ] ) ) {
				continue;
			}
			// By the run's ID map only: the customer's own "home" is never picked (C8).
			$source = (int) $state['package'][ $key ];
			if ( ! isset( $map['post'][ $source ] ) ) {
				return new WP_Error( 'tm_finish_page_missing', 'A page the template needs was not imported.', array( 'source_id' => $source ) );
			}
			$writes[ $option ] = (int) $map['post'][ $source ];
			if ( 'page_on_front' === $option ) {
				$writes['show_on_front'] = 'page';
			}
		}

		if ( ! empty( $setup['elementor_kit'] ) ) {
			$kit = self::imported_item( $state, $map, 'elementor_library', $setup['elementor_kit'] );
			if ( is_wp_error( $kit ) ) {
				return $kit;
			}
			if ( ! $kit ) {
				return new WP_Error( 'tm_finish_kit_missing', 'The template\'s Elementor kit was not imported.', array( 'kit' => $setup['elementor_kit'] ) );
			}
			$writes['elementor_active_kit'] = $kit;
		}
		return $writes;
	}

	/**
	 * Menu places: setup.menus when set, else the remapped places from the theme settings.
	 *
	 * @param array $setup   Template setup.
	 * @param array $planned Planned theme mods of the new theme.
	 * @param array $map     The run's ID map.
	 * @return array|WP_Error Place to menu term ID; tm_finish_menu_missing.
	 */
	private static function menu_locations( array $setup, array $planned, array $map ) {
		if ( empty( $setup['menus'] ) ) {
			return isset( $planned['nav_menu_locations'] ) && is_array( $planned['nav_menu_locations'] ) ? $planned['nav_menu_locations'] : array();
		}
		// Only menus this run made, so a customer menu with the same name is never picked.
		$menus = array();
		foreach ( $map['term'] as $term_id ) {
			$term = get_term( (int) $term_id, 'nav_menu' );
			if ( $term instanceof WP_Term ) {
				$menus[ $term->name ] = $term->term_id;
				$menus[ $term->slug ] = $term->term_id;
			}
		}
		$locations = array();
		foreach ( $setup['menus'] as $location => $menu ) {
			if ( ! isset( $menus[ $menu ] ) ) {
				return new WP_Error(
					'tm_finish_menu_missing',
					"The template's menu \"$menu\" was not imported.",
					array(
						'location' => $location,
						'menu'     => $menu,
					)
				);
			}
			$locations[ $location ] = $menus[ $menu ];
		}
		return $locations;
	}

	/**
	 * Widget options and sidebars with the demo's widgets.wie added.
	 *
	 * Each demo widget gets a new number, so a customer's widget of the same
	 * type is never overwritten. A demo sidebar's old widgets move to
	 * Inactive widgets, where the customer can still find them.
	 *
	 * @param array $state Run state.
	 * @param array $map   The run's ID map.
	 * @return array Option name to value; empty when the demo has no widgets.
	 */
	private static function widgets( array $state, array $map ) {
		if ( empty( $state['package']['files']['widgets'] ) ) {
			return array();
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file in the run folder.
		$demo     = json_decode( (string) file_get_contents( $state['package']['files']['widgets'] ), true );
		$sidebars = get_option( 'sidebars_widgets' );
		$sidebars = is_array( $sidebars ) ? $sidebars : array();
		$writes   = array();
		foreach ( is_array( $demo ) ? $demo : array() as $sidebar => $widgets ) {
			if ( ! is_array( $widgets ) ) {
				continue;
			}
			$inactive                        = isset( $sidebars['wp_inactive_widgets'] ) && is_array( $sidebars['wp_inactive_widgets'] ) ? $sidebars['wp_inactive_widgets'] : array();
			$old                             = isset( $sidebars[ $sidebar ] ) && is_array( $sidebars[ $sidebar ] ) ? $sidebars[ $sidebar ] : array();
			$sidebars['wp_inactive_widgets'] = array_merge( $inactive, $old );
			$sidebars[ $sidebar ]            = array();

			foreach ( $widgets as $widget_id => $settings ) {
				$base = preg_replace( '/-\d+$/', '', (string) $widget_id );
				$name = 'widget_' . $base;
				if ( ! isset( $writes[ $name ] ) ) {
					$stored          = get_option( $name );
					$writes[ $name ] = is_array( $stored ) ? $stored : array();
				}
				$numbers  = array_filter( array_keys( $writes[ $name ] ), 'is_int' );
				$number   = $numbers ? max( $numbers ) + 1 : 2;
				$settings = is_array( $settings ) ? $settings : array();
				// A menu widget holds a demo menu ID; unmapped, it would show a customer menu.
				if ( 'nav_menu' === $base && isset( $settings['nav_menu'] ) ) {
					$menu = (int) $settings['nav_menu'];
					unset( $settings['nav_menu'] );
					if ( isset( $map['term'][ $menu ] ) ) {
						$settings['nav_menu'] = $map['term'][ $menu ];
					}
				}
				$writes[ $name ][ $number ]       = $settings;
				$writes[ $name ]['_multiwidget'] = 1;
				$sidebars[ $sidebar ][]          = $base . '-' . $number;
			}
		}
		$writes['sidebars_widgets'] = $sidebars;
		return $writes;
	}

	/**
	 * The run's page for each key in setup.system_pages.
	 *
	 * @param Run $run The run.
	 * @return array|WP_Error Key to page ID, 0 when the demo has no such page; tm_finish_no_content.
	 */
	private static function system_pages( Run $run ) {
		$state = $run->state();
		$setup = $state['template']['setup'];
		$map   = ContentStep::map( $run );
		$pages = array();
		foreach ( isset( $setup['system_pages'] ) ? $setup['system_pages'] : array() as $key => $slug ) {
			$page = self::imported_item( $state, $map, 'page', $slug );
			if ( is_wp_error( $page ) ) {
				return $page;
			}
			$pages[ $key ] = $page;
		}
		return $pages;
	}

	/**
	 * This run's copy of one export item, found by its slug in main.xml, never on the site.
	 *
	 * @param array  $state Run state.
	 * @param array  $map   The run's ID map.
	 * @param string $type  Post type.
	 * @param string $slug  wp:post_name in the export.
	 * @return int|WP_Error Post ID, 0 when the export has no single such item
	 *                      or it was not imported; tm_finish_no_content.
	 */
	private static function imported_item( array $state, array $map, $type, $slug ) {
		$ids = Package::source_ids( $state['package']['files']['content'], $type );
		if ( null === $ids ) {
			return new WP_Error( 'tm_finish_no_content', 'The demo content file is gone.' );
		}
		if ( ! isset( $ids[ $slug ] ) || 1 !== count( $ids[ $slug ] ) || ! isset( $map['post'][ $ids[ $slug ][0] ] ) ) {
			return 0;
		}
		return (int) $map['post'][ $ids[ $slug ][0] ];
	}

	/**
	 * A value as the options table gives it back: numbers and booleans become strings.
	 *
	 * @param mixed $value Option value.
	 * @return mixed
	 */
	public static function stored( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'stored' ), $value );
		}
		return is_scalar( $value ) || null === $value ? (string) $value : $value;
	}

	/**
	 * Progress of a step that is one piece of work.
	 *
	 * @return array
	 */
	private static function one_done() {
		return array(
			'done'    => 1,
			'total'   => 1,
			'current' => '',
		);
	}
}
