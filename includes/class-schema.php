<?php
/**
 * Structured data (JSON-LD).
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Basic fixes "schema" and "article". With an SEO plugin, its own data is completed: never a second block.
 */
class Dyneoz_Geo_Schema {

	const ORGANIZATIONS = array( 'Organization', 'LocalBusiness', 'Corporation', 'OnlineBusiness', 'OnlineStore', 'Store', 'ProfessionalService', 'Restaurant', 'LegalService', 'MedicalBusiness', 'HomeAndConstructionBusiness', 'LodgingBusiness', 'EducationalOrganization', 'NGO' );

	const SEO_FILTERS = array( 'wpseo_schema_graph', 'rank_math/json_ld', 'aioseo_schema_output', 'seopress_schemas_graph' );

	/**
	 * Adds the hooks.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'print_graph' ), PHP_INT_MAX );
		foreach ( self::SEO_FILTERS as $filter ) {
			add_filter( $filter, array( __CLASS__, 'complete' ), 100 );
		}
		add_filter( 'seopress_schemas_graph_enabled', array( __CLASS__, 'single_seopress_graph' ) );
	}

	/**
	 * Name of the active SEO plugin, or an empty string.
	 *
	 * @return string
	 */
	public static function seo_plugin() {
		$plugins = array(
			'WPSEO_VERSION'     => 'Yoast SEO',
			'RANK_MATH_VERSION' => 'Rank Math',
			'AIOSEO_VERSION'    => 'All in One SEO',
			'SEOPRESS_VERSION'  => 'SEOPress',
		);
		foreach ( $plugins as $constant => $name ) {
			if ( defined( $constant ) ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * SEOPress prints one block per item by default. Its data can only be completed as a single block.
	 *
	 * @param bool $enabled Current value.
	 * @return bool
	 */
	public static function single_seopress_graph( $enabled ) {
		return $enabled || Dyneoz_Geo_Settings::fix_enabled( 'schema' );
	}

	/**
	 * Prints our data, unless an SEO plugin has just printed its own.
	 */
	public static function print_graph() {
		$graph = array_filter( self::SEO_FILTERS, 'did_filter' ) ? array() : self::graph();
		if ( $graph ) {
			wp_print_inline_script_tag( self::encode( $graph ), array( 'type' => 'application/ld+json' ) );
		}
	}

	/**
	 * JSON-LD text.
	 *
	 * @param array $graph Items.
	 * @param int   $flags More json_encode flags.
	 * @return string
	 */
	public static function encode( array $graph, $flags = 0 ) {
		$data = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | $flags );
		return false === $json ? '{}' : $json;
	}

	/**
	 * Items for the current page.
	 *
	 * @return array
	 */
	private static function graph() {
		$graph   = Dyneoz_Geo_Settings::fix_enabled( 'schema' ) ? array( self::organization(), self::website() ) : array();
		$article = is_singular( 'post' ) && Dyneoz_Geo_Settings::fix_enabled( 'article' );
		if ( $article ) {
			$graph[] = self::article( get_queried_object(), (bool) $graph );
		}
		if ( is_singular() ) {
			foreach ( (array) get_post_meta( get_queried_object_id(), Dyneoz_Geo_Jobs::SCHEMA, true ) as $item ) {
				$type = $item['@type'] ?? 'FAQPage';
				if ( 'FAQPage' !== $type && ! ( $article && 'Article' === $type ) ) {
					$graph[] = $item;
				}
			}
		}
		return array_merge( $graph, self::faq() );
	}

	/**
	 * Questions and answers of the current page.
	 *
	 * @return array Zero or one item.
	 */
	private static function faq() {
		return is_singular() ? array_filter( array( Dyneoz_Geo_Faq::schema( get_queried_object()->post_content ) ) ) : array();
	}

	/**
	 * Completes the data of an SEO plugin.
	 *
	 * @param mixed $graph Items of the SEO plugin.
	 * @return mixed
	 */
	public static function complete( $graph ) {
		if ( ! is_array( $graph ) ) {
			return $graph;
		}
		foreach ( self::faq() as $faq ) {
			$graph[ isset( $graph[0] ) ? count( $graph ) : 'dyneoz_geo_faq' ] = $faq;
		}
		if ( ! Dyneoz_Geo_Settings::fix_enabled( 'schema' ) ) {
			return $graph;
		}
		$ours = self::organization();
		foreach ( $graph as $index => $item ) {
			$types = is_array( $item ) ? (array) ( $item['@type'] ?? array() ) : array();
			if ( array_intersect( $types, self::ORGANIZATIONS ) ) {
				if ( 'LocalBusiness' === $ours['@type'] && array( 'Organization' ) === array_values( $types ) ) {
					$item['@type'] = array( 'Organization', 'LocalBusiness' );
				}
				$graph[ $index ] = array_filter( $item ) + $ours;
				return $graph;
			}
		}
		$graph['dyneoz_geo'] = $ours;
		foreach ( $graph as $index => $item ) {
			if ( is_array( $item ) && in_array( 'WebSite', (array) ( $item['@type'] ?? array() ), true ) && empty( $item['publisher'] ) ) {
				$graph[ $index ]['publisher'] = array( '@id' => $ours['@id'] );
			}
		}
		return isset( $graph[0] ) ? array_values( $graph ) : $graph;
	}

	/**
	 * The business.
	 *
	 * @return array
	 */
	public static function organization() {
		$business = Dyneoz_Geo_Settings::business();
		$address  = array_filter(
			array(
				'streetAddress'   => $business['street'],
				'postalCode'      => $business['postcode'],
				'addressLocality' => $business['city'],
				'addressCountry'  => $business['country'],
			)
		);
		return array_filter(
			array(
				'@type'        => $business['is_local'] ? 'LocalBusiness' : 'Organization',
				'@id'          => home_url( '/#organization' ),
				'name'         => $business['name'],
				'url'          => home_url( '/' ),
				'description'  => $business['description'],
				'logo'         => $business['logo'],
				'image'        => $business['is_local'] ? $business['logo'] : '',
				'telephone'    => $business['phone'],
				'address'      => $address ? array( '@type' => 'PostalAddress' ) + $address : '',
				'email'        => $business['email'],
				'knowsAbout'   => $business['sector'],
				'areaServed'   => array_filter( array_map( 'trim', explode( ',', $business['area'] ) ) ),
				'openingHours' => $business['is_local'] ? self::hours( $business['hours'] ) : '',
				'makesOffer'   => array_map( array( __CLASS__, 'offer' ), $business['services'] ),
				'sameAs'       => $business['profiles'],
			)
		);
	}

	/**
	 * A service or a kind of product.
	 *
	 * @param array $service Name and details.
	 * @return array
	 */
	private static function offer( array $service ) {
		return array_filter(
			array(
				'@type'       => 'Offer',
				'name'        => $service['name'],
				'description' => $service['details'],
			)
		);
	}

	/**
	 * Opening hours in the schema.org format, such as "Mo 09:00-12:00".
	 *
	 * @param string[] $days Seven texts from Monday to Sunday.
	 * @return string[]
	 */
	public static function hours( array $days ) {
		$hours = array();
		foreach ( $days as $index => $text ) {
			preg_match_all( '~(\d{1,2})\s*[:h.]?\s*(\d{2})?\s*[-–—]\s*(\d{1,2})\s*[:h.]?\s*(\d{2})?~u', $text, $spans, PREG_SET_ORDER );
			foreach ( $spans as $span ) {
				$span   += array(
					2 => 0,
					4 => 0,
				);
				$hours[] = sprintf( '%s %02d:%02d-%02d:%02d', array( 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su' )[ $index ], $span[1], (int) $span[2], $span[3], (int) $span[4] );
			}
		}
		return $hours;
	}

	/**
	 * The website.
	 *
	 * @return array
	 */
	public static function website() {
		return array(
			'@type'      => 'WebSite',
			'@id'        => home_url( '/#website' ),
			'url'        => home_url( '/' ),
			'name'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'inLanguage' => get_bloginfo( 'language' ),
			'publisher'  => array( '@id' => home_url( '/#organization' ) ),
		);
	}

	/**
	 * A post.
	 *
	 * @param WP_Post $post          Post.
	 * @param bool    $has_publisher Whether the business is described on the same page.
	 * @return array
	 */
	private static function article( $post, $has_publisher ) {
		return array_filter(
			array(
				'@type'            => 'Article',
				'@id'              => get_permalink( $post ) . '#article',
				'mainEntityOfPage' => get_permalink( $post ),
				'headline'         => Dyneoz_Geo_Plugin::title( $post ),
				'datePublished'    => get_post_time( DATE_W3C, false, $post ),
				'dateModified'     => get_post_modified_time( DATE_W3C, false, $post ),
				'inLanguage'       => get_bloginfo( 'language' ),
				'image'            => get_the_post_thumbnail_url( $post, 'full' ),
				'author'           => array(
					'@type' => 'Person',
					'name'  => get_the_author_meta( 'display_name', (int) $post->post_author ),
				),
				'publisher'        => $has_publisher ? array( '@id' => home_url( '/#organization' ) ) : '',
			)
		);
	}
}
