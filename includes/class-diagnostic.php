<?php
/**
 * Score from 0 to 100 (checks D1 to D16).
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * D3 and D4 run on the Wordsearch AI server, the others here. A check that could not run does not count.
 * The score is always normalised to 100 so adding new checks never changes the display scale.
 */
class Dyneoz_Geo_Diagnostic {

	const OPTION  = 'dyneoz_geo_report';
	const WEIGHTS = array(
		'D1'  => 20,
		'D2'  => 15,
		'D3'  => 15,
		'D4'  => 10,
		'D5'  => 5,
		'D6'  => 5,
		'D7'  => 3,
		'D8'  => 5,
		'D9'  => 15,
		'D10' => 10,
		'D11' => 10,
		'D12' => 10,
		'D13' => 5,
		'D14' => 5,
		'D15' => 10,
		'D16' => 5,
	);

	/**
	 * Runs every check and saves the report.
	 *
	 * @return array Report.
	 */
	public static function run() {
		$old    = self::saved();
		$home   = self::get( home_url( '/' ) );
		$robots = self::get( home_url( '/robots.txt' ) );
		$pages  = self::pages();
		$checks = array(
			'D1'  => self::check_robots( $robots ),
			'D2'  => self::result( (bool) get_option( 'blog_public' ) ),
			'D3'  => $old['checks']['D3'] ?? null,
			'D4'  => $old['checks']['D4'] ?? null,
			'D5'  => self::check_schema( $home ),
			'D6'  => self::result( self::has_sitemap( $robots ) ),
			'D7'  => self::check_llms(),
			'D8'  => self::check_https( $home ),
			'D9'  => self::check_pages( $pages ),
			'D10' => self::check_questions( $pages ),
			'D11' => self::check_authors( $pages ),
			'D12' => self::check_depth(),
			'D13' => self::check_alt_text( $pages ),
			'D14' => self::check_og( $home ),
			'D15' => self::check_snippets( $home ),
			'D16' => self::check_speed( $home ),
		);
		$report = array(
			'date'   => time(),
			'checks' => $checks,
			'pages'  => $pages,
			'job_id' => '',
		);
		if ( Dyneoz_Geo_Settings::api_key() ) {
			$job              = Dyneoz_Geo_Api_Client::request( 'POST', '/sites/' . Dyneoz_Geo_Settings::all()['site_id'] . '/checks' );
			$report['job_id'] = is_wp_error( $job ) ? '' : sanitize_text_field( $job['job_id'] );
		}
		update_option( self::OPTION, $report, false );
		Dyneoz_Geo_Log::add( 'checked', (string) self::score( $checks ) );
		return $report;
	}

	/**
	 * Saved report. Collects the answer of the server when it is ready.
	 *
	 * @return array
	 */
	public static function refresh() {
		$report = self::saved();
		if ( empty( $report['job_id'] ) ) {
			return $report;
		}
		$job    = Dyneoz_Geo_Api_Client::request( 'GET', '/jobs/' . $report['job_id'] );
		$status = is_wp_error( $job ) ? 'failed' : $job['status'];
		if ( 'done' === $status ) {
			$report['checks']['D3'] = null;
			$report['checks']['D4'] = null;
			foreach ( (array) ( $job['result']['checks'] ?? array() ) as $check ) {
				$report['checks'][ $check['code'] ] = self::result( 'ok' === $check['status'], array_map( 'sanitize_text_field', (array) ( $check['details'] ?? array() ) ) );
			}
		}
		if ( in_array( $status, array( 'done', 'failed' ), true ) || time() - $report['date'] > 5 * MINUTE_IN_SECONDS ) {
			$report['job_id'] = '';
			update_option( self::OPTION, $report, false );
		}
		return $report;
	}

	/**
	 * Last saved report.
	 *
	 * @return array
	 */
	private static function saved() {
		return (array) get_option( self::OPTION, array() );
	}

	/**
	 * Score from 0 to 100.
	 *
	 * @param array $checks Results by code.
	 * @return int
	 */
	public static function score( array $checks ) {
		$earned = 0;
		$total  = 0;
		foreach ( array_filter( $checks ) as $code => $check ) {
			$earned += self::WEIGHTS[ $code ] * $check['ratio'];
			$total  += self::WEIGHTS[ $code ];
		}
		return $total ? (int) round( 100 * $earned / $total ) : 0;
	}

	/**
	 * Result of a check.
	 *
	 * @param bool|float $ratio   Share of the points earned.
	 * @param string[]   $details Pages or crawlers concerned.
	 * @return array
	 */
	private static function result( $ratio, array $details = array() ) {
		return array(
			'ratio'   => (float) $ratio,
			'details' => $details,
		);
	}

	/**
	 * Opens a page of this site.
	 *
	 * @param string $url Address.
	 * @return array|null Status and body. Null when the site cannot open its own pages.
	 */
	private static function get( $url ) {
		/** This filter is documented in wp-includes/class-wp-http-streams.php */
		$verify   = apply_filters( 'https_local_ssl_verify', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress hook.
		$started  = microtime( true );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'   => 5,
				'sslverify' => $verify,
			)
		);
		return is_wp_error( $response ) ? null : array(
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'body'    => wp_remote_retrieve_body( $response ),
			'robots'  => implode( ', ', (array) wp_remote_retrieve_header( $response, 'x-robots-tag' ) ),
			'seconds' => microtime( true ) - $started,
		);
	}

	/**
	 * D1: AI crawlers are allowed.
	 *
	 * @param array|null $robots The robots.txt page.
	 * @return array|null
	 */
	private static function check_robots( $robots ) {
		if ( null === $robots ) {
			return null;
		}
		$blocked = 200 === $robots['status'] ? Dyneoz_Geo_Robots::blocked( $robots['body'], Dyneoz_Geo_Api_Client::bots() ) : array();
		return self::result( ! $blocked, $blocked );
	}

	/**
	 * D5: the home page says who you are.
	 *
	 * @param array|null $home Home page.
	 * @return array|null
	 */
	private static function check_schema( $home ) {
		if ( null === $home ) {
			return null;
		}
		$types = self::schema_types( $home['body'] );
		return self::result( in_array( 'WebSite', $types, true ) && array_intersect( $types, Dyneoz_Geo_Schema::ORGANIZATIONS ) );
	}

	/**
	 * Types of the structured data of a page.
	 *
	 * @param string $html Page.
	 * @return string[]
	 */
	public static function schema_types( $html ) {
		$types = array();
		preg_match_all( '~<script[^>]+application/ld\+json[^>]*>(.*?)</script>~is', $html, $blocks );
		foreach ( $blocks[1] as $block ) {
			$data  = json_decode( $block, true );
			$items = is_array( $data ) ? ( $data['@graph'] ?? ( isset( $data['@type'] ) ? array( $data ) : $data ) ) : array();
			foreach ( $items as $item ) {
				$types = array_merge( $types, is_array( $item ) ? (array) ( $item['@type'] ?? array() ) : array() );
			}
		}
		return $types;
	}

	/**
	 * D6: a sitemap answers.
	 *
	 * @param array|null $robots The robots.txt page.
	 * @return bool
	 */
	private static function has_sitemap( $robots ) {
		preg_match_all( '/^\s*sitemap:\s*(\S+)/im', $robots['body'] ?? '', $found );
		$home        = trailingslashit( home_url( '/' ) );
		$from_robots = array_filter(
			array_slice( $found[1], 0, 2 ),
			static function ( $url ) use ( $home ) {
				return 0 === strpos( $url, $home );
			}
		);
		$urls        = array_merge( $from_robots, array( home_url( '/wp-sitemap.xml' ), home_url( '/sitemap_index.xml' ), home_url( '/sitemap.xml' ) ) );
		foreach ( array_unique( $urls ) as $url ) {
			$page = self::get( $url );
			if ( $page && 200 === $page['status'] && preg_match( '/<(urlset|sitemapindex)\b/', $page['body'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * D7: /llms.txt exists.
	 *
	 * @return array|null
	 */
	private static function check_llms() {
		$page = self::get( home_url( '/llms.txt' ) );
		return $page ? self::result( 200 === $page['status'] && '' !== trim( $page['body'] ) && false === stripos( $page['body'], '<html' ) ) : null;
	}

	/**
	 * D8: HTTPS everywhere.
	 *
	 * @param array|null $home Home page.
	 * @return array
	 */
	private static function check_https( $home ) {
		$mixed = preg_match( '~<(?:img|script|iframe|source|video|audio)\b[^>]*\ssrc=["\']http://~i', $home['body'] ?? '' );
		return self::result( 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ) && ! $mixed );
	}

	/**
	 * D9: average quality of the pages.
	 *
	 * @param array $pages Pages from pages().
	 * @return array|null
	 */
	private static function check_pages( array $pages ) {
		$scores = array_filter( array_column( $pages, 'score' ), 'is_int' );
		return $scores ? self::result( array_sum( $scores ) / count( $scores ) / 100 ) : null;
	}

	/**
	 * The 200 pages and posts changed last, worst first.
	 *
	 * @return array
	 */
	private static function pages() {
		$posts = get_posts(
			array(
				'post_type'    => array( 'page', 'post' ),
				'numberposts'  => 200, // phpcs:ignore WordPress.WP.PostsPerPage -- Admin only, on demand.
				'orderby'      => 'modified',
				'has_password' => false,
			)
		);
		$pages = array();
		foreach ( $posts as $post ) {
			$builder  = self::builder( $post );
			$problems = $builder ? array() : self::problems( $post->post_content, strtotime( $post->post_modified_gmt . ' UTC' ), get_userdata( (int) $post->post_author ) );
			$pages[]  = array(
				'id'       => $post->ID,
				'builder'  => $builder,
				'problems' => $problems,
				'score'    => $builder ? null : (int) round( 100 - 100 * count( $problems ) / 6 ),
			);
		}
		usort(
			$pages,
			static function ( $a, $b ) {
				return array( null === $a['score'], $a['score'], $a['id'] ) <=> array( null === $b['score'], $b['score'], $b['id'] );
			}
		);
		return $pages;
	}

	/**
	 * Page builder of a post, or an empty string.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function builder( $post ) {
		if ( 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
			return 'Elementor';
		}
		return 'on' === get_post_meta( $post->ID, '_et_pb_use_builder', true ) || false !== strpos( $post->post_content, 'wp:divi/' ) ? 'Divi' : '';
	}

	/**
	 * What to improve in a page: up to six codes, explained by page_labels().
	 *
	 * @param string        $content  Post content.
	 * @param int           $modified Last change.
	 * @param WP_User|false $author   Author.
	 * @return string[]
	 */
	public static function problems( $content, $modified, $author ) {
		$content = strip_shortcodes( $content );
		preg_match_all( '/<h([1-6])\b/i', $content, $headings );
		$levels = array_map( 'intval', $headings[1] );
		$before = 1;
		$skips  = false;
		foreach ( $levels as $level ) {
			$skips  = $skips || $level > $before + 1;
			$before = $level;
		}
		$intro    = self::words( preg_split( '/<h[1-6]\b/i', $content, 2 )[0] );
		$problems = array(
			'title'  => in_array( 1, $levels, true ), // The theme already prints the title as the main heading.
			'order'  => $skips,
			'answer' => $intro < 15 || $intro > 120,
			'length' => self::words( $content ) < 300,
			'date'   => time() - $modified > YEAR_IN_SECONDS,
			'author' => ! $author || $author->display_name === $author->user_login,
		);
		return array_keys( array_filter( $problems ) );
	}

	/**
	 * Number of words, in any alphabet.
	 *
	 * @param string $html Text.
	 * @return int
	 */
	private static function words( $html ) {
		return (int) preg_match_all( "/[\p{L}\p{N}][\p{L}\p{N}'’-]*/u", html_entity_decode( wp_strip_all_tags( $html ) ) );
	}

	/**
	 * D10: a share of pages use question-shaped headings or FAQ schema.
	 *
	 * @param array $pages Pages from pages().
	 * @return array|null
	 */
	private static function check_questions( array $pages ) {
		if ( ! $pages ) {
			return null;
		}
		$question_re   = '/^(how|why|what|when|who|where|is|are|can|do|does|will|should|which)\b/iu';
		$total         = 0;
		$with_question = 0;
		foreach ( $pages as $page ) {
			$post = get_post( $page['id'] );
			if ( ! $post ) {
				continue;
			}
			++$total;
			preg_match_all( '/<h[2-6][^>]*>(.*?)<\/h[2-6]>/is', $post->post_content, $matches );
			foreach ( $matches[1] as $heading ) {
				if ( preg_match( $question_re, wp_strip_all_tags( $heading ) ) ) {
					++$with_question;
					break;
				}
			}
		}
		return $total ? self::result( $with_question / $total ) : null;
	}

	/**
	 * D11: a share of post authors have a real name and a biography.
	 *
	 * @param array $pages Pages from pages().
	 * @return array|null
	 */
	private static function check_authors( array $pages ) {
		if ( ! $pages ) {
			return null;
		}
		$author_ids = array();
		foreach ( $pages as $page ) {
			$post = get_post( $page['id'] );
			if ( $post && (int) $post->post_author ) {
				$author_ids[] = (int) $post->post_author;
			}
		}
		$author_ids = array_unique( $author_ids );
		if ( ! $author_ids ) {
			return null;
		}
		$ok = 0;
		foreach ( $author_ids as $uid ) {
			$user = get_userdata( $uid );
			$bio  = (string) get_user_meta( $uid, 'description', true );
			if ( $user && $user->display_name !== $user->user_login && strlen( trim( $bio ) ) > 20 ) {
				++$ok;
			}
		}
		return self::result( $ok / count( $author_ids ) );
	}

	/**
	 * D12: the site shows topical depth (published posts and a focused category).
	 *
	 * @return array
	 */
	private static function check_depth() {
		$counts = wp_count_posts( 'post' );
		$total  = (int) ( $counts->publish ?? 0 );
		if ( $total < 5 ) {
			return self::result( 0.0 );
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => true,
				'number'     => 1,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return self::result( min( 1.0, $total / 10 ) );
		}
		$top = (int) $terms[0]->count;
		return self::result( min( 1.0, $top / 10 ) );
	}

	/**
	 * D13: a share of inline images in the latest pages carry an alt attribute.
	 *
	 * @param array $pages Pages from pages().
	 * @return array|null
	 */
	private static function check_alt_text( array $pages ) {
		$sample     = array_slice( $pages, 0, 5 );
		$total_imgs = 0;
		$with_alt   = 0;
		foreach ( $sample as $page ) {
			$post = get_post( $page['id'] );
			if ( ! $post ) {
				continue;
			}
			preg_match_all( '/<img\b[^>]*>/i', $post->post_content, $imgs );
			foreach ( $imgs[0] as $img ) {
				++$total_imgs;
				if ( preg_match( '/\balt=["\'][^"\']+["\']/', $img ) ) {
					++$with_alt;
				}
			}
		}
		return $total_imgs ? self::result( $with_alt / $total_imgs ) : null;
	}

	/**
	 * D14: the home page carries the three main Open Graph tags.
	 *
	 * @param array|null $home Home page.
	 * @return array|null
	 */
	private static function check_og( $home ) {
		if ( null === $home ) {
			return null;
		}
		$body      = $home['body'];
		$has_title = (bool) preg_match( '/property=["\']og:title["\'][^>]+content=["\'][^"\']+["\']/', $body )
			|| (bool) preg_match( '/content=["\'][^"\']+["\'][^>]+property=["\']og:title["\']/', $body );
		$has_desc  = (bool) preg_match( '/property=["\']og:description["\'][^>]+content=["\'][^"\']+["\']/', $body )
			|| (bool) preg_match( '/content=["\'][^"\']+["\'][^>]+property=["\']og:description["\']/', $body );
		$has_image = (bool) preg_match( '/property=["\']og:image["\'][^>]+content=["\'][^"\']+["\']/', $body )
			|| (bool) preg_match( '/content=["\'][^"\']+["\'][^>]+property=["\']og:image["\']/', $body );
		return self::result( ( (int) $has_title + (int) $has_desc + (int) $has_image ) / 3 );
	}

	/**
	 * Whether robot rules forbid search engines to show or quote a page.
	 *
	 * @param array $page Page from get().
	 * @return bool
	 */
	public static function hides_snippets( array $page ) {
		$rules = $page['robots'] ?? '';
		preg_match_all( '~<meta\b[^>]*>~i', $page['body'] ?? '', $metas );
		foreach ( $metas[0] as $meta ) {
			if ( preg_match( '~name=["\'](?:robots|googlebot)["\']~i', $meta ) && preg_match( '~content=["\']([^"\']*)["\']~i', $meta, $content ) ) {
				$rules .= ', ' . $content[1];
			}
		}
		return (bool) preg_match( '~(?:^|[\s,:])(?:noindex|nosnippet|none)\b|max-snippet\s*:\s*0\b~i', $rules );
	}

	/**
	 * D15: search engines may show and quote the home page and the main pages.
	 * When the whole site is closed to search engines, D2 already says so.
	 *
	 * @param array|null $home Home page.
	 * @return array|null
	 */
	private static function check_snippets( $home ) {
		if ( null === $home || ! get_option( 'blog_public' ) ) {
			return null;
		}
		$urls = array( home_url( '/' ) => $home );
		$ids  = get_posts(
			array(
				'post_type'    => 'page',
				'numberposts'  => 3,
				'orderby'      => 'menu_order date',
				'order'        => 'ASC',
				'has_password' => false,
				'fields'       => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$url = (string) get_permalink( $id );
			if ( $url && ! isset( $urls[ $url ] ) ) {
				$urls[ $url ] = self::get( $url );
			}
		}
		$hidden = array();
		$opened = 0;
		foreach ( $urls as $url => $page ) {
			if ( $page && 200 === $page['status'] ) {
				++$opened;
				if ( self::hides_snippets( $page ) ) {
					$hidden[] = $url;
				}
			}
		}
		return $opened ? self::result( 1 - count( $hidden ) / $opened, $hidden ) : null;
	}

	/**
	 * D16: the home page comes back fast. Full points under 0.8 s, none from 3 s.
	 *
	 * @param array|null $home Home page.
	 * @return array|null
	 */
	private static function check_speed( $home ) {
		if ( null === $home || 200 !== $home['status'] ) {
			return null;
		}
		$seconds = (float) $home['seconds'];
		/* translators: %s: time in seconds. */
		$detail = sprintf( __( '%s s', 'dyneoz-wordsearch-ai' ), number_format_i18n( $seconds, 1 ) );
		return self::result( max( 0.0, min( 1.0, ( 3 - $seconds ) / 2.2 ) ), array( $detail ) );
	}

	/**
	 * Report for the admin screens, in the language of the user.
	 *
	 * @param array $report Saved report.
	 * @return array|null
	 */
	public static function for_display( array $report ) {
		if ( ! $report ) {
			return null;
		}
		$help   = Dyneoz_Geo_Api_Client::config()['help_texts'] ?? array();
		$labels = self::labels();
		$checks = array();
		foreach ( $report['checks'] as $code => $check ) {
			$checks[] = array(
				'code'    => $code,
				'label'   => $labels[ $code ][0],
				'fix'     => $labels[ $code ][1],
				'link'    => 'D2' === $code ? admin_url( 'options-reading.php' ) : '',
				'help'    => sanitize_text_field( $help[ $code ] ?? '' ),
				'points'  => $check ? (int) round( self::WEIGHTS[ $code ] * $check['ratio'] ) : null,
				'max'     => self::WEIGHTS[ $code ],
				'details' => $check ? $check['details'] : array(),
			);
		}
		// Biggest gain first, then checks that could not run.
		usort(
			$checks,
			static function ( $a, $b ) {
				$gain = static function ( $check ) {
					return null === $check['points'] ? 0.5 : $check['max'] - $check['points'];
				};
				return array( $gain( $b ), $a['code'] ) <=> array( $gain( $a ), $b['code'] );
			}
		);
		$page_labels = self::page_labels();
		$pages       = array();
		foreach ( $report['pages'] as $page ) {
			$post = get_post( $page['id'] );
			if ( $post ) {
				$pages[] = array(
					'id'       => $page['id'],
					'title'    => Dyneoz_Geo_Plugin::title( $post ),
					'edit'     => get_edit_post_link( $post, 'raw' ),
					'view'     => (string) get_permalink( $post ),
					'score'    => $page['score'],
					'builder'  => $page['builder'],
					'status'   => (string) get_post_meta( $post->ID, Dyneoz_Geo_Jobs::STATUS, true ),
					'restore'  => metadata_exists( 'post', $post->ID, Dyneoz_Geo_Revisions::BEFORE ),
					'problems' => array_values( array_intersect_key( $page_labels, array_flip( $page['problems'] ) ) ),
				);
			}
		}
		return array(
			'score'   => self::score( $report['checks'] ),
			'date'    => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $report['date'] ),
			'running' => ! empty( $report['job_id'] ),
			'checks'  => $checks,
			'pages'   => $pages,
		);
	}

	/**
	 * Name of each check, and the basic fix that solves it.
	 *
	 * @return array
	 */
	private static function labels() {
		return array(
			'D1'  => array( __( 'AI tools can visit your site', 'dyneoz-wordsearch-ai' ), 'robots' ),
			'D2'  => array( __( 'Your site is open to search engines', 'dyneoz-wordsearch-ai' ), '' ),
			'D3'  => array( __( 'Your server lets AI in', 'dyneoz-wordsearch-ai' ), '' ),
			'D4'  => array( __( 'AI can read your text', 'dyneoz-wordsearch-ai' ), '' ),
			'D5'  => array( __( 'Your site says who you are', 'dyneoz-wordsearch-ai' ), 'schema' ),
			'D6'  => array( __( 'AI can find all your pages', 'dyneoz-wordsearch-ai' ), '' ),
			'D7'  => array( __( 'AI has an introduction to your business', 'dyneoz-wordsearch-ai' ), 'llms' ),
			'D8'  => array( __( 'Your site is secure', 'dyneoz-wordsearch-ai' ), '' ),
			'D9'  => array( __( 'Your pages are clear', 'dyneoz-wordsearch-ai' ), '' ),
			'D10' => array( __( 'Your content answers real questions', 'dyneoz-wordsearch-ai' ), '' ),
			'D11' => array( __( 'Your contributors are identifiable', 'dyneoz-wordsearch-ai' ), '' ),
			'D12' => array( __( 'Your site covers its topic in depth', 'dyneoz-wordsearch-ai' ), '' ),
			'D13' => array( __( 'Your visuals are described', 'dyneoz-wordsearch-ai' ), '' ),
			'D14' => array( __( 'Your brand is fully presented', 'dyneoz-wordsearch-ai' ), '' ),
			'D15' => array( __( 'Google can quote your pages', 'dyneoz-wordsearch-ai' ), '' ),
			'D16' => array( __( 'Your site answers fast', 'dyneoz-wordsearch-ai' ), '' ),
		);
	}

	/**
	 * What to improve in a page.
	 *
	 * @return array
	 */
	private static function page_labels() {
		return array(
			'title'  => __( 'The page structure confuses AI', 'dyneoz-wordsearch-ai' ),
			'order'  => __( 'The page outline is hard for AI to follow', 'dyneoz-wordsearch-ai' ),
			'answer' => __( 'The key answer comes too late', 'dyneoz-wordsearch-ai' ),
			'length' => __( 'Too little content for AI to quote', 'dyneoz-wordsearch-ai' ),
			'date'   => __( 'This page looks out of date', 'dyneoz-wordsearch-ai' ),
			'author' => __( 'AI cannot tell who wrote this page', 'dyneoz-wordsearch-ai' ),
		);
	}
}
