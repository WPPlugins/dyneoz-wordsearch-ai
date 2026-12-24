<?php
/**
 * History of what the plugin did.
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own table, read only on the History screen.

/**
 * Table {prefix}dyneoz_geo_log.
 */
class Dyneoz_Geo_Log {

	const DB_VERSION = '1';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'dyneoz_geo_log';
	}

	/**
	 * Creates the table when it is missing.
	 */
	public static function install() {
		global $wpdb;
		if ( get_option( 'dyneoz_geo_db_version' ) === self::DB_VERSION ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			action varchar(40) NOT NULL,
			detail varchar(200) NOT NULL,
			PRIMARY KEY  (id)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( 'dyneoz_geo_db_version', self::DB_VERSION, false );
	}

	/**
	 * Adds a line.
	 *
	 * @param string $action Action code.
	 * @param string $detail What it was about.
	 */
	public static function add( $action, $detail = '' ) {
		global $wpdb;
		$wpdb->insert(
			self::table(),
			array(
				'created_at' => current_time( 'mysql', true ),
				'user_id'    => get_current_user_id(),
				'action'     => $action,
				'detail'     => $detail,
			)
		);
	}

	/**
	 * Last 100 lines.
	 *
	 * @return array
	 */
	public static function latest() {
		global $wpdb;
		$labels = array(
			'connected'    => __( 'Website connected', 'dyneoz-wordsearch-ai' ),
			'disconnected' => __( 'Website disconnected', 'dyneoz-wordsearch-ai' ),
			'checked'      => __( 'Score checked', 'dyneoz-wordsearch-ai' ),
			'fix_on'       => __( 'Fix turned on', 'dyneoz-wordsearch-ai' ),
			'fix_off'      => __( 'Fix turned off', 'dyneoz-wordsearch-ai' ),
			'saved'        => __( 'Settings saved', 'dyneoz-wordsearch-ai' ),
			'page_start'   => __( 'Page sent to be improved', 'dyneoz-wordsearch-ai' ),
			'page_write'   => __( 'New page requested', 'dyneoz-wordsearch-ai' ),
			'sheet'        => __( 'Business details requested', 'dyneoz-wordsearch-ai' ),
			'report'       => __( 'Report on AI answers started', 'dyneoz-wordsearch-ai' ),
			'page_approve' => __( 'New version published', 'dyneoz-wordsearch-ai' ),
			'page_edited'  => __( 'New version published', 'dyneoz-wordsearch-ai' ),
			'page_reject'  => __( 'New version declined', 'dyneoz-wordsearch-ai' ),
			'page_retry'   => __( 'Another version requested', 'dyneoz-wordsearch-ai' ),
			'page_restore' => __( 'Old version put back', 'dyneoz-wordsearch-ai' ),
		);
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 100', self::table() ) );
		return array_map(
			static function ( $row ) use ( $labels ) {
				$user = get_userdata( (int) $row->user_id );
				return array(
					'id'     => (int) $row->id,
					'date'   => get_date_from_gmt( $row->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
					'user'   => $user ? $user->display_name : '',
					'action' => $labels[ $row->action ] ?? $row->action,
					'detail' => $row->detail,
				);
			},
			$rows
		);
	}
}
