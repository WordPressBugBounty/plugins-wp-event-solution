<?php
/**
 * REST routes of the Site Templates page.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * Routes under `{product}/site-templates/v1`, for administrators only.
 *
 * Answers are plain data or a WP_Error, because each host wraps responses its own way.
 */
final class RestController {

	/**
	 * HTTP status for SDK errors that carry none. Anything else is 400.
	 */
	const STATUS = array(
		'tm_catalog_unavailable' => 503,
		'tm_template_gone'       => 404,
		'tm_no_run'              => 404,
		'tm_lock_busy'           => 409,
		'tm_cleanup_incomplete'  => 409,
		'tm_cleanup_not_done'    => 409,
		'tm_cleanup_not_failed'  => 409,
		'tm_retry_not_failed'    => 409,
	);

	/**
	 * Checked settings of the host plugin.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Set up the routes of one host plugin.
	 *
	 * @param Config $config Checked settings of the host plugin.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Add the routes. Runs on rest_api_init; fetches nothing.
	 *
	 * @return void
	 */
	public function register_routes() {
		$namespace = $this->config->product() . '/site-templates/v1';

		/*
		 * register_rest_route() would make "/" into "{namespace}/", but core strips
		 * that slash from every request (rest-api.php:488), so core's namespace index
		 * would answer instead. Replace the index with the list.
		 */
		rest_get_server()->register_route(
			$namespace,
			'/' . $namespace,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_templates' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(),
				),
			),
			true
		);
		$routes = array(
			'/refresh'             => array( WP_REST_Server::CREATABLE, 'refresh' ),
			'/import/step'         => array( WP_REST_Server::CREATABLE, 'step' ),
			'/import/retry'        => array( WP_REST_Server::CREATABLE, 'retry' ),
			'/import/cancel'       => array( WP_REST_Server::CREATABLE, 'cancel' ),
			'/import/clean-up'     => array( WP_REST_Server::CREATABLE, 'clean_up' ),
			'/demo-content/remove' => array( WP_REST_Server::CREATABLE, 'remove_demo_content' ),
		);
		foreach ( $routes as $route => $handler ) {
			register_rest_route(
				$namespace,
				$route,
				array(
					'methods'             => $handler[0],
					'callback'            => array( $this, $handler[1] ),
					'permission_callback' => array( $this, 'permission' ),
				)
			);
		}
		register_rest_route(
			$namespace,
			'/import',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'current' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'start' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(
						'template' => array(
							'type'     => 'string',
							'required' => true,
						),
						'consent'  => array(
							'type'     => 'boolean',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Administrators only, with the REST nonce. Same rule as the page.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error 401 logged out, 403 otherwise.
	 */
	public function permission( WP_REST_Request $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'tm_forbidden', 'You do not have permission to manage site templates.', array( 'status' => rest_authorization_required_code() ) );
		}
		// Core checks the cookie nonce only in serve_request() (class-wp-rest-server.php:438), so check it here too.
		$nonce = (string) $request->get_header( 'X-WP-Nonce' );
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'tm_invalid_nonce', 'Invalid nonce.', array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * GET /: the cards. Fetches the list only here and in refresh().
	 *
	 * @return array|WP_Error catalog (each template with check and status), last_run, active_theme.
	 */
	public function list_templates() {
		return $this->catalog_response( false );
	}

	/**
	 * POST /refresh: the Retry button; Catalog allows one forced fetch per 60 s.
	 *
	 * @return array|WP_Error Same as list_templates().
	 */
	public function refresh() {
		return $this->catalog_response( true );
	}

	/**
	 * POST /import: start a run after consent, once every item can be installed.
	 *
	 * @param WP_REST_Request $request template, consent.
	 * @return array|WP_Error Progress plus template; tm_consent_required, needs_pro, or Run::start()'s error.
	 */
	public function start( WP_REST_Request $request ) {
		// The button is disabled without the tick box; a direct request must agree too.
		if ( true !== $request['consent'] ) {
			return new WP_Error( 'tm_consent_required', 'Please confirm the import first.', array( 'status' => 400 ) );
		}
		$catalog = ( new Catalog( $this->config ) )->get();
		if ( is_wp_error( $catalog ) ) {
			return $this->error( $catalog );
		}
		$found = Run::find_template( $catalog, $request['template'] );
		if ( ! $found ) {
			return $this->error( new WP_Error( 'tm_template_gone', 'This template is no longer available.' ) );
		}
		if ( 'ready' !== $this->status( $found[0], $found[1] ) ) {
			return $this->error( new WP_Error( 'needs_pro', 'This template needs Pro.' ) );
		}

		// A stopped import of this product would hold the site's lock until someone
		// pressed Undo; undo it now. One that is really running still blocks.
		$old = Run::current( $this->config );
		if ( $old && $old->stopped() ) {
			$cleaned = Cleanup::clean_up_failed( $old );
			if ( is_wp_error( $cleaned ) ) {
				return $this->error( $cleaned );
			}
			if ( $cleaned['failed'] ) {
				return $this->error(
					new WP_Error(
						'tm_cleanup_incomplete',
						'Some items of the last import could not be removed. Undo it first, then start again.',
						array( 'failed' => count( $cleaned['failed'] ) )
					)
				);
			}
		}

		$run = Run::start( $this->config, $request['template'] );
		return is_wp_error( $run ) ? $this->error( $run ) : $this->progress( $run );
	}

	/**
	 * POST /import/step: about 20 s of work. Also how Resume works.
	 *
	 * @return array|WP_Error Run::step() response; a failed step is a 200 with status failed and error.
	 */
	public function step() {
		$run = Run::current( $this->config );
		return $run ? $run->step() : $this->no_run();
	}

	/**
	 * POST /import/retry: "Try again" on the failure screen. The page then calls step again.
	 *
	 * @return array|WP_Error Progress plus template; tm_no_run, tm_retry_not_failed, tm_lock_busy.
	 */
	public function retry() {
		$run = Run::current( $this->config );
		if ( ! $run ) {
			return $this->no_run();
		}
		$result = $run->retry();
		return is_wp_error( $result ) ? $this->error( $result ) : $this->progress( $run );
	}

	/**
	 * POST /import/cancel: "Cancel" on the progress screen. The run stops after its current batch.
	 *
	 * @return array|WP_Error Progress; tm_no_run, tm_cancel_not_running, tm_cancel_too_late.
	 */
	public function cancel() {
		$run = Run::current( $this->config );
		if ( ! $run ) {
			return $this->no_run();
		}
		$result = $run->cancel();
		return is_wp_error( $result ) ? $this->error( $result ) : $this->progress( $run );
	}

	/**
	 * GET /import: the last run, so a reloaded page can show the loader again. Does no work.
	 *
	 * @return array|null Progress plus template; null when this product never imported.
	 */
	public function current() {
		$run = Run::current( $this->config );
		return $run ? $this->progress( $run ) : null;
	}

	/**
	 * POST /import/clean-up: clean up a failed import. Needs no license.
	 *
	 * @return array|WP_Error removed, kept, settings_kept.
	 */
	public function clean_up() {
		$run = Run::current( $this->config );
		return $run ? $this->result( Cleanup::clean_up_failed( $run ) ) : $this->no_run();
	}

	/**
	 * POST /demo-content/remove: "Remove demo content". Needs no license.
	 *
	 * @return array|WP_Error removed, kept.
	 */
	public function remove_demo_content() {
		$run = Run::current( $this->config );
		return $run ? $this->result( Cleanup::remove_demo_content( $run ) ) : $this->no_run();
	}

	/**
	 * The catalog with each template's site check and install status.
	 *
	 * @param bool $force Skip the cache.
	 * @return array|WP_Error
	 */
	private function catalog_response( $force ) {
		$catalog = ( new Catalog( $this->config ) )->get( $force );
		if ( is_wp_error( $catalog ) ) {
			return $this->error( $catalog );
		}
		$check = new SiteCheck( $this->config );
		foreach ( $catalog['themes'] as $t => $theme ) {
			foreach ( $theme['templates'] as $i => $template ) {
				$found     = Run::find_template( $catalog, $template['id'] );
				$template += array(
					'check'  => $check->run( $found[0], $found[1] ),
					'status' => $this->status( $found[0], $found[1] ),
				);
				$catalog['themes'][ $t ]['templates'][ $i ] = $template;
			}
		}
		return array(
			'catalog'      => $catalog,
			'last_run'     => Lock::last_run(),
			// The page marks a card Imported only while the site still uses that design's theme.
			'active_theme' => get_stylesheet(),
		);
	}

	/**
	 * Whether the theme and every plugin of a template can be installed here.
	 *
	 * @param array $template Template with the theme's plugins merged in.
	 * @param array $theme    Its theme.
	 * @return string ready or needs_pro.
	 */
	private function status( array $template, array $theme ) {
		$installer = new Installer( $this->config, '' );
		foreach ( array_merge( array( $theme ), $template['plugins'] ) as $item ) {
			if ( 'ready' !== $installer->status( $item ) ) {
				return 'needs_pro';
			}
		}
		return 'ready';
	}

	/**
	 * Run progress for the page.
	 *
	 * @param Run $run The run.
	 * @return array Run::progress() plus template (catalog ID).
	 */
	private function progress( Run $run ) {
		$state = $run->state();
		return array_merge( $run->progress(), array( 'template' => $state['template']['id'] ) );
	}

	/**
	 * A clean-up result, with a status on its error.
	 *
	 * @param array|WP_Error $result Cleanup result.
	 * @return array|WP_Error
	 */
	private function result( $result ) {
		return is_wp_error( $result ) ? $this->error( $result ) : $result;
	}

	/**
	 * Error for routes that need a run.
	 *
	 * @return WP_Error tm_no_run, 404.
	 */
	private function no_run() {
		return $this->error( new WP_Error( 'tm_no_run', 'No import has been started.' ) );
	}

	/**
	 * Give an SDK error an HTTP status; without one, REST would answer 500.
	 *
	 * @param WP_Error $error Error from the SDK.
	 * @return WP_Error The same error, its data kept.
	 */
	private function error( WP_Error $error ) {
		$code = $error->get_error_code();
		$data = $error->get_error_data();
		if ( ! is_array( $data ) || ! isset( $data['status'] ) ) {
			$data           = is_array( $data ) ? $data : array();
			$data['status'] = isset( self::STATUS[ $code ] ) ? self::STATUS[ $code ] : 400;
			$error->add_data( $data );
		}
		return $error;
	}
}
