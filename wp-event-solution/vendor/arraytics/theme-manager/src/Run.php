<?php
/**
 * One import run: its saved state and its steps.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

use WP_Error;

/**
 * Drives an import, a time-boxed chunk per request, and saves its state in
 * option `{product}_tm_import` so a closed tab or a crash can resume.
 *
 * A step is a callable `function ( Run $run ): array|WP_Error` that returns
 * `{done, total, current}`. It works while time_left(), calls save() after
 * every item and resumes from state()['done']. Run alone picks the next step.
 */
final class Run {

	/**
	 * Steps after which the request ends. A plugin activated mid-request has not
	 * run its `init`, so its post types exist only on the next load; the same
	 * goes for core's theme-switch hooks (theme.php:3483-3519).
	 */
	const ENDS_REQUEST = array( 'package', 'plugins', 'theme', 'finish_switch' );

	/**
	 * Errors a plugin or theme the user turned off or deleted can cause.
	 * Try again checks the plugins and the theme first.
	 */
	const RECHECK_ON_RETRY = array( 'tm_type_missing', 'tm_finish_plugins', 'tm_finish_theme_missing', 'tm_theme_breaks_site' );

	/**
	 * Seconds of work per request, filterable with `{product}_tm_time_budget`.
	 */
	const TIME_BUDGET = 20;

	/**
	 * Checked settings of the host plugin.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Saved state of the run.
	 *
	 * @var array
	 */
	private $state;

	/**
	 * Step callables keyed by name, in run order.
	 *
	 * @var callable[]
	 */
	private $steps;

	/**
	 * Unix time (float) the current request should stop at.
	 *
	 * @var float
	 */
	private $deadline = 0.0;

	/**
	 * Whether another run took the lock while this one worked.
	 *
	 * @var bool
	 */
	private $lost = false;

	/**
	 * The plugin being turned on in this request, while a fatal error there must be caught.
	 *
	 * @var array|null
	 */
	private $activating = null;

	/**
	 * Use start() or current().
	 *
	 * @param Config     $config Checked settings of the host plugin.
	 * @param array      $state  Saved state.
	 * @param callable[] $steps  Step callables; empty for the built-in steps.
	 */
	private function __construct( Config $config, array $state, array $steps ) {
		$this->config = $config;
		$this->state  = $state;
		$this->steps  = $steps ? $steps : $this->default_steps();
	}

	/**
	 * Start an import: take the site's lock and save a new run.
	 *
	 * @param Config     $config      Checked settings of the host plugin.
	 * @param string     $template_id Catalog template ID.
	 * @param callable[] $steps       Step callables in run order; empty for the built-in steps.
	 * @return Run|WP_Error tm_template_gone, tm_lock_busy, or the catalog's error.
	 */
	public static function start( Config $config, $template_id, array $steps = array() ) {
		$catalog = ( new Catalog( $config ) )->get();
		if ( is_wp_error( $catalog ) ) {
			return $catalog;
		}
		$found = self::find_template( $catalog, $template_id );
		if ( ! $found ) {
			return new WP_Error( 'tm_template_gone', 'This template is no longer available.' );
		}

		$run_id = wp_generate_uuid4();
		if ( ! Lock::take( $config->product(), $run_id ) ) {
			return new WP_Error( 'tm_lock_busy', 'Another import is running.' );
		}

		// The site's last finished design, of any product, is moved away when this run finishes.
		$old      = get_option( $config->product() . '_tm_import' );
		$last     = Lock::last_run();
		$previous = null;
		if ( $last && ! empty( $last['product'] ) ) {
			$previous = array(
				'product'     => $last['product'],
				'run_id'      => $last['run_id'],
				'finished_at' => $last['finished_at'],
			);
		} elseif ( is_array( $old ) && ! empty( $old['run_id'] ) ) {
			if ( 'done' === $old['status'] ) {
				$previous = array(
					'run_id'      => $old['run_id'],
					'finished_at' => $old['finished_at'],
				);
			} elseif ( ! empty( $old['previous'] ) ) {
				$previous = $old['previous'];
			}
		}

		$run = new self(
			$config,
			array(
				'run_id'      => $run_id,
				'template'    => $found[0],
				'theme'       => $found[1],
				'status'      => 'running',
				'step'        => '',
				'done'        => 0,
				'total'       => 0,
				'current'     => '',
				'started_at'  => time(),
				'finished_at' => 0,
				'folder'      => '',
				'bundles'     => array(),
				'package'     => null,
				'error'       => null,
				'previous'    => $previous,
				// Whether the site answers a background load; asked before the first plugin is turned on.
				'loopback'    => null,
			),
			$steps
		);
		$names                = array_keys( $run->steps );
		$run->state['step']   = $names[0];
		update_option( $run->option(), $run->state, false );
		return $run;
	}

	/**
	 * The product's last run, for a reloaded page.
	 *
	 * @param Config     $config Checked settings of the host plugin.
	 * @param callable[] $steps  Step callables in run order; empty for the built-in steps.
	 * @return Run|null Null when this product never started an import.
	 */
	public static function current( Config $config, array $steps = array() ) {
		$state = get_option( $config->product() . '_tm_import' );
		return is_array( $state ) && ! empty( $state['run_id'] ) ? new self( $config, $state, $steps ) : null;
	}

	/**
	 * The run's ID; labels everything the run creates.
	 *
	 * @return string
	 */
	public function id() {
		return $this->state['run_id'];
	}

	/**
	 * Checked settings of the host plugin.
	 *
	 * @return Config
	 */
	public function config() {
		return $this->config;
	}

	/**
	 * The saved state.
	 *
	 * @return array run_id, template, theme, status (running|done|failed|cleaned),
	 *               step, done, total, current, started_at, finished_at, saved_at,
	 *               folder, bundles, package, error, previous {product, run_id, finished_at},
	 *               retired (Cleanup::retire_previous() result), sliders (each
	 *               imported slider's id, from and to alias).
	 */
	public function state() {
		return $this->state;
	}

	/**
	 * Run the current step, and the ones after it while time is left.
	 *
	 * @return array status (running|done|failed|busy), step, done, total,
	 *               current, steps; plus error {code, message, data} when failed.
	 */
	public function step() {
		if ( 'running' !== $this->state['status'] ) {
			return $this->progress();
		}
		if ( ! Lock::holds( $this->id() ) ) {
			$this->fail_lost();
			return $this->lost();
		}
		// Two requests of the same run would import the same items twice.
		if ( ! Lock::begin_step( $this->id() ) ) {
			return array_merge( $this->progress(), array( 'status' => 'busy' ) );
		}

		try {
			// Another request of this run may have moved on since this object was loaded.
			$saved = get_option( $this->option() );
			if ( ! is_array( $saved ) || $saved['run_id'] !== $this->id() ) {
				return $this->lost();
			}
			$this->state    = $saved;
			$this->stand_in_types();
			$this->deadline = microtime( true ) + (float) apply_filters( $this->config->product() . '_tm_time_budget', self::TIME_BUDGET );
			return $this->work();
		} finally {
			Lock::end_step( $this->id() );
		}
	}

	/**
	 * Ask a running import to stop. The step in flight cannot be interrupted, so the
	 * request is saved apart from the run state (a step saves the whole state and
	 * would wipe a flag stored there) and work() acts on it between steps.
	 *
	 * @return array|WP_Error Progress; tm_cancel_not_running, tm_cancel_too_late.
	 */
	public function cancel() {
		if ( 'running' !== $this->state['status'] ) {
			return new WP_Error( 'tm_cancel_not_running', 'Only a running import can be cancelled.' );
		}
		// Once the last step starts, the old demo items are about to be moved away; that cannot be undone.
		if ( $this->in_last_step() ) {
			return new WP_Error( 'tm_cancel_too_late', 'This import is almost done and can no longer be cancelled.' );
		}
		update_option( $this->cancel_option(), $this->id(), false );
		return $this->progress();
	}

	/**
	 * Whether the run is on its final step.
	 *
	 * @return bool
	 */
	private function in_last_step() {
		$names = array_keys( $this->steps );
		return end( $names ) === $this->state['step'];
	}

	/**
	 * Name of the option that holds a cancel request (the run id it is for).
	 *
	 * @return string
	 */
	private function cancel_option() {
		return $this->config->product() . '_tm_cancel';
	}

	/**
	 * "Try again" on the failure screen: the run goes on from the step that
	 * failed, with the progress it had saved. A failure a turned-off plugin or a
	 * deleted theme can cause checks the plugins and the theme again first.
	 *
	 * @return array|WP_Error Progress; tm_retry_not_failed, tm_lock_busy.
	 */
	public function retry() {
		if ( 'failed' !== $this->state['status'] ) {
			return new WP_Error( 'tm_retry_not_failed', 'Only a failed import can be tried again.' );
		}
		// A failed run keeps its lock, but it may have gone stale and been taken or released since.
		if ( ! Lock::holds( $this->id() ) && ! Lock::take( $this->config->product(), $this->id() ) ) {
			return new WP_Error( 'tm_lock_busy', 'Another import is running.' );
		}
		$changes = array(
			'status' => 'running',
			'error'  => null,
		);
		$code = isset( $this->state['error']['code'] ) ? $this->state['error']['code'] : '';
		$from = null;
		if ( 'tm_finish_theme_not_active' === $code ) {
			// The theme was put back after the switch, so the switch itself must run again.
			$from = 'finish_switch';
		} elseif ( isset( $this->steps['plugins'] ) && ( in_array( $this->state['step'], array( 'plugins', 'theme' ), true ) || in_array( $code, self::RECHECK_ON_RETRY, true ) ) ) {
			/*
			 * The clash message asks the user to turn plugins off, which can also turn off
			 * one this template needs. Check every plugin and the theme again; one already
			 * there is skipped. A later step is then run again from where it failed.
			 */
			$from = 'plugins';
			if ( in_array( $code, self::RECHECK_ON_RETRY, true ) ) {
				$changes['resume_at'] = $this->state['step'];
			}
		}
		if ( $from ) {
			$changes = array_merge(
				$changes,
				array(
					'step'    => $from,
					'done'    => 0,
					'total'   => 0,
					'current' => '',
				)
			);
		}
		$saved = $this->save( $changes );
		return $saved ? $this->progress() : new WP_Error( 'tm_lock_busy', 'Another import is running.' );
	}

	/**
	 * Save changes to the state and record progress on the lock.
	 *
	 * @param array $changes State fields to set.
	 * @return bool False when another run took the lock; nothing is saved then.
	 */
	public function save( array $changes = array() ) {
		if ( $this->lost || ! Lock::touch( $this->id() ) ) {
			$this->lost = true;
			return false;
		}
		// Clean-up of a failed run treats a post changed after saved_at as the customer's edit.
		$this->state = array_merge( $this->state, $changes, array( 'saved_at' => time() ) );
		update_option( $this->option(), $this->state, false );
		return true;
	}

	/**
	 * Whether a step may start another item in this request.
	 *
	 * @return bool False once the time budget is used or the lock is lost.
	 */
	public function time_left() {
		return ! $this->lost && microtime( true ) < $this->deadline;
	}

	/**
	 * Run steps until one is unfinished, ends the request, fails, or time runs out.
	 *
	 * @return array Step response.
	 */
	private function work() {
		$names = array_keys( $this->steps );
		while ( true ) {
			if ( $this->id() === get_option( $this->cancel_option() ) ) {
				delete_option( $this->cancel_option() );
				if ( ! $this->in_last_step() ) {
					return $this->save(
						array(
							'status' => 'failed',
							'error'  => array(
								'code'    => 'tm_cancelled',
								'message' => 'The import was cancelled.',
								'data'    => null,
							),
						)
					) ? $this->progress() : $this->lost();
				}
			}
			$name   = $this->state['step'];
			$result = isset( $this->steps[ $name ] )
				? call_user_func( $this->steps[ $name ], $this )
				: new WP_Error( 'tm_step_unknown', "Unknown import step $name." );
			if ( $this->lost ) {
				return $this->lost();
			}

			if ( is_wp_error( $result ) ) {
				$error = array(
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
					'data'    => $result->get_error_data(),
				);
				return $this->save(
					array(
						'status' => 'failed',
						'error'  => $error,
					)
				) ? $this->progress() : $this->lost();
			}

			$progress = array(
				'done'    => (int) $result['done'],
				'total'   => (int) $result['total'],
				'current' => (string) $result['current'],
			);
			if ( $progress['done'] < $progress['total'] ) {
				return $this->save( $progress ) ? $this->progress() : $this->lost();
			}

			$index = array_search( $name, $names, true );
			if ( ! isset( $names[ $index + 1 ] ) ) {
				return $this->finish( $progress );
			}
			$next = array(
				'step'    => $names[ $index + 1 ],
				'done'    => 0,
				'total'   => 0,
				'current' => '',
			);
			// A retry that checked the plugins and theme again goes back to the step that failed.
			if ( 'theme' === $name && ! empty( $this->state['resume_at'] ) ) {
				$next['step']      = isset( $this->steps[ $this->state['resume_at'] ] ) ? $this->state['resume_at'] : $next['step'];
				$next['resume_at'] = null;
			}
			if ( ! $this->save( $next ) ) {
				return $this->lost();
			}
			if ( in_array( $name, self::ENDS_REQUEST, true ) || ! $this->time_left() ) {
				return $this->progress();
			}
		}
	}

	/**
	 * Move the previous run's items away, mark the run done, free the lock and delete the run folder.
	 * A crash here repeats the last step and the move, both safe to repeat.
	 *
	 * @param array $progress Last step's done, total, current.
	 * @return array Step response.
	 */
	private function finish( array $progress ) {
		$retired = Cleanup::retire_previous( $this );
		$done    = array_merge(
			$progress,
			array(
				'status'      => 'done',
				'finished_at' => time(),
				'retired'     => $retired,
			)
		);
		if ( ! $this->save( $done ) ) {
			return $this->lost();
		}
		Lock::release( $this->id(), $this->state['template']['name'], $this->state['template']['id'] );
		$this->delete_folder();
		return $this->progress();
	}

	/**
	 * Delete the run's uploads folder: it is public, and its demo files are no longer needed.
	 *
	 * @return void
	 */
	public function delete_folder() {
		$folder  = $this->state['folder'];
		$uploads = wp_upload_dir( null, false );
		// The path comes from the database, so delete only a folder this SDK would have made.
		$pattern = '#^' . preg_quote( $uploads['basedir'], '#' ) . '/' . $this->config->product() . '-tm-[A-Za-z0-9]{32}$#';
		if ( ! $folder || ! preg_match( $pattern, $folder ) || ! is_dir( $folder ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		global $wp_filesystem;
		if ( WP_Filesystem() ) {
			$wp_filesystem->delete( $folder, true );
		}
	}

	/**
	 * Mark a run that lost its lock as failed, so Try again and Clean up work.
	 * Left "running" it could never go on, and nothing would end it.
	 * Only while the saved state is still this run's.
	 *
	 * @return void
	 */
	private function fail_lost() {
		$saved = get_option( $this->option() );
		if ( ! is_array( $saved ) || $saved['run_id'] !== $this->id() || 'running' !== $saved['status'] ) {
			return;
		}
		$saved['status'] = 'failed';
		$saved['error']  = array(
			'code'    => 'tm_lock_lost',
			'message' => 'Another import took over.',
			'data'    => null,
		);
		update_option( $this->option(), $saved, false );
		$this->state = $saved;
	}

	/**
	 * Register the stand-ins the content step chose for types the new theme
	 * registers itself. Every request needs them until that theme is active;
	 * after that its own types are already there and nothing is added.
	 *
	 * @return void
	 */
	public function stand_in_types() {
		if ( ! empty( $this->state['stand_ins'] ) ) {
			ThemeTypes::stand_in( $this->state['stand_ins']['post_types'], $this->state['stand_ins']['taxonomies'] );
		}
	}

	/**
	 * Get ready to answer for a plugin that stops PHP while it is turned on.
	 *
	 * activate_plugin() loads the file before it saves the plugin as active, so a
	 * clash ("Cannot declare class") ends the request but leaves the site as it
	 * was. Without this the page gets a broken reply and no reason.
	 *
	 * @param array $item Catalog plugin.
	 * @return void
	 */
	private function catch_activation_fatal( array $item ) {
		if ( null === $this->activating ) {
			// WordPress's own handler runs first and exits; stand it down for our item only.
			add_filter(
				'wp_should_handle_php_error',
				function ( $handle ) {
					return null === $this->activating ? $handle : false;
				}
			);
			register_shutdown_function( array( $this, 'fail_on_activation_fatal' ) );
		}
		$this->activating = $item;
	}

	/**
	 * Shutdown: when turning a plugin on stopped PHP, mark the run failed and
	 * send the page a normal failed step, naming the plugin it clashes with.
	 *
	 * @return void
	 */
	public function fail_on_activation_fatal() {
		$error = error_get_last();
		$fatal = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR );
		if ( null === $this->activating || ! $error || ! in_array( $error['type'], $fatal, true ) ) {
			return;
		}
		$item             = $this->activating;
		$this->activating = null;
		$other            = self::declared_by( $error['message'] );
		$message          = '' !== $other
			? self::clash_message( $item['name'], $other )
			: "Turning on {$item['name']} stopped with a PHP error, so it was left off.";
		$this->save(
			array(
				'status' => 'failed',
				'error'  => array(
					'code'    => 'tm_plugin_breaks_site',
					'message' => $message,
					'data'    => array(
						'plugin'       => $item['name'],
						'slug'         => $item['slug'],
						'clashes_with' => $other,
						'php_error'    => $error['message'],
					),
				),
			)
		);
		// step()'s finally never runs after a fatal error.
		Lock::end_step( $this->id() );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ) );
		}
		echo wp_json_encode( $this->progress() );
	}

	/**
	 * What to tell the customer when two plugins, or a theme and a plugin, carry the same code.
	 *
	 * @param string $name  Plugin or theme the import tried to turn on.
	 * @param string $other Plugin already on that declared the code first.
	 * @return string
	 */
	public static function clash_message( $name, $other ) {
		return "{$name} cannot be turned on while {$other} is on: both contain the same code. Turn off {$other} on the Plugins page, then try again.";
	}

	/**
	 * Name of the active plugin that already declared what a PHP error says is taken.
	 *
	 * @param string $php_error Message of the fatal error.
	 * @return string Plugin name, or '' when it is not a duplicate class or function of a plugin.
	 */
	public static function declared_by( $php_error ) {
		return self::plugin_of( self::declared_in( $php_error ) );
	}

	/**
	 * File that first declared the class or function a PHP error says is taken.
	 * Only the request that hit the error is sure to have that class loaded.
	 *
	 * @param string $php_error Message of the fatal error.
	 * @return string Path, or '' for any other error.
	 */
	public static function declared_in( $php_error ) {
		$file = '';
		if ( preg_match( '/Cannot declare (?:class|interface|trait|enum) ([\w\\\\]+)/', $php_error, $m ) ) {
			$name = ltrim( $m[1], '\\' );
			if ( class_exists( $name, false ) || interface_exists( $name, false ) || trait_exists( $name, false ) ) {
				$file = ( new \ReflectionClass( $name ) )->getFileName();
			}
		} elseif ( preg_match( '/previously declared in (.+?):\d+\)/', $php_error, $m ) ) {
			$file = $m[1];
		}
		return (string) $file;
	}

	/**
	 * Name of the plugin a file belongs to.
	 *
	 * @param string $file Path.
	 * @return string Plugin name, its folder when it has no header, or '' outside the plugins folder.
	 */
	public static function plugin_of( $file ) {
		$root = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		$file = wp_normalize_path( (string) $file );
		if ( 0 !== strpos( $file, $root ) ) {
			return '';
		}
		$folder = strtok( substr( $file, strlen( $root ) ), '/' );
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $plugin_file => $data ) {
			if ( 0 === strpos( $plugin_file, $folder . '/' ) ) {
				return $data['Name'];
			}
		}
		return $folder;
	}

	/**
	 * Response for a run that lost its lock. Saves nothing: the state option
	 * may already belong to the run that took over.
	 *
	 * @return array Step response with error tm_lock_lost.
	 */
	private function lost() {
		$this->lost = true;
		return array_merge(
			$this->progress(),
			array(
				'status' => 'failed',
				'error'  => array(
					'code'    => 'tm_lock_lost',
					'message' => 'Another import took over.',
					'data'    => null,
				),
			)
		);
	}

	/**
	 * Progress for the loader.
	 *
	 * @return array status, step, done, total, current, steps; plus error when failed.
	 */
	public function progress() {
		$response = array(
			'status'  => $this->state['status'],
			'step'    => $this->state['step'],
			'done'    => $this->state['done'],
			'total'   => $this->state['total'],
			'current' => $this->state['current'],
			'steps'   => array_keys( $this->steps ),
		);
		if ( 'failed' === $this->state['status'] ) {
			$response['error'] = $this->state['error'];
		}
		// Names of images the demo would not give us; the page tells the customer.
		if ( ! empty( $this->state['content']['skipped'] ) ) {
			$response['skipped'] = array_slice( array_column( $this->state['content']['skipped'], 'name' ), 0, 50 );
		}
		// The previous design's companion plugins, turned off when this one went live.
		if ( ! empty( $this->state['plugins_off'] ) ) {
			$response['plugins_off'] = $this->state['plugins_off'];
		}
		return $response;
	}

	/**
	 * Name of the state option.
	 *
	 * @return string
	 */
	private function option() {
		return $this->config->product() . '_tm_import';
	}

	/**
	 * The template and its theme from the catalog.
	 *
	 * @param array  $catalog     Checked catalog.
	 * @param string $template_id Catalog template ID.
	 * @return array|null [ template with theme plugins + its own merged, theme without templates ].
	 */
	public static function find_template( array $catalog, $template_id ) {
		foreach ( $catalog['themes'] as $theme ) {
			foreach ( $theme['templates'] as $template ) {
				if ( $template['id'] !== $template_id ) {
					continue;
				}
				// SiteCheck and the plugins step expect one list; the theme's own entry wins a duplicate slug.
				$plugins = $theme['plugins'];
				$slugs   = wp_list_pluck( $plugins, 'slug' );
				foreach ( isset( $template['plugins'] ) ? $template['plugins'] : array() as $plugin ) {
					if ( ! in_array( $plugin['slug'], $slugs, true ) ) {
						$plugins[] = $plugin;
					}
				}
				$template['plugins'] = $plugins;
				unset( $theme['templates'], $theme['plugins'] );
				return array( $template, $theme );
			}
		}
		return null;
	}

	/**
	 * The built-in steps, in run order.
	 *
	 * Downloading and unzipping change nothing on the site, so the snapshot waits
	 * for a checked package.
	 *
	 * @return callable[]
	 */
	private function default_steps() {
		$steps = array(
			'check'    => function ( Run $run ) {
				$result = ( new SiteCheck( $run->config ) )->run( $run->state['template'], $run->state['theme'] );
				return $result['ok'] ? self::one_done() : new WP_Error( 'tm_site_check', 'This site cannot import the template.', array( 'reasons' => $result['reasons'] ) );
			},
			// Saved before any file lands, so clean-up always knows the folder.
			'download' => function ( Run $run ) {
				if ( ! $run->state['folder'] || ! is_dir( $run->state['folder'] ) ) {
					$folder = Package::create_folder( $run->config );
					if ( is_wp_error( $folder ) ) {
						return $folder;
					}
					$run->save( array( 'folder' => $folder ) );
				}
				return self::one_done();
			},
			'package'  => function ( Run $run ) {
				$package = Package::open( $run->config, $run->state['template'], $run->state['theme']['slug'], $run->state['folder'] );
				if ( is_wp_error( $package ) ) {
					return $package;
				}
				$run->save( array( 'package' => $package ) );
				return self::one_done();
			},
			'snapshot' => function ( Run $run ) {
				$taken = Snapshot::take( $run );
				return is_wp_error( $taken ) ? $taken : self::one_done();
			},
			'plugins'  => function ( Run $run ) {
				return $run->install( $run->state['template']['plugins'], 'plugin' );
			},
			'theme'    => function ( Run $run ) {
				return $run->install( array( $run->state['theme'] ), 'theme' );
			},
		);
		$finish = new Steps\FinishStep();

		$steps['content']       = new Steps\ContentStep();
		$steps['settings']      = new Steps\SettingsStep();
		$steps['finish_switch'] = array( $finish, 'switch_site' );
		$steps['publish']       = array( $finish, 'publish' );
		$steps['links']         = new Steps\LinkStep();
		$steps['finish_setup']  = array( $finish, 'setup' );
		return $steps;
	}

	/**
	 * Install and activate items one by one, from where the last request stopped.
	 *
	 * @param array[] $items Catalog themes or plugins.
	 * @param string  $type  theme or plugin.
	 * @return array|WP_Error Progress, or the installer's error unchanged.
	 */
	private function install( array $items, $type ) {
		$installer = new Installer( $this->config, $this->state['folder'], $this->state['bundles'], 'plugin' === $type ? $this->health() : null );
		$done      = $this->state['done'];
		$total     = count( $items );
		$current   = '';
		while ( $done < $total ) {
			$current = $items[ $done ]['name'];
			if ( 'plugin' === $type ) {
				$this->catch_activation_fatal( $items[ $done ] );
			}
			$result           = $installer->ensure( $type, $items[ $done ] );
			$this->activating = null;
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			++$done;
			$saved = $this->save(
				array(
					'bundles' => $installer->bundles(),
					'done'    => $done,
					'total'   => $total,
					'current' => $current,
				)
			);
			if ( ! $saved || ! $this->time_left() ) {
				break;
			}
		}
		// Both bundle users (plugins, theme) are done: paid zips must not wait in uploads until the run ends.
		if ( 'theme' === $type && $done >= $total && $this->state['bundles'] ) {
			$this->delete_bundles();
		}
		return array(
			'done'    => $done,
			'total'   => $total,
			'current' => $current,
		);
	}

	/**
	 * Delete the unzipped bundles of this run.
	 *
	 * @return void
	 */
	private function delete_bundles() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		global $wp_filesystem;
		$folder = untrailingslashit( (string) $this->state['folder'] );
		if ( '' !== $folder && WP_Filesystem() ) {
			foreach ( (array) $this->state['bundles'] as $dir ) {
				// The paths come from the database, so delete only bundle folders inside this run's folder.
				if ( is_string( $dir ) && 0 === strpos( $dir, $folder . '/bundle-' ) && false === strpos( $dir, '..' ) ) {
					$wp_filesystem->delete( $dir, true );
				}
			}
		}
		$this->save( array( 'bundles' => array() ) );
	}

	/**
	 * The site check, or null where this site cannot be checked.
	 *
	 * The answer is saved, so the baseline is taken once, while the site is still
	 * as the customer left it.
	 *
	 * @return SiteHealth|null
	 */
	public function health() {
		$health = new SiteHealth( $this->config );
		if ( ! isset( $this->state['loopback'] ) ) {
			$this->save( array( 'loopback' => $health->usable() ) );
		}
		return $this->state['loopback'] ? $health : null;
	}

	/**
	 * Whether this run stopped and will not go on by itself: it failed, its step
	 * died, nobody has driven it for a while, or another run took its lock. Such
	 * a run may be undone to make room for a new one.
	 *
	 * @return bool
	 */
	public function stopped() {
		if ( 'failed' === $this->state['status'] ) {
			return true;
		}
		return 'running' === $this->state['status']
			&& ( ! Lock::holds( $this->id() ) || Lock::step_died( $this->id(), Lock::STEP_DEAD_AFTER ) || Lock::idle( $this->id() ) );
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
