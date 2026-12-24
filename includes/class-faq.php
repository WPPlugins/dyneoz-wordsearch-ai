<?php
/**
 * Questions and answers added to improved pages.
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plain headings and paragraphs in the page, plus their structured data.
 */
class Dyneoz_Geo_Faq {

	const BLOCK = '~\s*<!-- wp:wordsearch-ai/faq .*?<!-- /wp:wordsearch-ai/faq -->|\s*<div class="wp-block-wordsearch-ai-faq">.*?</div>~s';

	/**
	 * Adds the hook.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the block.
	 */
	public static function register() {
		$asset = require plugin_dir_path( DYNEOZ_GEO_FILE ) . 'admin/build/faq.asset.php';
		wp_register_script( 'wordsearch-ai-editor', plugin_dir_url( DYNEOZ_GEO_FILE ) . 'admin/build/faq.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'wordsearch-ai-editor', 'dyneoz-wordsearch-ai', plugin_dir_path( DYNEOZ_GEO_FILE ) . 'languages' );
		register_block_type( plugin_dir_path( DYNEOZ_GEO_FILE ) . 'blocks/faq' );
	}

	/**
	 * A page without our questions and answers.
	 *
	 * @param string $content Page content.
	 * @return string
	 */
	public static function remove( $content ) {
		return (string) preg_replace( self::BLOCK, '', $content );
	}

	/**
	 * Adds questions and answers at the end of a page.
	 *
	 * @param string $content Page content.
	 * @param array  $faq     Items with a question (q) and an answer (a).
	 * @param string $locale  Language of the page, not of the user.
	 * @return string
	 */
	public static function append( $content, array $faq, $locale ) {
		if ( ! $faq ) {
			return $content;
		}
		$switched = switch_to_locale( $locale );
		$items    = array( array( 'h2', __( 'Frequently asked questions', 'dyneoz-wordsearch-ai' ) ) );
		if ( $switched ) {
			restore_previous_locale();
		}
		foreach ( $faq as $item ) {
			$items[] = array( 'h3', $item['q'] );
			$items[] = array( 'p', $item['a'] );
		}
		$blocks = has_blocks( $content );
		$html   = '';
		foreach ( $items as $item ) {
			list( $tag, $text ) = array( $item[0], str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_html( $item[1] ) ) );
			if ( ! $blocks ) {
				$html .= "<$tag>$text</$tag>\n";
			} elseif ( 'p' === $tag ) {
				$html .= "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->\n\n";
			} else {
				$html .= '<!-- wp:heading ' . ( 'h3' === $tag ? '{"level":3} ' : '' ) . "-->\n<$tag class=\"wp-block-heading\">$text</$tag>\n<!-- /wp:heading -->\n\n";
			}
		}
		$html = '<div class="wp-block-wordsearch-ai-faq">' . trim( $html ) . '</div>';
		return trim( $content ) . "\n\n" . ( $blocks ? "<!-- wp:wordsearch-ai/faq -->\n$html\n<!-- /wp:wordsearch-ai/faq -->" : $html );
	}

	/**
	 * Structured data of the questions shown on a page.
	 *
	 * @param string $content Page content.
	 * @return array Empty without questions.
	 */
	public static function schema( $content ) {
		if ( false === strpos( $content, 'wp-block-wordsearch-ai-faq' ) || ! preg_match( '~<div class="wp-block-wordsearch-ai-faq">.*?</div>~s', $content, $found ) ) {
			return array();
		}
		preg_match_all( '~<h3[^>]*>(.*?)</h3>(.*?)(?=<h3|</div>)~s', $found[0], $items, PREG_SET_ORDER );
		$questions = array();
		foreach ( $items as $item ) {
			$questions[] = array(
				'@type'          => 'Question',
				'name'           => self::text( $item[1] ),
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => self::text( $item[2] ),
				),
			);
		}
		return $questions ? array(
			'@type'      => 'FAQPage',
			'mainEntity' => $questions,
		) : array();
	}

	/**
	 * Visible text.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function text( $html ) {
		return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}
}
