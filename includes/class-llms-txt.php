<?php
/**
 * Serves /llms.txt.
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Basic fix "llms". No file and no rewrite rule: turning it off leaves nothing behind.
 */
class Dyneoz_Geo_Llms_Txt {

	/**
	 * Adds the hook.
	 */
	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'serve' ) );
	}

	/**
	 * Answers /llms.txt.
	 *
	 * @param WP $wp Current request.
	 */
	public static function serve( $wp ) {
		if ( 'llms.txt' !== $wp->request || ! Dyneoz_Geo_Settings::fix_enabled( 'llms' ) ) {
			return;
		}
		Dyneoz_Geo_Visits::count_robot();
		$custom = Dyneoz_Geo_Settings::all()['llms'];
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		echo wp_strip_all_tags( '' === $custom ? self::generate() : $custom ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text.
		exit;
	}

	/**
	 * Automatic content: name, description, key pages, latest posts.
	 *
	 * @return string
	 */
	public static function generate() {
		$business = Dyneoz_Geo_Settings::business();
		$hidden   = array_map( 'absint', array( get_option( 'wp_page_for_privacy_policy' ), get_option( 'woocommerce_cart_page_id' ), get_option( 'woocommerce_checkout_page_id' ), get_option( 'woocommerce_myaccount_page_id' ) ) );
		$text     = "# {$business['name']}\n";
		$text    .= $business['description'] ? "\n> {$business['description']}\n" : '';
		$text    .= $business['sector'] ? "\n{$business['sector']}\n" : '';
		$lines    = '';
		foreach ( $business['services'] as $service ) {
			$lines .= "- {$service['name']}" . ( $service['details'] ? ": {$service['details']}" : '' ) . "\n";
		}
		$text    .= $lines ? "\n## " . __( 'What we offer', 'dyneoz-wordsearch-ai' ) . "\n\n$lines" : '';
		$sections = array(
			'page' => __( 'Key pages', 'dyneoz-wordsearch-ai' ),
			'post' => __( 'Latest articles', 'dyneoz-wordsearch-ai' ),
		);
		foreach ( $sections as $type => $title ) {
			$posts = get_posts(
				array(
					'post_type'    => $type,
					'numberposts'  => 'page' === $type ? 30 : 10,
					'orderby'      => 'page' === $type ? 'menu_order title' : 'date',
					'order'        => 'page' === $type ? 'ASC' : 'DESC',
					'has_password' => false,
				)
			);
			$lines = '';
			foreach ( $posts as $post ) {
				if ( ! in_array( $post->ID, $hidden, true ) ) {
					$name   = Dyneoz_Geo_Plugin::title( $post );
					$lines .= "- [$name](" . get_permalink( $post ) . ")\n";
				}
			}
			$text .= $lines ? "\n## $title\n\n$lines" : '';
		}
		return $text;
	}
}
