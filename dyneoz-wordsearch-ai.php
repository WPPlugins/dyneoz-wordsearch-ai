<?php
/**
 * Plugin Name:       Dyneoz Wordsearch AI: Get Found in AI Search
 * Description:       Make your WordPress business show up when customers ask ChatGPT, Perplexity or Google AI for recommendations. Free score, simple fixes, no coding.
 * Version:           0.3.11
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Dyneoz LLC
 * Author URI:        https://dyneoz.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dyneoz-wordsearch-ai
 * Domain Path:       /languages
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

// An older copy ("Wordsearch AI" or "Citedora") uses the same classes: loading both would stop the site.
if ( defined( 'DYNEOZ_GEO_VERSION' ) || class_exists( 'Dyneoz_Geo_Plugin', false ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'An older copy of Wordsearch AI (or Citedora) is still active. Deactivate and delete it. Your settings stay, unless you asked it to erase its data when deleted.', 'dyneoz-wordsearch-ai' ) . '</p></div>';
		}
	);
	return;
}

define( 'DYNEOZ_GEO_VERSION', '0.3.11' );
define( 'DYNEOZ_GEO_FILE', __FILE__ );
// Both addresses can be changed in wp-config.php, for tests.
defined( 'DYNEOZ_GEO_SITE_URL' ) || define( 'DYNEOZ_GEO_SITE_URL', 'https://wordsearch-ai.com' );
defined( 'DYNEOZ_GEO_API_URL' ) || define( 'DYNEOZ_GEO_API_URL', 'https://api.wordsearch-ai.com' );

foreach ( array( 'settings', 'log', 'api-client', 'robots', 'llms-txt', 'faq', 'revisions', 'jobs', 'schema', 'diagnostic', 'visits', 'indexnow', 'rest', 'plugin' ) as $dyneoz_geo_class ) {
	require __DIR__ . '/includes/class-' . $dyneoz_geo_class . '.php';
}
unset( $dyneoz_geo_class );

Dyneoz_Geo_Plugin::init();
