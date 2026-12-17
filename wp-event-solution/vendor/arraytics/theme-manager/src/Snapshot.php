<?php
/**
 * The site's "before" state of one run.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

use WP_Error;

/**
 * Old values of everything the import may write, saved once, right after the
 * package check and before any step changes the site. Clean-up uses it in v1,
 * Undo in v1.1. Stored in option `{product}_tm_snapshot_{run_id}`.
 */
final class Snapshot {

	/**
	 * Saved data: old (name to {exists, value}) and planned (name to value).
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Use of().
	 *
	 * @param array $data Saved snapshot.
	 */
	private function __construct( array $data ) {
		$this->data = $data;
	}

	/**
	 * Save the before state of a run, once: a second call keeps the first copy.
	 *
	 * @param Run $run A run whose package is checked.
	 * @return true|WP_Error tm_snapshot_failed when it cannot be saved.
	 */
	public static function take( Run $run ) {
		$name = self::option( $run );
		if ( false !== get_option( $name ) ) {
			return true;
		}

		$state   = $run->state();
		$setup   = $state['template']['setup'];
		$theme   = $state['theme']['slug'];
		$options = isset( $setup['options'] ) ? $setup['options'] : array();

		// The old theme's mods hold its menu locations; the new one's may exist from earlier use.
		$names = array_merge(
			array( 'stylesheet', 'template', 'show_on_front', 'page_on_front', 'page_for_posts', 'sidebars_widgets', 'elementor_active_kit' ),
			array( 'theme_mods_' . get_option( 'stylesheet' ), 'theme_mods_' . $theme ),
			self::widget_options( $state ),
			array_keys( $options )
		);

		$planned = array_merge( $options, array( 'stylesheet' => $theme ) );
		if ( ! empty( $setup['front_page'] ) ) {
			$planned['show_on_front'] = 'page';
		}

		$data = array(
			'taken_at' => time(),
			'old'      => self::read( array_unique( $names ) ),
			'planned'  => $planned,
		);
		if ( ! add_option( $name, $data, '', false ) ) {
			return new WP_Error( 'tm_snapshot_failed', 'The current site settings could not be saved.' );
		}
		return true;
	}

	/**
	 * A run's saved snapshot.
	 *
	 * @param Run $run The run.
	 * @return Snapshot|null Null before the snapshot step ran.
	 */
	public static function of( Run $run ) {
		$data = get_option( self::option( $run ) );
		return is_array( $data ) ? new self( $data ) : null;
	}

	/**
	 * Record the value a step is about to write, so clean-up can tell whether someone changed it since.
	 *
	 * Called before the write: a crash in between leaves a plan that was never
	 * applied, which reads as "changed since" and keeps the value. That is the safe side.
	 *
	 * @param Run    $run   The run.
	 * @param string $name  Option name; its old value must be in the snapshot.
	 * @param mixed  $value Value the step writes.
	 * @return true|WP_Error tm_snapshot_missing before the snapshot step ran.
	 */
	public static function plan( Run $run, $name, $value ) {
		$option = self::option( $run );
		$data   = get_option( $option );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'tm_snapshot_missing', 'The site settings were not saved before the import changed them.' );
		}
		$data['planned'][ $name ] = $value;
		update_option( $option, $data, false );
		return true;
	}

	/**
	 * Value an option had before the run.
	 *
	 * @param string $name Option name.
	 * @return mixed Null when it did not exist or was not captured.
	 */
	public function old( $name ) {
		return isset( $this->data['old'][ $name ] ) ? $this->data['old'][ $name ]['value'] : null;
	}

	/**
	 * Whether an option existed before the run, so a restore deletes rather than empties it.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	public function existed( $name ) {
		return ! empty( $this->data['old'][ $name ]['exists'] );
	}

	/**
	 * Value the template says it will write, where the catalog states it.
	 *
	 * Values holding IDs the import creates are added by the step that writes them (plan()).
	 *
	 * @param string $name Option name.
	 * @return mixed Null when not known before the import.
	 */
	public function planned( $name ) {
		return isset( $this->data['planned'][ $name ] ) ? $this->data['planned'][ $name ] : null;
	}

	/**
	 * Every option the run planned to write, so clean-up knows what to check.
	 *
	 * @return string[]
	 */
	public function planned_names() {
		return array_keys( $this->data['planned'] );
	}

	/**
	 * Options of the widget types the demo's widgets.wie uses, e.g. widget_text.
	 *
	 * @param array $state Run state with the checked package.
	 * @return string[]
	 */
	private static function widget_options( array $state ) {
		if ( empty( $state['package']['files']['widgets'] ) ) {
			return array();
		}
		$sidebars = json_decode( (string) file_get_contents( $state['package']['files']['widgets'] ), true );
		$names    = array();
		foreach ( is_array( $sidebars ) ? $sidebars : array() as $widgets ) {
			foreach ( is_array( $widgets ) ? array_keys( $widgets ) : array() as $widget_id ) {
				// Instance "text-2" lives in option widget_text.
				$names[] = 'widget_' . preg_replace( '/-\d+$/', '', (string) $widget_id );
			}
		}
		return $names;
	}

	/**
	 * Stored values straight from the table: get_option() would return filtered
	 * values and cannot tell a missing option from a stored false.
	 *
	 * @param string[] $names Option names.
	 * @return array Name to {exists, value}.
	 */
	public static function read( array $names ) {
		global $wpdb;
		$old = array();
		foreach ( $names as $name ) {
			$raw          = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", $name ) );
			$old[ $name ] = array(
				'exists' => null !== $raw,
				'value'  => null === $raw ? null : maybe_unserialize( $raw ),
			);
		}
		return $old;
	}

	/**
	 * Name of the snapshot option.
	 *
	 * @param Run $run The run.
	 * @return string
	 */
	private static function option( Run $run ) {
		return $run->config()->product() . '_tm_snapshot_' . $run->id();
	}
}
