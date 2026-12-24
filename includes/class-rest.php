<?php
/**
 * REST routes of the admin screens.
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every route needs manage_options and the REST nonce. The API key is never sent to the browser.
 */
class Dyneoz_Geo_Rest {

	/**
	 * Adds the hook.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Declares the routes.
	 */
	public static function routes() {
		$routes = array(
			array( '/state', 'GET', 'state' ),
			array( '/settings', 'POST', 'save' ),
			array( '/diagnostic', 'POST', 'diagnose' ),
			array( '/key', 'POST', 'save_key' ),
			array( '/key', 'DELETE', 'disconnect' ),
			array( '/log', 'GET', 'log' ),
			array( '/account', 'GET', 'account' ),
			array( '/pages', 'POST', 'improve' ),
			array( '/pages/(?P<id>\d+)', 'GET', 'review' ),
			array( '/pages/(?P<id>\d+)', 'POST', 'decide' ),
			array( '/new-pages', 'GET', 'topics' ),
			array( '/new-pages', 'POST', 'write' ),
			array( '/sheet', 'POST', 'sheet' ),
			array( '/answers', 'GET', 'answers' ),
			array( '/answers', 'POST', 'ask' ),
			array( '/webmaster', 'POST', 'webmaster' ),
		);
		foreach ( $routes as $route ) {
			register_rest_route(
				'dyneoz-geo/v1',
				$route[0],
				array(
					'methods'             => $route[1],
					'callback'            => array( __CLASS__, $route[2] ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
				)
			);
		}
	}

	/**
	 * Administrators only.
	 *
	 * @return bool
	 */
	public static function allowed() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Everything the screens show.
	 *
	 * @return array
	 */
	public static function state() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		// Approving several pages in a row must not use up the 60 calls per minute of the service.
		if ( ! get_transient( 'dyneoz_geo_polled' ) ) {
			set_transient( 'dyneoz_geo_polled', 1, 4 );
			Dyneoz_Geo_Jobs::refresh();
		}
		$settings = Dyneoz_Geo_Settings::all();
		$file     = get_home_path() . 'robots.txt';
		$physical = is_readable( $file );
		$robots   = $physical ? (string) file_get_contents( $file ) : "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n"; // phpcs:ignore WordPress.WP.AlternativeFunctions -- Local file.
		return array(
			'connected'      => '' !== Dyneoz_Geo_Settings::api_key(),
			'email'          => $settings['email'],
			'connectUrl'     => Dyneoz_Geo_Api_Client::connect_url(),
			'accountUrl'     => DYNEOZ_GEO_SITE_URL . '/account',
			'business'       => Dyneoz_Geo_Settings::business(),
			'fixes'          => (object) array_filter( $settings['fixes'] ),
			'llms'           => $settings['llms'],
			'onboarded'      => $settings['onboarded'],
			'deleteData'     => $settings['delete_data'],
			'drafts'         => Dyneoz_Geo_Jobs::drafts(),
			'sheet'          => $settings['sheet_job'] ? array( 'working' => true ) : (object) $settings['sheet'],
			'seoPlugin'      => Dyneoz_Geo_Schema::seo_plugin(),
			'robotsFile'     => $physical,
			'previews'       => array(
				'robots' => Dyneoz_Geo_Robots::rules( $robots ),
				'llms'   => Dyneoz_Geo_Llms_Txt::generate(),
				'schema' => Dyneoz_Geo_Schema::encode( array( Dyneoz_Geo_Schema::organization(), Dyneoz_Geo_Schema::website() ), JSON_PRETTY_PRINT ),
			),
			'report'         => Dyneoz_Geo_Diagnostic::for_display( Dyneoz_Geo_Diagnostic::refresh() ),
			'visits'         => Dyneoz_Geo_Visits::summary(),
			'externalWeight' => (int) ( Dyneoz_Geo_Api_Client::config()['external_weight'] ?? 70 ),
		);
	}

	/**
	 * Saves the settings present in the request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array State.
	 */
	public static function save( $request ) {
		$changes = array();
		$fixes   = Dyneoz_Geo_Settings::all()['fixes'];
		foreach ( (array) $request['fixes'] as $fix => $enabled ) {
			if ( in_array( $fix, Dyneoz_Geo_Settings::FIXES, true ) && ! empty( $fixes[ $fix ] ) !== (bool) $enabled ) {
				$fixes[ $fix ]    = (bool) $enabled;
				$changes['fixes'] = $fixes;
				Dyneoz_Geo_Log::add( $enabled ? 'fix_on' : 'fix_off', $fix );
			}
		}
		if ( is_array( $request['business'] ) ) {
			$changes['business'] = Dyneoz_Geo_Settings::sanitize_business( $request['business'] );
			$changes['sheet']    = array();
		}
		if ( null !== $request['llms'] ) {
			$changes['llms'] = sanitize_textarea_field( (string) $request['llms'] );
		}
		if ( null !== $request['onboarded'] ) {
			$changes['onboarded'] = (bool) $request['onboarded'];
		}
		if ( null !== $request['deleteData'] ) {
			$changes['delete_data'] = (bool) $request['deleteData'];
		}
		if ( array_diff_key( $changes, array_flip( array( 'fixes', 'onboarded' ) ) ) ) {
			Dyneoz_Geo_Log::add( 'saved' );
		}
		Dyneoz_Geo_Settings::update( $changes );
		return self::state();
	}

	/**
	 * Runs the checks.
	 *
	 * @return array State.
	 */
	public static function diagnose() {
		Dyneoz_Geo_Diagnostic::run();
		return self::state();
	}

	/**
	 * Connects with a pasted key.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error State.
	 */
	public static function save_key( $request ) {
		$result = Dyneoz_Geo_Api_Client::connect_with_key( sanitize_text_field( $request['key'] ) );
		return is_wp_error( $result ) ? $result : self::state();
	}

	/**
	 * Forgets the key.
	 *
	 * @return array State.
	 */
	public static function disconnect() {
		Dyneoz_Geo_Settings::update(
			array(
				'api_key' => '',
				'site_id' => '',
				'email'   => '',
			)
		);
		Dyneoz_Geo_Log::add( 'disconnected' );
		return self::state();
	}

	/**
	 * What the account can still use on this site.
	 *
	 * @return array|WP_Error
	 */
	public static function account() {
		$site = self::site_request( 'GET', '' );
		if ( is_wp_error( $site ) ) {
			return $site;
		}
		$left = static function ( $type ) use ( $site ) {
			return (int) ( $site['credits'][ $type ]['balance'] ?? 0 );
		};
		return array(
			'pages'     => $left( 'page_opt' ),
			'updates'   => $left( 'page_reopt' ),
			'newPages'  => $left( 'page_new' ),
			'sheet'     => $left( 'site_schema' ),
			'answers'   => $site['ai_answers'] ?? null,
			'buyUrl'    => esc_url_raw( $site['buy_url'] ),
			'webmaster' => sanitize_email( (string) ( $site['webmaster_email'] ?? '' ) ),
		);
	}

	/**
	 * One more address that receives the reports: the webmaster or the agency. Empty to remove it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error The saved address.
	 */
	public static function webmaster( $request ) {
		$result = self::site_request( 'PUT', '/webmaster', array( 'email' => sanitize_email( (string) $request['email'] ) ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		Dyneoz_Geo_Log::add( 'saved' );
		return array( 'webmaster' => sanitize_email( (string) ( $result['webmaster_email'] ?? '' ) ) );
	}

	/**
	 * Subjects for new pages.
	 *
	 * @return array|WP_Error
	 */
	public static function topics() {
		return self::site_request( 'GET', '/topics' );
	}

	/**
	 * Asks for a new page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error State.
	 */
	public static function write( $request ) {
		$topic  = sanitize_text_field( $request['topic'] );
		$result = Dyneoz_Geo_Jobs::write( $topic );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		Dyneoz_Geo_Log::add( 'page_write', mb_substr( $topic, 0, 150 ) );
		return self::state();
	}

	/**
	 * Asks for the business sheet.
	 *
	 * @return array|WP_Error State.
	 */
	public static function sheet() {
		$job = Dyneoz_Geo_Jobs::send( 'site_sheet' );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		Dyneoz_Geo_Settings::update(
			array(
				'sheet_job' => $job,
				'sheet'     => array(),
			)
		);
		Dyneoz_Geo_Log::add( 'sheet' );
		return self::state();
	}

	/**
	 * Report on AI answers.
	 *
	 * @return array|WP_Error
	 */
	public static function answers() {
		return self::site_request( 'GET', '/citations' );
	}

	/**
	 * Prepares the questions, saves them, or starts the report.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error Report.
	 */
	public static function ask( $request ) {
		if ( is_array( $request['questions'] ) ) {
			return self::site_request( 'PUT', '/citations/questions', array( 'questions' => array_map( 'sanitize_text_field', array_slice( (array) $request['questions'], 0, 50 ) ) ) );
		}
		if ( true === $request['run'] || '1' === (string) $request['run'] ) {
			$report = self::site_request( 'POST', '/citations/run' );
			if ( ! is_wp_error( $report ) ) {
				Dyneoz_Geo_Log::add( 'report' );
			}
			return $report;
		}
		$job = Dyneoz_Geo_Jobs::send( 'questions' );
		return is_wp_error( $job ) ? $job : self::answers();
	}

	/**
	 * Call about this site.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path after the site.
	 * @param array|null $body   Data.
	 * @return array|WP_Error
	 */
	private static function site_request( $method, $path, $body = null ) {
		return Dyneoz_Geo_Api_Client::request( $method, '/sites/' . rawurlencode( Dyneoz_Geo_Settings::all()['site_id'] ) . $path, $body );
	}

	/**
	 * Sends pages to be improved.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error State, or the first error.
	 */
	public static function improve( $request ) {
		foreach ( array_filter( array_map( 'get_post', array_map( 'absint', (array) $request['ids'] ) ) ) as $post ) {
			$result = Dyneoz_Geo_Jobs::start( $post );
			if ( is_wp_error( $result ) ) {
				// translators: 1: page title, 2: reason.
				return new WP_Error( $result->get_error_code(), sprintf( __( '%1$s: %2$s', 'dyneoz-wordsearch-ai' ), Dyneoz_Geo_Plugin::title( $post ), $result->get_error_message() ), array( 'status' => 400 ) );
			}
			Dyneoz_Geo_Log::add( 'page_start', mb_substr( Dyneoz_Geo_Plugin::title( $post ), 0, 150 ) );
		}
		return self::state();
	}

	/**
	 * New version of a page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public static function review( $request ) {
		$post = get_post( (int) $request['id'] );
		return $post ? Dyneoz_Geo_Jobs::review( $post ) : new WP_Error( 'missing', __( 'There is no new version for this page.', 'dyneoz-wordsearch-ai' ), array( 'status' => 404 ) );
	}

	/**
	 * Decision about a page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error State.
	 */
	public static function decide( $request ) {
		$post = get_post( (int) $request['id'] );
		if ( ! $post || ! in_array( $request['action'], array( 'approve', 'edited', 'reject', 'retry', 'restore' ), true ) ) {
			return new WP_Error( 'invalid', __( 'There is no new version for this page.', 'dyneoz-wordsearch-ai' ), array( 'status' => 400 ) );
		}
		$result = Dyneoz_Geo_Jobs::decide( $post, $request['action'] );
		return is_wp_error( $result ) ? $result : self::state();
	}

	/**
	 * History.
	 *
	 * @return array
	 */
	public static function log() {
		return Dyneoz_Geo_Log::latest();
	}
}
