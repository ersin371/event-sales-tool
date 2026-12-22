<?php
namespace EventAngebot;

defined( 'ABSPATH' ) || exit;

/**
 * Holt Updates aus den GitHub-Releases. Das Repository steht im Plugin-Kopf unter
 * "Update URI". Private Repositories brauchen einen Lese-Token in den Einstellungen.
 */
class Updater {

	const ASSET = 'event-angebot.zip';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'download' ), 10, 2 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
	}

	public static function repo() {
		$data = get_file_data( FILE, array( 'uri' => 'Update URI' ) );
		$path = trim( (string) wp_parse_url( $data['uri'], PHP_URL_PATH ), '/' );
		return 'OWNER/REPO' === $path ? '' : $path;
	}

	private static function headers( $accept ) {
		$headers = array(
			'Accept'               => $accept,
			'X-GitHub-Api-Version' => '2022-11-28',
		);
		$token   = get_option( 'ea_github_token' );
		if ( $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		return $headers;
	}

	/** Neuestes Release oder WP_Error. */
	public static function latest() {
		$repo = self::repo();
		if ( ! $repo ) {
			return new \WP_Error( 'ea_update', 'Es ist noch kein GitHub-Repository eingetragen.' );
		}
		$response = wp_remote_get(
			"https://api.github.com/repos/$repo/releases/latest",
			array(
				'timeout' => 10,
				'headers' => self::headers( 'application/vnd.github+json' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$why = array(
				401 => 'Der GitHub-Token ist ungültig oder abgelaufen.',
				403 => 'GitHub hat den Zugriff abgelehnt.',
				404 => 'Kein Release gefunden. Bei einem privaten Repository fehlt der Token oder sein Leserecht.',
			);
			return new \WP_Error( 'ea_update', $why[ $code ] ?? "GitHub antwortet mit Fehler $code." );
		}
		$release = json_decode( wp_remote_retrieve_body( $response ), true );
		foreach ( (array) ( $release['assets'] ?? array() ) as $asset ) {
			if ( self::ASSET === $asset['name'] ) {
				return array(
					'version' => ltrim( $release['tag_name'], 'v' ),
					'package' => get_option( 'ea_github_token' ) ? $asset['url'] : $asset['browser_download_url'],
					'notes'   => (string) ( $release['body'] ?? '' ),
				);
			}
		}
		return new \WP_Error( 'ea_update', 'Dem neuesten Release fehlt die Datei ' . self::ASSET . '.' );
	}

	public static function check( $update, $data, $file ) {
		if ( plugin_basename( FILE ) !== $file ) {
			return $update;
		}
		$latest = self::latest();
		if ( is_wp_error( $latest ) ) {
			return $update;
		}
		return array(
			'slug'    => 'event-angebot',
			'version' => $latest['version'],
			'url'     => 'https://github.com/' . self::repo(),
			'package' => $latest['package'],
		);
	}

	/** Dateien privater Repositories: Der Token geht nur an GitHub, nicht an das Weiterleitungsziel. */
	public static function download( $reply, $package ) {
		$repo = self::repo();
		if ( ! $repo || 0 !== strpos( (string) $package, "https://api.github.com/repos/$repo/releases/assets/" ) ) {
			return $reply;
		}
		$response = wp_remote_get(
			$package,
			array(
				'timeout'     => 20,
				'redirection' => 0,
				'headers'     => self::headers( 'application/octet-stream' ),
			)
		);
		$target = is_wp_error( $response ) ? '' : wp_remote_retrieve_header( $response, 'location' );
		if ( ! $target ) {
			return new \WP_Error( 'ea_update', 'Das Update konnte nicht von GitHub geladen werden. Bitte den Token prüfen.' );
		}
		return download_url( $target, 300 );
	}

	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || 'event-angebot' !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$latest = self::latest();
		if ( is_wp_error( $latest ) ) {
			return $latest;
		}
		return (object) array(
			'name'          => 'Event-Angebot',
			'slug'          => 'event-angebot',
			'version'       => $latest['version'],
			'download_link' => $latest['package'],
			'sections'      => array( 'changelog' => wpautop( esc_html( $latest['notes'] ) ) ),
		);
	}
}
