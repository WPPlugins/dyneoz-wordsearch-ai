<?php
/**
 * Fix "indexnow": tells Bing and the other IndexNow engines about new and updated pages,
 * and dates the pages of the WordPress sitemap.
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * IndexNow sends only public addresses of this site, to api.indexnow.org.
 */
class Dyneoz_Geo_Indexnow {

	const CRON     = 'dyneoz_geo_indexnow';
	const QUEUE    = 'dyneoz_geo_indexnow_queue';
	const KEY      = 'dyneoz_geo_indexnow_key';
	const ENDPOINT = 'https://api.indexnow.org/indexnow';

	/**
	 * Adds the hooks.
	 */
	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'serve_key' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'changed' ), 10, 3 );
		add_action( self::CRON, array( __CLASS__, 'send' ) );
		add_filter( 'wp_sitemaps_posts_entry', array( __CLASS__, 'lastmod' ), 10, 2 );
	}

	/**
	 * Key of this site, created on first use.
	 *
	 * @return string
	 */
	public static function key() {
		$key = (string) get_option( self::KEY );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = bin2hex( random_bytes( 16 ) );
			update_option( self::KEY, $key, false );
		}
		return $key;
	}

	/**
	 * Answers /{key}.txt, which proves to the engines that the site sends its own addresses.
	 *
	 * @param WP $wp Current request.
	 */
	public static function serve_key( $wp ) {
		if ( ! Dyneoz_Geo_Settings::fix_enabled( 'indexnow' ) || self::key() . '.txt' !== $wp->request ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		echo esc_html( self::key() );
		exit;
	}

	/**
	 * Queues a public post when it is published, updated or removed.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public static function changed( $new_status, $old_status, $post ) {
		if ( ! Dyneoz_Geo_Settings::fix_enabled( 'indexnow' ) || ! get_option( 'blog_public' ) || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
			return;
		}
		$type = get_post_type_object( $post->post_type );
		if ( ! $type || ! $type->public || ! empty( $post->post_password ) ) {
			return;
		}
		$url = get_permalink( $post );
		if ( $url ) {
			self::queue( $url );
		}
	}

	/**
	 * Adds an address to the next sending, a minute later, so that a burst of changes goes in one call.
	 *
	 * @param string $url Address of this site.
	 */
	public static function queue( $url ) {
		$queue   = (array) get_option( self::QUEUE, array() );
		$queue[] = $url;
		update_option( self::QUEUE, array_slice( array_values( array_unique( $queue ) ), -1000 ), false );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON );
		}
	}

	/**
	 * Sends the waiting addresses. A refused call is not repeated: the sitemap stays the safety net.
	 *
	 * @return int|null HTTP status, or null when nothing was sent.
	 */
	public static function send() {
		$queue = (array) get_option( self::QUEUE, array() );
		delete_option( self::QUEUE );
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		$urls = array_values(
			array_filter(
				$queue,
				static function ( $url ) use ( $home ) {
					return is_string( $url ) && wp_parse_url( $url, PHP_URL_HOST ) === $home;
				}
			)
		);
		if ( ! $urls || ! Dyneoz_Geo_Settings::fix_enabled( 'indexnow' ) ) {
			return null;
		}
		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode(
					array(
						'host'        => $home,
						'key'         => self::key(),
						'keyLocation' => home_url( '/' . self::key() . '.txt' ),
						'urlList'     => $urls,
					)
				),
			)
		);
		return is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	}

	/**
	 * Adds the date of the last change to each page of the WordPress sitemap.
	 *
	 * @param array   $entry Sitemap entry.
	 * @param WP_Post $post  Post.
	 * @return array
	 */
	public static function lastmod( $entry, $post ) {
		if ( Dyneoz_Geo_Settings::fix_enabled( 'indexnow' ) && $post instanceof WP_Post ) {
			$entry['lastmod'] = get_post_modified_time( DATE_W3C, true, $post );
		}
		return $entry;
	}
}
