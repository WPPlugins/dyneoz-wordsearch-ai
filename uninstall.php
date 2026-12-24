<?php
/**
 * Deletes everything when the site owner asked for it.
 *
 * @package Wordsearch_AI
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'dyneoz_geo_indexnow' );

$dyneoz_geo_settings = get_option( 'dyneoz_geo_settings' );
if ( ! empty( $dyneoz_geo_settings['delete_data'] ) ) {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'dyneoz_geo_log' ) );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'dyneoz_geo_visits' ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'dyneoz_geo_' ) . '%', $wpdb->esc_like( '_transient_' ) . '%' . $wpdb->esc_like( 'dyneoz_geo_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->postmeta, $wpdb->esc_like( '_dyneoz_geo_' ) . '%' ) );
	// phpcs:enable
	wp_cache_flush();
}
