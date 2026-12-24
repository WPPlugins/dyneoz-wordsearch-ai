<?php
/**
 * Calls to the Wordsearch AI service.
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * API client. Nothing is sent before the site owner connects the site.
 */
class Dyneoz_Geo_Api_Client {

	/**
	 * Domain of this site.
	 *
	 * @return string
	 */
	public static function domain() {
		return (string) wp_parse_url( get_option( 'home' ), PHP_URL_HOST );
	}

	/**
	 * Calls the API.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path after /v1.
	 * @param array|null $body   JSON body.
	 * @param string     $key    API key. Default: the saved one.
	 * @return array|WP_Error
	 */
	public static function request( $method, $path, $body = null, $key = '' ) {
		$response = wp_remote_request(
			DYNEOZ_GEO_API_URL . '/v1' . $path,
			array(
				'method'  => $method,
				'timeout' => 15,
				'headers' => array(
					'Accept-Language'         => str_replace( '_', '-', get_user_locale() ),
					'Authorization'           => 'Bearer ' . ( $key ? $key : Dyneoz_Geo_Settings::api_key() ),
					'Content-Type'            => 'application/json',
					'X-Dyneoz-Site'           => self::domain(),
					'X-Dyneoz-Plugin-Version' => DYNEOZ_GEO_VERSION,
				),
				'body'    => null === $body ? null : wp_json_encode( $body ),
			)
		);
		$data     = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'unreachable', __( "We couldn't reach Wordsearch AI. Try again in a few minutes.", 'dyneoz-wordsearch-ai' ), array( 'status' => 502 ) );
		}
		if ( wp_remote_retrieve_response_code( $response ) >= 400 ) {
			return new WP_Error( sanitize_key( $data['error']['code'] ?? 'error' ), sanitize_text_field( $data['error']['message'] ?? '' ), array( 'status' => 400 ) );
		}
		return $data;
	}

	/**
	 * List of AI crawlers, score weights and help texts. Refreshed once a day when the site is connected.
	 *
	 * @return array
	 */
	public static function config() {
		$cache  = 'dyneoz_geo_config_' . get_user_locale();
		$config = get_transient( $cache );
		if ( ! is_array( $config ) && Dyneoz_Geo_Settings::api_key() ) {
			$config = self::request( 'GET', '/config' );
			if ( ! is_wp_error( $config ) && is_array( $config ) ) {
				set_transient( $cache, $config, DAY_IN_SECONDS );
				// An empty or missing list would stop letting AI crawlers in: keep the previous one.
				if ( ! empty( $config['ai_bots'] ) && is_array( $config['ai_bots'] ) ) {
					update_option( 'dyneoz_geo_bots', array_values( array_map( 'sanitize_text_field', $config['ai_bots'] ) ), false );
				}
			}
		}
		return is_array( $config ) ? $config : array();
	}

	/**
	 * AI crawlers to let in. No network call: used on public pages.
	 *
	 * @return string[]
	 */
	public static function bots() {
		$default = array( 'OAI-SearchBot', 'ChatGPT-User', 'GPTBot', 'PerplexityBot', 'Perplexity-User', 'Claude-SearchBot', 'Claude-User', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended' );
		return (array) get_option( 'dyneoz_geo_bots', $default );
	}

	/**
	 * Where the "Connect" button leads.
	 *
	 * @return string
	 */
	public static function connect_url() {
		return DYNEOZ_GEO_SITE_URL . '/connect?' . http_build_query(
			array(
				'site'     => self::domain(),
				'callback' => admin_url( 'admin.php?page=wordsearch-ai' ),
				'state'    => wp_create_nonce( 'dyneoz_geo_connect' ),
			)
		);
	}

	/**
	 * Exchanges the single-use code received after the "Connect" button.
	 *
	 * @param string $code Code.
	 * @return true|WP_Error
	 */
	public static function connect_with_code( $code ) {
		$result = self::request(
			'POST',
			'/connect/exchange',
			array(
				'code' => $code,
				'site' => self::domain(),
			),
			'none'
		);
		return is_wp_error( $result ) ? $result : self::connect_with_key( (string) $result['api_key'] );
	}

	/**
	 * Checks a key, then saves it.
	 *
	 * @param string $key API key.
	 * @return true|WP_Error
	 */
	public static function connect_with_key( $key ) {
		$site = self::request( 'POST', '/sites', array( 'wp_version' => get_bloginfo( 'version' ) ), $key );
		if ( is_wp_error( $site ) ) {
			return $site;
		}
		$account = self::request( 'GET', '/me', null, $key );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		Dyneoz_Geo_Settings::update(
			array(
				'api_key' => Dyneoz_Geo_Settings::encrypt( $key ),
				'site_id' => sanitize_text_field( $site['site_id'] ),
				'email'   => sanitize_email( $account['email'] ),
			)
		);
		Dyneoz_Geo_Log::add( 'connected' );
		return true;
	}
}
