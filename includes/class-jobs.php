<?php
/**
 * Pages sent to the Wordsearch AI service, and their new versions.
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.SlowDBQuery -- Admin screens only.

/**
 * Status of a page: working, review, done or failed. A new page is "written" once its draft is ready.
 */
class Dyneoz_Geo_Jobs {

	const STATUS = '_dyneoz_geo_status';
	const JOB    = '_dyneoz_geo_job_id';
	const RESULT = '_dyneoz_geo_result';
	const SCHEMA = '_dyneoz_geo_schema';
	const DATE   = '_dyneoz_geo_optimized_at';
	const TOPIC  = '_dyneoz_geo_topic';
	const VERIFY = '_dyneoz_geo_to_verify';
	const CRON   = 'dyneoz_geo_poll';

	/**
	 * Adds the hook.
	 */
	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'poll' ) );
		add_action( 'pre_post_update', array( __CLASS__, 'remember' ) );
	}

	/**
	 * Keeps the old version of a page saved from the editor while a new version is waiting.
	 *
	 * @param int $id Page.
	 */
	public static function remember( $id ) {
		$result = get_post_meta( $id, self::RESULT, true );
		if ( $result ) {
			$result['before'] = get_post( $id )->post_content;
			update_post_meta( $id, self::RESULT, wp_slash( $result ) );
		}
	}

	/**
	 * Pages with a status.
	 *
	 * @param string $status Status.
	 * @param int    $limit  Maximum.
	 * @return int[]
	 */
	public static function with_status( $status, $limit ) {
		return get_posts(
			array(
				'post_type'   => 'any',
				'post_status' => 'any',
				'numberposts' => $limit,
				'fields'      => 'ids',
				'meta_key'    => self::STATUS,
				'meta_value'  => $status,
			)
		);
	}

	/**
	 * Changes the status of a page.
	 *
	 * @param int    $id     Page.
	 * @param string $status Status, or an empty string.
	 */
	private static function set_status( $id, $status ) {
		update_post_meta( $id, self::STATUS, $status );
		update_option( 'dyneoz_geo_reviews', count( self::with_status( 'review', 100 ) ), false );
	}

	/**
	 * Sends a page to be improved.
	 *
	 * @param WP_Post $post Page.
	 * @return true|WP_Error
	 */
	public static function start( $post ) {
		if ( 'publish' !== $post->post_status || $post->post_password ) {
			return new WP_Error( 'private', __( 'Only public pages can be improved.', 'dyneoz-wordsearch-ai' ), array( 'status' => 400 ) );
		}
		$job = self::send(
			get_post_meta( $post->ID, self::DATE, true ) ? 'reoptimize_page' : 'optimize_page',
			array(
				'post_id'      => $post->ID,
				'url'          => get_permalink( $post ),
				'title'        => Dyneoz_Geo_Plugin::title( $post ),
				'lang'         => str_replace( '_', '-', self::locale( $post->ID ) ),
				'post_type'    => $post->post_type,
				'content_html' => Dyneoz_Geo_Faq::remove( $post->post_content ),
			)
		);
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		update_post_meta( $post->ID, self::JOB, $job );
		self::wait( $post->ID );
		return true;
	}

	/**
	 * Creates a task, with the details of the business.
	 *
	 * @param string $type  Type of task.
	 * @param array  $input What the task needs.
	 * @return string|WP_Error Task.
	 */
	public static function send( $type, array $input = array() ) {
		$input += array(
			'lang'     => str_replace( '_', '-', get_locale() ),
			'business' => (object) array_filter( Dyneoz_Geo_Settings::business() ),
		);
		$job    = Dyneoz_Geo_Api_Client::request(
			'POST',
			'/jobs',
			array(
				'site_id' => Dyneoz_Geo_Settings::all()['site_id'],
				'type'    => $type,
				'input'   => $input,
			)
		);
		return is_wp_error( $job ) ? $job : sanitize_text_field( $job['job_id'] );
	}

	/**
	 * Asks for a new page. It stays a draft until the owner publishes it.
	 *
	 * @param string $topic Subject.
	 * @return true|WP_Error
	 */
	public static function write( $topic ) {
		$job = self::send( 'new_page', array( 'topic' => $topic ) );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$id = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
				'post_title'  => wp_slash( $topic ),
				'meta_input'  => array(
					self::JOB   => $job,
					self::TOPIC => wp_slash( $topic ),
				),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		self::wait( $id );
		return true;
	}

	/**
	 * New pages. A failed one is in the bin, so that no empty draft is left.
	 *
	 * @return array
	 */
	public static function drafts() {
		$posts = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => array( 'draft', 'pending', 'future', 'private', 'publish', 'trash' ),
				'numberposts' => 50,
				'meta_key'    => self::TOPIC,
			)
		);
		$list  = array();
		foreach ( $posts as $post ) {
			$status = get_post_meta( $post->ID, self::STATUS, true );
			if ( 'trash' !== $post->post_status || 'failed' === $status ) {
				$list[] = array(
					'id'       => $post->ID,
					'title'    => Dyneoz_Geo_Plugin::title( $post ),
					'status'   => 'publish' === $post->post_status ? 'publish' : $status,
					'toVerify' => array_filter( (array) get_post_meta( $post->ID, self::VERIFY, true ) ),
					'edit'     => get_edit_post_link( $post, 'raw' ),
				);
			}
		}
		return $list;
	}

	/**
	 * Fills the draft of a new page.
	 *
	 * @param int   $id     Page.
	 * @param array $result Result of the task.
	 */
	private static function fill( $id, array $result ) {
		$content = Dyneoz_Geo_Revisions::clean( (string) $result['content_html'], '' );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_title'   => wp_slash( sanitize_text_field( $result['title'] ) ),
				'post_content' => wp_slash( Dyneoz_Geo_Faq::append( $content, self::faq( $result ), get_locale() ) ),
			)
		);
		update_post_meta( $id, self::VERIFY, wp_slash( array_map( 'sanitize_text_field', (array) $result['to_verify'] ) ) );
		self::set_status( $id, 'written' );
	}

	/**
	 * Questions and answers of a result.
	 *
	 * @param array $result Result of a task.
	 * @return array
	 */
	private static function faq( array $result ) {
		$faq = array();
		foreach ( (array) $result['faq'] as $item ) {
			$faq[] = array_map( 'sanitize_text_field', array_intersect_key( (array) $item, array_flip( array( 'q', 'a' ) ) ) );
		}
		return $faq;
	}

	/**
	 * Fetches the business sheet once it is ready. The owner checks it before it is saved.
	 */
	private static function refresh_sheet() {
		$settings = Dyneoz_Geo_Settings::all();
		if ( ! $settings['sheet_job'] || ! Dyneoz_Geo_Settings::api_key() ) {
			return;
		}
		$job = Dyneoz_Geo_Api_Client::request( 'GET', '/jobs/' . rawurlencode( $settings['sheet_job'] ) );
		if ( is_wp_error( $job ) ? 'not_found' === $job->get_error_code() : in_array( $job['status'], array( 'done', 'failed' ), true ) ) {
			Dyneoz_Geo_Settings::update(
				array(
					'sheet_job' => '',
					'sheet'     => is_wp_error( $job ) || 'failed' === $job['status'] ? array( 'failed' => true ) : Dyneoz_Geo_Settings::sanitize_business( (array) $job['result'] ),
				)
			);
		}
	}

	/**
	 * Waits for the result, even when the screen is closed.
	 *
	 * @param int $id Page.
	 */
	private static function wait( $id ) {
		delete_post_meta( $id, self::RESULT );
		self::set_status( $id, 'working' );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::CRON );
		}
	}

	/**
	 * Language of a page, such as fr_FR.
	 *
	 * @param int $id Page.
	 * @return string
	 */
	private static function locale( $id ) {
		$locale = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $id, 'locale' ) : '';
		if ( ! $locale ) {
			$details = apply_filters( 'wpml_post_language_details', null, $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Hook of WPML.
			$locale  = is_array( $details ) ? ( $details['locale'] ?? '' ) : '';
		}
		return $locale ? (string) $locale : get_locale();
	}

	/**
	 * Every 5 minutes while a page is being improved.
	 */
	public static function poll() {
		self::refresh( 10 );
		if ( self::with_status( 'working', 1 ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::CRON );
		}
	}

	/**
	 * Fetches finished results. Three at a time from the screen, which asks every 5 seconds.
	 *
	 * @param int $limit Maximum number of calls.
	 */
	public static function refresh( $limit = 3 ) {
		self::refresh_sheet();
		$ids = self::with_status( 'working', 100 );
		shuffle( $ids );
		foreach ( array_slice( $ids, 0, $limit ) as $id ) {
			$job = Dyneoz_Geo_Api_Client::request( 'GET', '/jobs/' . rawurlencode( get_post_meta( $id, self::JOB, true ) ) );
			if ( is_wp_error( $job ) ) {
				if ( 'not_found' === $job->get_error_code() ) {
					self::fail( $id );
				}
			} elseif ( 'failed' === $job['status'] ) {
				self::fail( $id );
			} elseif ( 'done' === $job['status'] ) {
				self::receive( $id, $job );
			}
		}
	}

	/**
	 * Marks a page as failed.
	 *
	 * @param int $id Page.
	 */
	private static function fail( $id ) {
		self::set_status( $id, 'failed' );
		if ( metadata_exists( 'post', $id, self::TOPIC ) ) {
			wp_trash_post( $id );
		}
	}

	/**
	 * Keeps a result until the owner decides.
	 *
	 * @param int   $id  Page.
	 * @param array $job Answer of the service.
	 */
	private static function receive( $id, array $job ) {
		$result = (array) $job['result'];
		if ( isset( $result['title'] ) ) {
			self::fill( $id, $result );
			return;
		}
		$content = Dyneoz_Geo_Revisions::clean( (string) $result['content_html'], get_post( $id )->post_content );
		update_post_meta(
			$id,
			self::RESULT,
			wp_slash(
				array(
					'content'   => Dyneoz_Geo_Faq::append( $content, self::faq( $result ), self::locale( $id ) ),
					'schema'    => (array) ( $result['schema_jsonld']['@graph'] ?? array() ),
					'to_verify' => array_map( 'sanitize_text_field', (array) $result['to_verify'] ),
					'summary'   => sanitize_text_field( $result['summary'] ),
					'retry'     => (int) strtotime( (string) ( $job['retry_available_until'] ?? '' ) ),
				)
			)
		);
		self::set_status( $id, 'review' );
	}

	/**
	 * What the owner sees before deciding.
	 *
	 * @param WP_Post $post Page.
	 * @return array|WP_Error
	 */
	public static function review( $post ) {
		$result = get_post_meta( $post->ID, self::RESULT, true );
		if ( ! $result ) {
			return new WP_Error( 'missing', __( 'There is no new version for this page.', 'dyneoz-wordsearch-ai' ), array( 'status' => 404 ) );
		}
		return array(
			'id'       => $post->ID,
			'title'    => Dyneoz_Geo_Plugin::title( $post ),
			'content'  => $result['content'],
			'diff'     => wp_text_diff(
				self::lines( $post->post_content ),
				self::lines( $result['content'] ),
				array(
					'title_left'  => __( 'Your page today', 'dyneoz-wordsearch-ai' ),
					'title_right' => __( 'New version', 'dyneoz-wordsearch-ai' ),
				)
			),
			'toVerify' => $result['to_verify'],
			'summary'  => $result['summary'],
			'canRetry' => $result['retry'] > time(),
			'editUrl'  => use_block_editor_for_post( $post ) && has_blocks( $result['content'] ) ? add_query_arg( 'wordsearch-ai', 1, get_edit_post_link( $post, 'raw' ) ) : '',
		);
	}

	/**
	 * Text of a page, one line per paragraph, heading or list item.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	private static function lines( $content ) {
		$text = preg_replace( array( '~<!--.*?-->~s', '~<(?:br|/p|/h[1-6]|/li|/tr|/div)\b[^>]*>~i' ), array( '', "\n" ), $content );
		$text = html_entity_decode( wp_strip_all_tags( str_replace( '</td>', ' ', $text ) ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( '/\s*\n\s*/', "\n", $text ) );
	}

	/**
	 * Applies the owner's decision.
	 *
	 * @param WP_Post $post   Page.
	 * @param string  $action approve, edited, reject, retry or restore.
	 * @return true|WP_Error
	 */
	public static function decide( $post, $action ) {
		$result = get_post_meta( $post->ID, self::RESULT, true );
		if ( 'restore' === $action ) {
			if ( ! metadata_exists( 'post', $post->ID, Dyneoz_Geo_Revisions::BEFORE ) ) {
				return new WP_Error( 'missing', __( 'There is no older version to put back.', 'dyneoz-wordsearch-ai' ), array( 'status' => 404 ) );
			}
			$restored = Dyneoz_Geo_Revisions::restore( $post );
			if ( true !== $restored ) {
				return $restored;
			}
			delete_post_meta( $post->ID, self::SCHEMA );
			self::set_status( $post->ID, '' );
		} elseif ( ! $result ) {
			return new WP_Error( 'missing', __( 'There is no new version for this page.', 'dyneoz-wordsearch-ai' ), array( 'status' => 404 ) );
		} else {
			if ( 'approve' === $action ) {
				$published = Dyneoz_Geo_Revisions::publish( $post, $result['content'] );
				if ( true !== $published ) {
					return $published;
				}
			}
			$names  = array(
				'approve' => 'approved',
				'edited'  => 'approved',
				'reject'  => 'rejected',
				'retry'   => 'retry',
			);
			$answer = Dyneoz_Geo_Api_Client::request( 'POST', '/jobs/' . rawurlencode( get_post_meta( $post->ID, self::JOB, true ) ) . '/decision', array( 'decision' => $names[ $action ] ) );
			if ( 'retry' === $action ) {
				if ( is_wp_error( $answer ) ) {
					return $answer;
				}
				self::wait( $post->ID );
			} else {
				delete_post_meta( $post->ID, self::RESULT );
				self::set_status( $post->ID, 'reject' === $action ? '' : 'done' );
			}
			if ( 'edited' === $action && isset( $result['before'] ) ) {
				update_post_meta( $post->ID, Dyneoz_Geo_Revisions::BEFORE, wp_slash( $result['before'] ) );
			}
			if ( 'approved' === $names[ $action ] ) {
				update_post_meta( $post->ID, self::SCHEMA, wp_slash( $result['schema'] ) );
				update_post_meta( $post->ID, self::DATE, time() );
			}
		}
		Dyneoz_Geo_Log::add( 'page_' . $action, mb_substr( Dyneoz_Geo_Plugin::title( $post ), 0, 150 ) );
		return true;
	}
}
