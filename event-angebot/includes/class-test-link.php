<?php
namespace EventAngebot;

defined( 'ABSPATH' ) || exit;

/**
 * Befristeter Link zum Ausprobieren ohne Anmeldung. Er hat eigene Schnittstellen, die
 * nichts speichern und weder Angebote noch Kalender lesen können.
 */
class Test_Link {

	const OPTION   = 'ea_test_link';
	const PER_HOUR = 100;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** Aktiver Link als array( token, expires ) oder null. */
	public static function current() {
		$link = get_option( self::OPTION );
		return is_array( $link ) && $link['expires'] > time() ? $link : null;
	}

	public static function create( $days ) {
		update_option(
			self::OPTION,
			array(
				'token'   => wp_generate_password( 32, false ),
				'expires' => time() + $days * DAY_IN_SECONDS,
			),
			false
		);
	}

	public static function disable() {
		delete_option( self::OPTION );
	}

	public static function url() {
		$link = self::current();
		return $link ? add_query_arg( 'ea_test', $link['token'], App::url() ) : '';
	}

	public static function valid( $token ) {
		$link = self::current();
		return $link && is_string( $token ) && hash_equals( $link['token'], $token );
	}

	public static function routes() {
		$allowed = function ( $request ) {
			return self::valid( $request->get_header( 'X-EA-Test' ) );
		};
		register_rest_route(
			App::NS,
			'/test/catalog',
			array(
				'methods'             => 'GET',
				'permission_callback' => $allowed,
				'callback'            => array( Store::class, 'active_catalog' ),
			)
		);
		register_rest_route(
			App::NS,
			'/test/pdf',
			array(
				'methods'             => 'POST',
				'permission_callback' => $allowed,
				'callback'            => array( __CLASS__, 'pdf' ),
			)
		);
	}

	public static function pdf( $request ) {
		$key   = 'ea_test_' . gmdate( 'YmdH' );
		$count = (int) get_transient( $key );
		if ( $count >= self::PER_HOUR ) {
			return new \WP_Error( 'ea_limit', 'Es wurden gerade sehr viele Test-PDFs erstellt. Bitte in einer Stunde noch einmal versuchen.', array( 'status' => 429 ) );
		}
		$quote = Quotes::build( (array) $request->get_json_params() );
		if ( is_wp_error( $quote ) ) {
			return $quote;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		$quote['number'] = 'TEST';
		$quote['seller'] = 'Testzugang';
		$quote['test']   = true;
		App::send_pdf( $quote );
	}
}
