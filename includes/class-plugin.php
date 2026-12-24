<?php
/**
 * Starts the plugin.
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin menu, scripts and shared hooks.
 */
class Dyneoz_Geo_Plugin {

	const CAPABILITY = 'manage_options';

	/**
	 * Adds every hook.
	 */
	public static function init() {
		Dyneoz_Geo_Robots::init();
		Dyneoz_Geo_Llms_Txt::init();
		Dyneoz_Geo_Schema::init();
		Dyneoz_Geo_Faq::init();
		Dyneoz_Geo_Jobs::init();
		Dyneoz_Geo_Rest::init();
		Dyneoz_Geo_Visits::init();
		Dyneoz_Geo_Indexnow::init();
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( 'Dyneoz_Geo_Log', 'install' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DYNEOZ_GEO_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Adds the menu.
	 */
	public static function menu() {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Icon.
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M4 1h12a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3H4a3 3 0 0 1-3-3V4a3 3 0 0 1 3-3Zm1 4v2h10V5Zm0 4v2h7V9Zm0 4v2h10v-2Z"/></svg>' );
		// Pages waiting for a decision, shown like the comments to approve.
		$reviews = (int) get_option( 'dyneoz_geo_reviews' );
		$bubble  = $reviews ? sprintf( ' <span class="awaiting-mod">%s</span>', number_format_i18n( $reviews ) ) : '';
		$hook    = add_menu_page( 'Wordsearch AI', 'Wordsearch AI' . $bubble, self::CAPABILITY, 'wordsearch-ai', array( __CLASS__, 'page' ), $icon, 81 );
		add_action( 'load-' . $hook, array( __CLASS__, 'load' ) );
	}

	/**
	 * Prepares the screen: end of the one-click connection, then scripts.
	 */
	public static function load() {
		// The nonce travels in the "state" parameter.
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		if ( $code ) {
			$result = wp_verify_nonce( $state, 'dyneoz_geo_connect' ) ? Dyneoz_Geo_Api_Client::connect_with_code( $code ) : false;
			wp_safe_redirect( admin_url( 'admin.php?page=wordsearch-ai' . ( true === $result ? '' : '&connection=failed' ) ) );
			exit;
		}
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Loads the screen's script and style.
	 */
	public static function assets() {
		$asset = require plugin_dir_path( DYNEOZ_GEO_FILE ) . 'admin/build/index.asset.php';
		$url   = plugin_dir_url( DYNEOZ_GEO_FILE ) . 'admin/build/';
		wp_enqueue_script( 'wordsearch-ai-admin', $url . 'index.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'wordsearch-ai-admin', 'dyneoz-wordsearch-ai', plugin_dir_path( DYNEOZ_GEO_FILE ) . 'languages' );
		wp_enqueue_style( 'wordsearch-ai-admin', $url . 'index.css', array( 'wp-components' ), $asset['version'] );
		wp_style_add_data( 'wordsearch-ai-admin', 'rtl', 'replace' );
	}

	/**
	 * Page title as plain text: WordPress turns quotes into entities (&#8217;) that would show as is.
	 *
	 * @param int|WP_Post $post Post.
	 * @return string
	 */
	public static function title( $post ) {
		return html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Prints the screen.
	 */
	public static function page() {
		echo '<div class="wrap wsai-wrap"><h1 class="screen-reader-text">Wordsearch AI</h1><div id="wordsearch-ai-admin"></div></div>';
	}

	/**
	 * Adds a link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=wordsearch-ai' ) ), esc_html__( 'Open', 'dyneoz-wordsearch-ai' ) ) );
		return $links;
	}

	/**
	 * Suggests a paragraph for the privacy policy.
	 */
	public static function privacy() {
		wp_add_privacy_policy_content(
			'Wordsearch AI',
			wp_kses_post( wpautop( __( 'This website uses Wordsearch AI, run by Dyneoz LLC, to help AI tools understand its public pages. Wordsearch AI receives no data about visitors or customers. To measure its results, it counts on this website, without cookies or personal data, the pages read by AI tools and the visits that come from AI assistants.', 'dyneoz-wordsearch-ai' ) ) )
		);
	}
}
