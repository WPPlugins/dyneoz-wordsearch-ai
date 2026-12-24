<?php
/**
 * Settings, with the API key encrypted.
 *
 * @package Wordsearch_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the dyneoz_geo_settings option (not autoloaded).
 */
class Dyneoz_Geo_Settings {

	const OPTION = 'dyneoz_geo_settings';
	const FIXES  = array( 'robots', 'llms', 'schema', 'article', 'indexnow' );

	/**
	 * All settings, completed with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved             = (array) get_option( self::OPTION, array() );
		$saved            += array(
			'api_key'     => '',
			'site_id'     => '',
			'email'       => '',
			'business'    => array(),
			'fixes'       => array(),
			'llms'        => '',
			'onboarded'   => false,
			'delete_data' => false,
			'sheet_job'   => '',
			'sheet'       => array(),
		);
		$saved['business'] = self::sanitize_business( $saved['business'] + array( 'name' => '' ) );
		return $saved;
	}

	/**
	 * Changes some settings.
	 *
	 * @param array $changes Settings to replace.
	 */
	public static function update( array $changes ) {
		update_option( self::OPTION, $changes + self::all(), false );
	}

	/**
	 * Whether a basic fix is on.
	 *
	 * @param string $fix One of FIXES.
	 * @return bool
	 */
	public static function fix_enabled( $fix ) {
		return ! empty( self::all()['fixes'][ $fix ] );
	}

	/**
	 * Cleans the business details.
	 *
	 * @param array $input Raw values.
	 * @return array
	 */
	public static function sanitize_business( array $input ) {
		$clean = array();
		foreach ( array( 'name', 'sector', 'phone', 'street', 'postcode', 'city', 'country', 'area' ) as $field ) {
			$clean[ $field ] = sanitize_text_field( $input[ $field ] ?? '' );
		}
		$clean['description'] = sanitize_textarea_field( $input['description'] ?? '' );
		// Figures, quotes and customer stories the owner stands behind, used by the page rewrites.
		$proofs            = sanitize_textarea_field( $input['proofs'] ?? '' );
		$clean['proofs']   = function_exists( 'mb_substr' ) ? mb_substr( $proofs, 0, 4000 ) : substr( $proofs, 0, 4000 );
		$clean['logo']     = esc_url_raw( $input['logo'] ?? '', array( 'http', 'https' ) );
		$clean['is_local'] = ! empty( $input['is_local'] );
		$clean['email']    = sanitize_email( $input['email'] ?? '' );
		$clean['services'] = array();
		foreach ( (array) ( $input['services'] ?? array() ) as $service ) {
			$service = array(
				'name'    => sanitize_text_field( $service['name'] ?? '' ),
				'details' => sanitize_text_field( $service['details'] ?? '' ),
			);
			if ( '' !== $service['name'] ) {
				$clean['services'][] = $service;
			}
		}
		$hours             = array_slice( array_map( 'sanitize_text_field', (array) ( $input['hours'] ?? array() ) ), 0, 7 );
		$clean['hours']    = array_filter( $hours ) ? array_pad( $hours, 7, '' ) : array();
		$clean['profiles'] = array_values(
			array_filter(
				array_map(
					static function ( $url ) {
						return esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) );
					},
					(array) ( $input['profiles'] ?? array() )
				)
			)
		);
		return $clean;
	}

	/**
	 * Business details, with the name, description and logo WordPress already knows.
	 *
	 * @return array
	 */
	public static function business() {
		$business = self::all()['business'];
		$logo     = wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' );
		$defaults = array(
			'name'        => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'description' => wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ),
			'logo'        => $logo ? $logo : get_site_icon_url(),
		);
		foreach ( $defaults as $field => $value ) {
			$business[ $field ] = '' === $business[ $field ] ? $value : $business[ $field ];
		}
		return $business;
	}

	/**
	 * Encryption key, derived from the secret keys of wp-config.php.
	 *
	 * @return string
	 */
	private static function secret() {
		return sodium_crypto_generichash( wp_salt( 'secure_auth' ), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * Encrypts the API key.
	 *
	 * @param string $key API key.
	 * @return string
	 */
	public static function encrypt( $key ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return sodium_bin2base64( $nonce . sodium_crypto_secretbox( $key, $nonce, self::secret() ), SODIUM_BASE64_VARIANT_ORIGINAL );
	}

	/**
	 * The API key. Empty when the site is not connected or when the secret keys of wp-config.php have changed.
	 *
	 * @return string
	 */
	public static function api_key() {
		$stored = self::all()['api_key'];
		if ( '' === $stored ) {
			return '';
		}
		try {
			$data  = sodium_base642bin( $stored, SODIUM_BASE64_VARIANT_ORIGINAL );
			$nonce = substr( $data, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return (string) sodium_crypto_secretbox_open( substr( $data, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, self::secret() );
		} catch ( Exception $e ) {
			return '';
		}
	}
}
