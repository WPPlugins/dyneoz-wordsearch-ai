<?php
/**
 * Lets AI crawlers in through robots.txt.
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Basic fix "robots". A real robots.txt file is never changed.
 */
class Dyneoz_Geo_Robots {

	/**
	 * Adds the hook.
	 */
	public static function init() {
		add_filter( 'robots_txt', array( __CLASS__, 'filter' ), 99, 2 );
	}

	/**
	 * Adds the rules to the file WordPress generates.
	 *
	 * @param string $output    Current content.
	 * @param mixed  $is_public Whether search engines are welcome.
	 * @return string
	 */
	public static function filter( $output, $is_public ) {
		return $is_public && Dyneoz_Geo_Settings::fix_enabled( 'robots' ) ? rtrim( $output ) . "\n\n" . self::rules( $output ) : $output;
	}

	/**
	 * Rules to add. A crawler with its own rules ignores those for "*": they are repeated, except a full ban.
	 *
	 * @param string $robots Current content of robots.txt.
	 * @return string
	 */
	public static function rules( $robots ) {
		$lines = array( '# Wordsearch AI' );
		foreach ( Dyneoz_Geo_Api_Client::bots() as $bot ) {
			$lines[] = 'User-agent: ' . $bot;
		}
		$lines[] = 'Allow: /';
		foreach ( self::groups( $robots )['*'] ?? array() as $rule ) {
			if ( '' !== $rule[1] && ! self::is_home( $rule[1] ) ) {
				$lines[] = ( $rule[0] ? 'Allow: ' : 'Disallow: ' ) . $rule[1];
			}
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Crawlers that may not read the home page (RFC 9309).
	 *
	 * @param string   $robots Content of robots.txt.
	 * @param string[] $bots   Crawlers to look for.
	 * @return string[]
	 */
	public static function blocked( $robots, array $bots ) {
		$groups = self::groups( $robots );
		return array_values(
			array_filter(
				$bots,
				static function ( $bot ) use ( $groups ) {
					$best = array( 0, true );
					foreach ( $groups[ strtolower( $bot ) ] ?? $groups['*'] ?? array() as $rule ) {
						// The longest path wins. Allow wins a draw.
						if ( self::is_home( $rule[1] ) ) {
							$best = max( $best, array( strlen( $rule[1] ), $rule[0] ) );
						}
					}
					return ! $best[1];
				}
			)
		);
	}

	/**
	 * Whether a path pattern covers the home page.
	 *
	 * @param string $path Path pattern.
	 * @return bool
	 */
	private static function is_home( $path ) {
		return in_array( $path, array( '/', '/*', '/$', '*' ), true );
	}

	/**
	 * Rules of each crawler.
	 *
	 * @param string $robots Content of robots.txt.
	 * @return array<string, array> Crawler => list of [allowed, path].
	 */
	private static function groups( $robots ) {
		$groups   = array();
		$agents   = array();
		$in_rules = false;
		foreach ( preg_split( '/\R/', $robots ) as $line ) {
			$parts = explode( ':', explode( '#', $line, 2 )[0], 2 );
			$field = strtolower( trim( $parts[0], " \t\xEF\xBB\xBF" ) );
			$value = trim( $parts[1] ?? '' );
			if ( 'user-agent' === $field ) {
				$agents           = $in_rules ? array() : $agents;
				$in_rules         = false;
				$agent            = strtolower( $value );
				$agents[]         = $agent;
				$groups[ $agent ] = $groups[ $agent ] ?? array();
			} elseif ( 'allow' === $field || 'disallow' === $field ) {
				$in_rules = true;
				foreach ( $agents as $agent ) {
					$groups[ $agent ][] = array( 'allow' === $field, $value );
				}
			}
		}
		return $groups;
	}
}
