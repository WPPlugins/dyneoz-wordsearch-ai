<?php
/**
 * Counts the pages AI tools read and the visitors they send. Everything stays on this site.
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own table of counters.

/**
 * Table {prefix}dyneoz_geo_visits: one counter per day, kind, AI and page. No IP address, no cookie.
 */
class Dyneoz_Geo_Visits {

	const DB_VERSION = '1';
	const KEEP_DAYS  = 90;

	// Visits counted in one hour at most, for the whole site.
	const HOURLY_LIMIT = 500;

	/**
	 * Words in the user agent of each AI's robots.
	 */
	const ROBOTS = array(
		'ChatGPT'    => array( 'gptbot', 'oai-searchbot', 'chatgpt-user' ),
		'Perplexity' => array( 'perplexitybot', 'perplexity-user' ),
		'Claude'     => array( 'claudebot', 'claude-user', 'claude-searchbot', 'anthropic-ai' ),
		'Mistral'    => array( 'mistralai-user' ),
		'Meta AI'    => array( 'meta-externalagent', 'meta-externalfetcher' ),
		'DuckDuckGo' => array( 'duckassistbot' ),
	);

	/**
	 * Addresses visitors come from, and utm_source values the assistants add to their links.
	 */
	const ASSISTANTS = array(
		'ChatGPT'    => array( 'chatgpt.com', 'chat.openai.com' ),
		'Perplexity' => array( 'perplexity.ai', 'www.perplexity.ai' ),
		'Claude'     => array( 'claude.ai' ),
		'Gemini'     => array( 'gemini.google.com' ),
		'Copilot'    => array( 'copilot.microsoft.com' ),
		'Mistral'    => array( 'chat.mistral.ai' ),
		'Meta AI'    => array( 'www.meta.ai', 'meta.ai' ),
	);

	/**
	 * Adds the hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'install' ) );
		add_action( 'template_redirect', array( __CLASS__, 'count_robot' ), 0 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'script' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'route' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'dyneoz_geo_visits';
	}

	/**
	 * Creates the table when it is missing.
	 */
	public static function install() {
		global $wpdb;
		if ( get_option( 'dyneoz_geo_visits_db' ) === self::DB_VERSION ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
			day date NOT NULL,
			kind varchar(10) NOT NULL,
			source varchar(20) NOT NULL,
			path varchar(191) NOT NULL,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (day,kind,source,path)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( 'dyneoz_geo_visits_db', self::DB_VERSION, false );
	}

	/**
	 * Name of the AI behind a user agent, or an empty string.
	 *
	 * @param string $agent User agent.
	 * @return string
	 */
	public static function robot( $agent ) {
		$agent = strtolower( $agent );
		foreach ( self::ROBOTS as $name => $words ) {
			foreach ( $words as $word ) {
				if ( false !== strpos( $agent, $word ) ) {
					return $name;
				}
			}
		}
		return '';
	}

	/**
	 * Name of the assistant behind an address or a utm_source value, or an empty string.
	 *
	 * @param string $value Address of the previous page, or utm_source.
	 * @return string
	 */
	public static function assistant( $value ) {
		$value = strtolower( trim( $value ) );
		$host  = wp_parse_url( $value, PHP_URL_HOST );
		$host  = is_string( $host ) ? $host : $value;
		foreach ( self::ASSISTANTS as $name => $hosts ) {
			if ( in_array( $host, $hosts, true ) ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * Path of a page, without its query string, cut to fit the table.
	 *
	 * @param string $path Path or address.
	 * @return string
	 */
	public static function clean_path( $path ) {
		$path = (string) wp_parse_url( $path, PHP_URL_PATH );
		$path = '/' . ltrim( sanitize_text_field( rawurldecode( $path ) ), '/' );
		return function_exists( 'mb_substr' ) ? mb_substr( $path, 0, 191 ) : substr( $path, 0, 191 );
	}

	/**
	 * Adds one to a counter.
	 *
	 * @param string $kind   read or visit.
	 * @param string $source Name of the AI.
	 * @param string $path   Page.
	 */
	public static function add( $kind, $source, $path ) {
		global $wpdb;
		if ( get_option( 'dyneoz_geo_visits_db' ) !== self::DB_VERSION ) {
			return;
		}
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (day, kind, source, path, hits) VALUES (%s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE hits = hits + 1',
				self::table(),
				gmdate( 'Y-m-d' ),
				$kind,
				$source,
				self::clean_path( $path )
			)
		);
		if ( 1 === wp_rand( 1, 500 ) ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table(), gmdate( 'Y-m-d', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) );
		}
	}

	/**
	 * Counts a page read by an AI robot. Pages served by a cache plugin are not seen.
	 */
	public static function count_robot() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$name  = self::robot( $agent );
		if ( '' !== $name ) {
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
			self::add( 'read', $name, $uri );
		}
	}

	/**
	 * Small script that reports a visitor sent by an assistant. It works with cache plugins.
	 */
	public static function script() {
		$file = plugin_dir_path( DYNEOZ_GEO_FILE ) . 'front/visits.js';
		wp_enqueue_script(
			'wordsearch-ai-visits',
			plugin_dir_url( DYNEOZ_GEO_FILE ) . 'front/visits.js',
			array(),
			DYNEOZ_GEO_VERSION . '-' . ( is_readable( $file ) ? filemtime( $file ) : '' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script( 'wordsearch-ai-visits', 'dyneozGeoVisits', array( 'url' => esc_url_raw( rest_url( 'dyneoz-geo/v1/visit' ) ) ) );
	}

	/**
	 * Public route the script calls.
	 */
	public static function route() {
		register_rest_route(
			'dyneoz-geo/v1',
			'/visit',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'count_visit' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'from' => array(
						'type'     => 'string',
						'required' => true,
					),
					'path' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Counts one visitor sent by an assistant. A fixed number per hour at most for the whole site, so that nobody can inflate the numbers. Nothing about the visitor is read or stored.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function count_visit( $request ) {
		$name = self::assistant( (string) $request['from'] );
		if ( '' === $name ) {
			return new WP_REST_Response( null, 204 );
		}
		$key  = 'dyneoz_geo_v_' . gmdate( 'YmdH' );
		$seen = (int) get_transient( $key );
		if ( $seen < self::HOURLY_LIMIT ) {
			set_transient( $key, $seen + 1, HOUR_IN_SECONDS );
			self::add( 'visit', $name, (string) $request['path'] );
		}
		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Totals of the last 30 days, with the 30 days before for comparison.
	 *
	 * @return array
	 */
	public static function summary() {
		global $wpdb;
		$empty = array(
			'ready'   => get_option( 'dyneoz_geo_visits_db' ) === self::DB_VERSION,
			'reads'   => 0,
			'visits'  => 0,
			'before'  => array(
				'reads'  => 0,
				'visits' => 0,
			),
			'sources' => array(),
			'pages'   => array(),
		);
		if ( ! $empty['ready'] ) {
			return $empty;
		}
		$start = gmdate( 'Y-m-d', time() - 29 * DAY_IN_SECONDS );
		$past  = gmdate( 'Y-m-d', time() - 59 * DAY_IN_SECONDS );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT kind, source, SUM(hits) AS hits FROM %i WHERE day >= %s GROUP BY kind, source ORDER BY hits DESC', self::table(), $start ) );
		$older = $wpdb->get_results( $wpdb->prepare( 'SELECT kind, SUM(hits) AS hits FROM %i WHERE day >= %s AND day < %s GROUP BY kind', self::table(), $past, $start ) );
		$pages = $wpdb->get_results( $wpdb->prepare( 'SELECT path, SUM(hits) AS hits FROM %i WHERE day >= %s GROUP BY path ORDER BY hits DESC, path LIMIT 5', self::table(), $start ) );
		$sum   = $empty;
		foreach ( $rows as $row ) {
			$plural           = 'read' === $row->kind ? 'reads' : 'visits';
			$sum[ $plural ]  += (int) $row->hits;
			$sum['sources'][] = array(
				'kind'   => $row->kind,
				'source' => $row->source,
				'hits'   => (int) $row->hits,
			);
		}
		foreach ( $older as $row ) {
			$sum['before'][ 'read' === $row->kind ? 'reads' : 'visits' ] = (int) $row->hits;
		}
		foreach ( $pages as $row ) {
			$sum['pages'][] = array(
				'path' => $row->path,
				'hits' => (int) $row->hits,
			);
		}
		return $sum;
	}
}
