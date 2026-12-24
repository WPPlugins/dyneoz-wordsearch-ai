<?php
/**
 * Puts a new version of a page live, and the old one back.
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Changes to the content of pages. Nothing here runs without the owner's approval.
 */
class Dyneoz_Geo_Revisions {

	const BEFORE = '_dyneoz_geo_before';

	/**
	 * Text blocks our service writes. Any other block must already be in the page, word for word.
	 */
	const TEXT_BLOCK = '~^<!-- /?wp:(paragraph|heading|list|list-item|table|wordsearch-ai/faq)( \{[^<>]*\})? -->$~';

	/**
	 * Removes anything dangerous that was not already in the page.
	 *
	 * @param string $content  New version.
	 * @param string $original Current version.
	 * @return string
	 */
	public static function clean( $content, $original ) {
		$safe = '';
		foreach ( preg_split( '~(<!-- /?wp:.*?-->|\n\s*\n)~s', $content, -1, PREG_SPLIT_DELIM_CAPTURE ) as $piece ) {
			$known = '' === trim( $piece ) || false !== strpos( $original, trim( $piece ) );
			if ( ! $known ) {
				$comment = 0 === strpos( $piece, '<!-- ' );
				$piece   = $comment && preg_match( self::TEXT_BLOCK, $piece ) ? $piece : wp_kses_post( $comment ? '' : $piece );
			}
			$safe .= $piece;
		}
		return $safe;
	}

	/**
	 * Whether every block is complete.
	 *
	 * @param string $content Content.
	 * @return bool
	 */
	public static function is_intact( $content ) {
		$end = '<!-- /wp:';
		return substr_count( serialize_blocks( parse_blocks( $content ) ), $end ) === substr_count( $content, $end )
			&& ! self::has_leftovers( parse_blocks( $content ) );
	}

	/**
	 * Whether a block mark is left in the text.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return bool
	 */
	private static function has_leftovers( array $blocks ) {
		foreach ( $blocks as $block ) {
			if ( preg_match( '~<!-- /?wp:~', implode( '', array_filter( $block['innerContent'] ) ) ) || self::has_leftovers( $block['innerBlocks'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Puts a new version live. The old one is kept.
	 *
	 * @param WP_Post $post    Page.
	 * @param string  $content New content.
	 * @return true|WP_Error
	 */
	public static function publish( $post, $content ) {
		if ( ! self::is_intact( $content ) ) {
			return new WP_Error( 'broken', __( 'This version would break your page, so we left your page as it is.', 'dyneoz-wordsearch-ai' ), array( 'status' => 400 ) );
		}
		wp_save_post_revision( $post->ID );
		update_post_meta( $post->ID, self::BEFORE, wp_slash( $post->post_content ) );
		return self::save( $post->ID, $content );
	}

	/**
	 * Puts the old version back, exactly as it was.
	 *
	 * @param WP_Post $post Page.
	 * @return true|WP_Error
	 */
	public static function restore( $post ) {
		wp_save_post_revision( $post->ID );
		$result = self::save( $post->ID, (string) get_post_meta( $post->ID, self::BEFORE, true ) );
		if ( true === $result ) {
			delete_post_meta( $post->ID, self::BEFORE );
		}
		return $result;
	}

	/**
	 * Saves a page and empties its cache.
	 *
	 * @param int    $id      Page.
	 * @param string $content Content.
	 * @return true|WP_Error
	 */
	private static function save( $id, $content ) {
		$result = wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => wp_slash( $content ),
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		// WP Rocket, W3 Total Cache, WP Super Cache, then LiteSpeed Cache.
		foreach ( array( 'rocket_clean_post', 'w3tc_flush_post', 'wp_cache_post_change' ) as $purge ) {
			if ( function_exists( $purge ) ) {
				$purge( $id );
			}
		}
		do_action( 'litespeed_purge_post', $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Hook of LiteSpeed Cache.
		return true;
	}
}
