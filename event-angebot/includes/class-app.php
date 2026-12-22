<?php
namespace EventAngebot;

defined( 'ABSPATH' ) || exit;

/** Das Verkaufstool unter /event-angebot/ und seine Schnittstelle. */
class App {

	const SLUG = 'event-angebot';
	const NS   = 'event-angebot/v1';

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_render' ), 1 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ) );
		add_action( 'admin_init', array( __CLASS__, 'keep_sellers_out_of_admin' ) );
	}

	public static function url() {
		return get_option( 'permalink_structure' ) ? home_url( '/' . self::SLUG . '/' ) : home_url( '/?' . self::SLUG );
	}

	/** Verkäufer ohne weitere Redaktionsrechte landen direkt im Tool. */
	private static function is_pure_seller( $user ) {
		return $user instanceof \WP_User && $user->has_cap( 'ea_sell' ) && ! $user->has_cap( 'edit_posts' );
	}

	public static function login_redirect( $to, $requested, $user ) {
		return self::is_pure_seller( $user ) ? self::url() : $to;
	}

	public static function admin_bar( $show ) {
		return self::is_pure_seller( wp_get_current_user() ) ? false : $show;
	}

	public static function keep_sellers_out_of_admin() {
		if ( ! wp_doing_ajax() && self::is_pure_seller( wp_get_current_user() ) && 'profile.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	public static function maybe_render( $wp ) {
		if ( self::SLUG !== trim( $wp->request, '/' ) && ! isset( $_GET[ self::SLUG ] ) ) {
			return;
		}
		defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
		nocache_headers();

		if ( isset( $_GET['ea_test'] ) ) {
			if ( ! Test_Link::valid( wp_unslash( $_GET['ea_test'] ) ) ) {
				wp_die( 'Dieser Test-Link ist abgelaufen oder wurde abgeschaltet.', 'Test-Link ungültig', array( 'response' => 403 ) );
			}
			status_header( 200 );
			$config = self::test_config();
			require DIR . '/includes/app-page.php';
			exit;
		}

		// Bleibt das Tool lange offen, holt es sich hier einen frischen Sicherheitsschlüssel.
		if ( isset( $_GET['ea_nonce'] ) ) {
			if ( ! current_user_can( 'ea_sell' ) ) {
				wp_send_json( array(), 401 );
			}
			wp_send_json( array( 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}
		if ( ! current_user_can( 'ea_sell' ) ) {
			wp_die( 'Dein Benutzer hat keinen Zugriff auf das Verkaufstool. Bitte den Administrator um die Rolle „Event-Verkäufer“.', 'Kein Zugriff', array( 'response' => 403 ) );
		}
		status_header( 200 );
		$config = self::config();
		require DIR . '/includes/app-page.php';
		exit;
	}

	public static function config() {
		return array(
			'user'    => get_current_user_id(),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'api'     => esc_url_raw( rest_url( self::NS ) ),
			'app'     => self::url(),
			'logout'  => html_entity_decode( wp_logout_url( self::url() ) ),
			'catalog' => Store::active_catalog(),
			'calendar' => Calendar::enabled(),
			'warning' => Store::is_sample()
				? 'Achtung: Es sind noch Beispielpreise hinterlegt. Eigene Preise im Backend unter „Event-Angebote“, „Preise“ eintragen.'
				: ( Store::needs_review() ? 'Achtung: Preise gelten jetzt netto, die Steuer kommt dazu. Bitte die Preisliste im Backend prüfen und neu speichern.' : '' ),
		);
	}

	/** Ohne Kalender, Benutzer und Sicherheitsschlüssel. */
	private static function test_config() {
		return array(
			'test'     => Test_Link::current()['token'],
			'user'     => 'test',
			'api'      => esc_url_raw( rest_url( self::NS . '/test' ) ),
			'catalog'  => Store::active_catalog(),
			'calendar' => false,
			'warning'  => 'Testversion: Es wird nichts gespeichert, und das Angebot ist nicht gültig. Bitte erfundene Namen eingeben.',
		);
	}

	public static function routes() {
		$sell = function () {
			return current_user_can( 'ea_sell' );
		};
		register_rest_route(
			self::NS,
			'/catalog',
			array(
				'methods'             => 'GET',
				'permission_callback' => $sell,
				'callback'            => function () {
					return Store::active_catalog();
				},
			)
		);
		register_rest_route(
			self::NS,
			'/availability/(?P<date>\d{4}-\d{2}-\d{2})',
			array(
				'methods'             => 'GET',
				'permission_callback' => $sell,
				'args'                => array(
					'date' => array(
						'validate_callback' => function ( $date ) {
							list( $y, $m, $d ) = array_map( 'intval', explode( '-', $date ) );
							// Obergrenze, damit endlose Serien nicht jahrhundertelang aufgelöst werden.
							return checkdate( $m, $d, $y ) && $y >= 2000 && $y <= (int) wp_date( 'Y' ) + 20;
						},
					),
				),
				'callback'            => function ( $request ) {
					return array( 'status' => Calendar::enabled() ? Calendar::status( $request['date'] ) : 'off' );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/quotes',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $sell,
					'callback'            => array( Quotes::class, 'recent' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $sell,
					'callback'            => array( __CLASS__, 'create' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/quotes/(?P<id>\d+)/pdf',
			array(
				'methods'             => 'GET',
				'permission_callback' => function ( $request ) {
					return Quotes::can_read( (int) $request['id'] );
				},
				'callback'            => array( __CLASS__, 'pdf' ),
			)
		);
	}

	public static function create( $request ) {
		$in  = (array) $request->get_json_params();
		$uid = is_string( $in['uid'] ?? null ) ? sanitize_key( $in['uid'] ) : '';
		if ( strlen( $uid ) < 16 ) {
			return new \WP_Error( 'ea_invalid', 'Ungültige Anfrage.', array( 'status' => 400 ) );
		}
		$existing = Quotes::find( $uid );
		if ( $existing ) {
			return Quotes::summary( $existing );
		}
		$quote = Quotes::build( $in );
		if ( is_wp_error( $quote ) ) {
			return $quote;
		}
		$id = Quotes::save( $quote, $uid );
		return is_wp_error( $id ) ? $id : Quotes::summary( $id );
	}

	public static function pdf( $request ) {
		$quote = Quotes::get( (int) $request['id'] );
		if ( ! $quote ) {
			return new \WP_Error( 'ea_missing', 'Angebot nicht gefunden.', array( 'status' => 404 ) );
		}
		self::send_pdf( $quote );
	}

	public static function send_pdf( array $quote ) {
		$pdf = Pdf_Document::render( $quote );
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . Quotes::filename( $quote ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput -- PDF-Binärdaten.
		exit;
	}

	public static function pdf_url( $id ) {
		return add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), rest_url( self::NS . '/quotes/' . $id . '/pdf' ) );
	}
}
