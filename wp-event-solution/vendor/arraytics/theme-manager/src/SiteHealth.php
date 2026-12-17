<?php
/**
 * Whether the site still loads after the import turned something on.
 *
 * @package Arraytics\ThemeManager
 */

namespace Eventin\Vendor\Arraytics\ThemeManager;

/**
 * A plugin or theme that clashes with one already active (two copies of the
 * same class, say) is fine while it is turned on, then stops every later page
 * with a fatal error. This loads the site once in the background so the import
 * can turn it off again before the customer sees a blank site.
 */
final class SiteHealth {

	/**
	 * Starts the fatal error report in a background check's answer.
	 */
	const REPORT = 'tm-php-error:';

	/**
	 * PHP errors that stop the request.
	 */
	const FATAL = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR );

	/**
	 * The fatal error the last check reported: message and declared_in; empty when none.
	 *
	 * @var array
	 */
	private $php_error = array();

	/**
	 * Checked settings of the host plugin.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Set up the check for one host plugin.
	 *
	 * @param Config $config Checked settings of the host plugin.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Whether this site can be checked at all; asked once, before anything is turned on.
	 *
	 * A firewall, a password on a staging site or a site that already fails
	 * gives no clean answer to compare with, so the check stays off there and
	 * the import runs as it would without it.
	 *
	 * @return bool
	 */
	public function usable() {
		if ( ! apply_filters( $this->config->product() . '_tm_loopback_check', true ) ) {
			return false;
		}
		$code = $this->status();
		return $code > 0 && $code < 500 && ! in_array( $code, array( 401, 403, 407 ), true );
	}

	/**
	 * Whether the site now stops with a fatal error.
	 *
	 * Only a 500 counts, and only when a second try agrees: a slow server's
	 * timeout, 502 or 503 must never turn a plugin off.
	 *
	 * @return bool
	 */
	public function broken() {
		return 500 === $this->status() && 500 === $this->status();
	}

	/**
	 * The fatal error behind the last broken() answer, when the check could see it.
	 *
	 * @return array message, declared_in; empty when unknown.
	 */
	public function php_error() {
		return $this->php_error;
	}

	/**
	 * In a background check this product started, report a fatal error back to it.
	 * Only a request carrying the check's one-time secret gets the error, never a visitor.
	 * Runs from Manager::register(), so an error that comes earlier stays unexplained.
	 *
	 * @param string $product Host product.
	 * @return void
	 */
	public static function listen( $product ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- compared with a one-time secret, not a form.
		$given = isset( $_GET['tm_check'] ) ? sanitize_text_field( wp_unslash( $_GET['tm_check'] ) ) : '';
		$token = '' !== $given ? get_transient( $product . '_tm_check' ) : false;
		if ( ! is_string( $token ) || ! hash_equals( $token, $given ) ) {
			return;
		}
		// Core's handler would exit before the report is printed.
		add_filter( 'wp_should_handle_php_error', '__return_false' );
		register_shutdown_function( array( __CLASS__, 'report' ) );
	}

	/**
	 * Shutdown function of listen(): print the fatal error and where the clashing code came from.
	 *
	 * @return void
	 */
	public static function report() {
		$error = error_get_last();
		if ( ! $error || ! in_array( $error['type'], self::FATAL, true ) ) {
			return;
		}
		if ( ! headers_sent() ) {
			status_header( 500 );
		}
		echo self::REPORT . wp_json_encode( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON for the site's own check, never shown in a browser.
			array(
				'message'     => $error['message'],
				'declared_in' => Run::declared_in( $error['message'] ),
			)
		);
	}

	/**
	 * Load admin-ajax.php the way a visitor would: every active plugin and the
	 * theme's functions.php run, and no page cache answers for it.
	 *
	 * @return int HTTP status, or 0 when there was no answer.
	 */
	private function status() {
		$token = wp_generate_password( 32, false );
		set_transient( $this->config->product() . '_tm_check', $token, MINUTE_IN_SECONDS );
		// WordPress's own file-edit check: it reports an error that stops PHP before we listen.
		$scrape_key   = md5( $token );
		$scrape_nonce = wp_generate_password( 32, false );
		set_transient( 'scrape_key_' . $scrape_key, $scrape_nonce, MINUTE_IN_SECONDS );
		$response = wp_remote_get(
			add_query_arg(
				array(
					'tm_check'        => $token,
					'wp_scrape_key'   => $scrape_key,
					'wp_scrape_nonce' => $scrape_nonce,
				),
				admin_url( 'admin-ajax.php' )
			),
			array(
				'timeout'     => 10,
				'redirection' => 0,
				// Core's own loopback checks skip verification for the site's own address (class-wp-site-health.php).
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
				'user-agent'  => $this->config->product() . '-site-templates',
			)
		);
		delete_transient( $this->config->product() . '_tm_check' );
		delete_transient( 'scrape_key_' . $scrape_key );
		$this->php_error = array();
		if ( is_wp_error( $response ) ) {
			return 0;
		}
		$body = (string) wp_remote_retrieve_body( $response );
		$at   = strrpos( $body, self::REPORT );
		if ( false !== $at ) {
			$report = json_decode( substr( $body, $at + strlen( self::REPORT ) ), true );
			if ( is_array( $report ) && isset( $report['message'], $report['declared_in'] ) ) {
				$this->php_error = array(
					'message'     => (string) $report['message'],
					'declared_in' => (string) $report['declared_in'],
				);
			}
		}
		if ( ! $this->php_error ) {
			$this->php_error = self::wordpress_report( $body, $scrape_key );
		}
		return (int) wp_remote_retrieve_response_code( $response );
	}

	/**
	 * Read the fatal error from WordPress's file-edit check in a reply.
	 *
	 * It gives no first declarer, so that is looked up here, where the plugins
	 * already on are loaded. Failing that, the file that stopped PHP: when the
	 * new code came first, that is the other plugin.
	 *
	 * @param string $body Reply body.
	 * @param string $key  Scrape key sent with the request.
	 * @return array message, declared_in; empty when there is no error.
	 */
	private static function wordpress_report( $body, $key ) {
		$start = "###### wp_scraping_result_start:$key ######";
		$at    = strpos( $body, $start );
		$end   = strpos( $body, "###### wp_scraping_result_end:$key ######" );
		if ( false === $at || false === $end ) {
			return array();
		}
		$error = json_decode( trim( substr( $body, $at + strlen( $start ), $end - $at - strlen( $start ) ) ), true );
		if ( ! is_array( $error ) || ! isset( $error['message'] ) ) {
			return array();
		}
		$declared_in = Run::declared_in( (string) $error['message'] );
		if ( '' === $declared_in && ! empty( $error['file'] ) ) {
			// WordPress strips ABSPATH from the path it reports.
			$declared_in = ABSPATH . ltrim( (string) $error['file'], '/' );
		}
		return array(
			'message'     => (string) $error['message'],
			'declared_in' => $declared_in,
		);
	}
}
