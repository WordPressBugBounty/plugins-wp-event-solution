<?php
/**
 * The one import lock of the site, shared by every product.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

/**
 * Lets only one import run per site, across every product and SDK copy.
 *
 * The row is JSON `{state, product, run_id, touched_at, step_busy_since,
 * last_run}` and is never deleted. Read and written with `$wpdb` only: an
 * object cache could hand back an old value. Every change is a conditional
 * UPDATE on the exact value just read, so of two writers only one wins.
 */
final class Lock {

	/**
	 * Option name. The one name not built from the product: all copies must share it.
	 */
	const NAME = 'arraytics_tm_lock';

	/**
	 * A held lock with no progress for this long may be taken by another run.
	 */
	const STALE_AFTER = 900;

	/**
	 * A step marker with no progress for this long belongs to a crashed request.
	 */
	const STEP_STALE_AFTER = 60;

	/**
	 * Seconds with no step working and no progress after which nobody is driving
	 * the run: the page loop calls the next step at once, so a real gap is short.
	 */
	const IDLE_AFTER = 120;

	/**
	 * Seconds a working step must show no progress before a new import may undo
	 * its run. Longer than one download can take (120 s), so a slow step is never undone.
	 */
	const STEP_DEAD_AFTER = 300;

	/**
	 * Take the lock for a run.
	 *
	 * @param string $product Product starting the run.
	 * @param string $run_id  The run's ID.
	 * @return bool True when this call won the lock.
	 */
	public static function take( $product, $run_id ) {
		global $wpdb;

		$value = array(
			'state'           => 'held',
			'product'         => $product,
			'run_id'          => $run_id,
			'touched_at'      => time(),
			'step_busy_since' => 0,
		);

		list( $raw, $row ) = self::read();
		if ( null === $raw ) {
			// add_option() checks first, then writes: two requests can both pass (option.php:1121-1143).
			$value['last_run'] = null;
			$inserted          = $wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
					self::NAME,
					wp_json_encode( $value )
				)
			);
			return 1 === $inserted;
		}

		if ( 'free' !== $row['state'] && (int) $row['touched_at'] > time() - self::STALE_AFTER ) {
			return false;
		}
		return self::swap( $raw, array_merge( $row, $value ) );
	}

	/**
	 * Whether this run still holds the lock.
	 *
	 * @param string $run_id The run's ID.
	 * @return bool False also when another run took it over after a stall.
	 */
	public static function holds( $run_id ) {
		list( , $row ) = self::read();
		return self::held_by( $row, $run_id );
	}

	/**
	 * Record progress, so the lock does not go stale while the run works.
	 *
	 * @param string $run_id The run's ID.
	 * @return bool False when the run no longer holds the lock.
	 */
	public static function touch( $run_id ) {
		return self::change( $run_id, array( 'touched_at' => time() ) );
	}

	/**
	 * Free the lock.
	 *
	 * @param string $run_id   The run's ID.
	 * @param string $template Display name of the template, only for a finished
	 *                         run: it becomes last_run. Empty keeps the old last_run.
	 * @param string $template_id Catalog ID of that template, so the page can mark its card.
	 * @return bool False when the run no longer holds the lock.
	 */
	public static function release( $run_id, $template = '', $template_id = '' ) {
		list( , $row ) = self::read();
		$changes       = array(
			'state'           => 'free',
			'step_busy_since' => 0,
		);
		if ( '' !== $template && self::held_by( $row, $run_id ) ) {
			$changes['last_run'] = array(
				'product'     => $row['product'],
				'template'    => $template,
				'template_id' => $template_id,
				'run_id'      => $run_id,
				'finished_at' => time(),
			);
		}
		return self::change( $run_id, $changes );
	}

	/**
	 * Mark a step of this run as working, so a second request of the same run
	 * (another tab, a retry after a proxy timeout) does not import the same items.
	 *
	 * @param string $run_id The run's ID.
	 * @return bool True when this request may run the step: no step was working,
	 *              or the working one made no progress for 60 s (it crashed).
	 */
	public static function begin_step( $run_id ) {
		list( $raw, $row ) = self::read();
		if ( ! self::held_by( $row, $run_id ) ) {
			return false;
		}
		if ( $row['step_busy_since'] && (int) $row['touched_at'] > time() - self::STEP_STALE_AFTER ) {
			return false;
		}
		$now = time();
		return self::swap(
			$raw,
			array_merge(
				$row,
				array(
					'step_busy_since' => $now,
					'touched_at'      => $now,
				)
			)
		);
	}

	/**
	 * Whether this run's last step started and never ended: the request died.
	 *
	 * @param string $run_id The run's ID.
	 * @param int    $after  Seconds with no progress; a caller that undoes the run waits longer.
	 * @return bool
	 */
	public static function step_died( $run_id, $after = self::STEP_STALE_AFTER ) {
		list( , $row ) = self::read();
		return self::held_by( $row, $run_id )
			&& $row['step_busy_since']
			&& (int) $row['touched_at'] <= time() - $after;
	}

	/**
	 * Whether this run waits for a next step that never comes: the tab was
	 * closed, or a request died before it could mark a step (a fatal at load).
	 *
	 * @param string $run_id The run's ID.
	 * @return bool
	 */
	public static function idle( $run_id ) {
		list( , $row ) = self::read();
		return self::held_by( $row, $run_id )
			&& ! $row['step_busy_since']
			&& (int) $row['touched_at'] <= time() - self::IDLE_AFTER;
	}

	/**
	 * Clear the step marker when the step returns.
	 *
	 * @param string $run_id The run's ID.
	 * @return bool False when the run no longer holds the lock.
	 */
	public static function end_step( $run_id ) {
		return self::change( $run_id, array( 'step_busy_since' => 0 ) );
	}

	/**
	 * The last finished import on this site, of any product.
	 *
	 * @return array|null product, template (display name), run_id, finished_at; null when none.
	 */
	public static function last_run() {
		list( , $row ) = self::read();
		return is_array( $row['last_run'] ) ? $row['last_run'] : null;
	}

	/**
	 * Apply changes to the row, only while this run holds it.
	 *
	 * @param string $run_id  The run's ID.
	 * @param array  $changes Fields to set.
	 * @return bool False when the run no longer holds the lock or another writer won.
	 */
	private static function change( $run_id, array $changes ) {
		list( $raw, $row ) = self::read();
		if ( ! self::held_by( $row, $run_id ) ) {
			return false;
		}
		return self::swap( $raw, array_merge( $row, $changes ) );
	}

	/**
	 * Write the row only if it still holds exactly the value read.
	 *
	 * @param string $raw   Value just read.
	 * @param array  $value New value.
	 * @return bool True when exactly one row changed, or nothing needed to change.
	 */
	private static function swap( $raw, array $value ) {
		global $wpdb;
		$json = wp_json_encode( $value );
		// MySQL counts only changed rows, so a same-second touch would look like a lost race.
		if ( $json === $raw ) {
			return true;
		}
		// BINARY: the column's collation ignores case, which is not an exact match.
		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE $wpdb->options SET option_value = %s WHERE option_name = %s AND option_value = BINARY %s",
				$json,
				self::NAME,
				$raw
			)
		);
		return 1 === $changed;
	}

	/**
	 * Read the row straight from the database.
	 *
	 * @return array [ raw string|null, decoded row with every field present ].
	 */
	private static function read() {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", self::NAME ) );
		$row = null === $raw ? null : json_decode( $raw, true );
		// Unknown fields from a newer SDK copy are kept; a broken value reads as free.
		$row = array_merge(
			array(
				'state'           => 'free',
				'product'         => '',
				'run_id'          => '',
				'touched_at'      => 0,
				'step_busy_since' => 0,
				'last_run'        => null,
			),
			is_array( $row ) ? $row : array()
		);
		return array( $raw, $row );
	}

	/**
	 * Whether the row is held by this run.
	 *
	 * @param array  $row    Decoded row.
	 * @param string $run_id The run's ID.
	 * @return bool
	 */
	private static function held_by( array $row, $run_id ) {
		return 'held' === $row['state'] && '' !== $run_id && $row['run_id'] === $run_id;
	}
}
