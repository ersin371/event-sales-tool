<?php
namespace EventAngebot;

defined( 'ABSPATH' ) || exit;

/** Berechnet, speichert und liest Angebote. */
class Quotes {

	const TYPE = 'ea_quote';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		$caps = array_fill_keys(
			array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'edit_published_posts', 'edit_private_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_others_posts', 'delete_published_posts', 'delete_private_posts' ),
			'ea_manage'
		);
		register_post_type(
			self::TYPE,
			array(
				'labels'       => array(
					'name'               => 'Event-Angebote',
					'singular_name'      => 'Angebot',
					'menu_name'          => 'Event-Angebote',
					'all_items'          => 'Alle Angebote',
					'edit_item'          => 'Angebot ansehen',
					'search_items'       => 'Angebote suchen',
					'not_found'          => 'Noch keine Angebote.',
					'not_found_in_trash' => 'Keine Angebote im Papierkorb.',
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_rest' => false,
				'menu_icon'    => 'dashicons-food',
				'supports'     => false,
				'map_meta_cap' => false,
				'capabilities' => $caps + array( 'create_posts' => 'do_not_allow' ),
			)
		);
	}

	/**
	 * Baut aus den Eingaben ein vollständiges Angebot. Preise kommen immer aus der
	 * Preisliste des Servers, nie vom iPad.
	 */
	public static function build( array $in ) {
		$text  = function ( $key ) use ( $in ) {
			$value = $in[ $key ] ?? '';
			return is_scalar( $value ) ? mb_substr( sanitize_text_field( (string) $value ), 0, 200 ) : '';
		};
		$error = function ( $message ) {
			return new \WP_Error( 'ea_invalid', $message, array( 'status' => 400 ) );
		};

		$date   = $text( 'date' );
		$parsed = \DateTime::createFromFormat( '!Y-m-d', $date );
		if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $date ) {
			return $error( 'Bitte ein gültiges Datum wählen.' );
		}
		if ( $date < wp_date( 'Y-m-d' ) ) {
			return $error( 'Das Datum liegt in der Vergangenheit.' );
		}
		$time = $text( 'time' );
		if ( '' !== $time && ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
			return $error( 'Bitte eine gültige Uhrzeit wählen.' );
		}
		$persons = filter_var( $in['persons'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => 10000 ) ) );
		if ( ! $persons ) {
			return $error( 'Bitte eine Personenanzahl zwischen 1 und 10.000 angeben.' );
		}
		$customer = $text( 'customer' );
		if ( '' === $customer ) {
			return $error( 'Bitte den Namen des Kunden angeben.' );
		}
		$email = $text( 'email' );
		if ( '' !== $email && ! is_email( $email ) ) {
			return $error( 'Bitte eine gültige E-Mail-Adresse angeben.' );
		}

		$catalog  = Store::active_catalog();
		$selected = array_filter( (array) ( $in['items'] ?? array() ), 'is_string' );
		$lines    = array();
		$found    = array();
		$net      = array( $catalog['base_tax'] => $catalog['base'] );
		foreach ( $catalog['categories'] as $category ) {
			$count = 0;
			foreach ( $category['items'] as $item ) {
				if ( ! in_array( $item['id'], $selected, true ) ) {
					continue;
				}
				++$count;
				$found[] = $item['id'];
				$amount  = $item['price'] * ( $category['flat'] ? 1 : $persons );
				$rate    = $category['tax'];

				$net[ $rate ] = ( $net[ $rate ] ?? 0 ) + $amount;
				$lines[] = array(
					'category' => $category['name'],
					'name'     => $item['name'],
					'desc'     => $item['desc'],
					'price'    => $item['price'],
					'flat'     => $category['flat'],
					'tax'      => $rate,
					'amount'   => $amount,
				);
			}
			if ( ! $count && $category['required'] ) {
				return $error( sprintf( 'Bitte bei „%s“ etwas auswählen.', $category['name'] ) );
			}
			if ( $count > 1 && ! $category['multiple'] ) {
				return $error( sprintf( 'Bei „%s“ ist nur eine Auswahl möglich.', $category['name'] ) );
			}
		}
		$taxes = Money::taxes( $net );
		$total = array_sum( $net ) + array_sum( array_column( $taxes, 'amount' ) );
		// Weicht die Preisliste vom Stand auf dem iPad ab, darf kein anderer Preis im PDF landen.
		if ( array_diff( $selected, $found ) || (int) ( $in['total'] ?? -1 ) !== $total ) {
			return new \WP_Error( 'ea_changed', 'Die Preisliste wurde inzwischen geändert. Bitte die Übersicht noch einmal prüfen.', array( 'status' => 409 ) );
		}

		$note = $in['note'] ?? '';
		return array(
			'date'     => $date,
			'time'     => $time,
			'occasion' => $text( 'occasion' ),
			'persons'  => $persons,
			'customer' => $customer,
			'company'  => $text( 'company' ),
			'email'    => $email,
			'phone'    => $text( 'phone' ),
			'note'     => is_string( $note ) ? mb_substr( sanitize_textarea_field( $note ), 0, 2000 ) : '',
			'base'     => $catalog['base'],
			'base_tax' => $catalog['base_tax'],
			'lines'    => $lines,
			'net'      => array_sum( $net ),
			'taxes'    => $taxes, // Fehlt bei Angeboten aus Version 1.0.
			'total'    => $total,
			'created'  => wp_date( 'Y-m-d' ),
			'valid'    => wp_date( 'Y-m-d', time() + DAY_IN_SECONDS * (int) Store::settings()['valid_days'] ),
			'seller'   => wp_get_current_user()->display_name,
		);
	}

	/** Schon gespeichertes Angebot zu dieser Kennung, z. B. nach einem Verbindungsabbruch. */
	public static function find( $uid ) {
		$ids = get_posts(
			array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				'author'      => get_current_user_id(),
				'meta_key'    => '_ea_uid',
				'meta_value'  => $uid,
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);
		return $ids ? $ids[0] : 0;
	}

	public static function save( array $quote, $uid ) {
		$quote['number'] = self::next_number();

		$id = wp_insert_post(
			array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				'post_title'  => wp_slash( $quote['number'] . ' – ' . ( $quote['company'] ? $quote['company'] : $quote['customer'] ) ),
			),
			true
		);
		if ( ! is_wp_error( $id ) ) {
			update_post_meta( $id, '_ea_quote', wp_slash( $quote ) );
			update_post_meta( $id, '_ea_uid', $uid );
		}
		return $id;
	}

	/** Fortlaufend pro Jahr. Zählt in einem Schritt hoch, damit keine Nummer doppelt vergeben wird. */
	private static function next_number() {
		global $wpdb;
		$year = wp_date( 'Y' );
		$rows = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, 1, 'no')
				ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID(option_value + 1)",
				'ea_counter_' . $year
			)
		);
		// Eine betroffene Zeile heißt neu angelegt, zwei heißt hochgezählt.
		return sprintf( 'A-%s-%04d', $year, 1 === $rows ? 1 : $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ) );
	}

	public static function get( $id ) {
		if ( self::TYPE !== get_post_type( $id ) ) {
			return null;
		}
		$quote = get_post_meta( $id, '_ea_quote', true );
		return is_array( $quote ) ? $quote : null;
	}

	/** Verkäufer sehen ihre eigenen Angebote, die Verwaltung sieht alle. */
	public static function can_read( $id ) {
		$post = get_post( $id );
		if ( ! $post || self::TYPE !== $post->post_type ) {
			return false;
		}
		return current_user_can( 'ea_manage' )
			|| ( current_user_can( 'ea_sell' ) && 'private' === $post->post_status && get_current_user_id() === (int) $post->post_author );
	}

	public static function summary( $id ) {
		$quote = self::get( $id );
		return $quote ? array(
			'id'       => $id,
			'number'   => $quote['number'],
			'customer' => $quote['company'] ? $quote['company'] : $quote['customer'],
			'date'     => $quote['date'],
			'persons'  => $quote['persons'],
			'total'    => $quote['total'],
			'filename' => self::filename( $quote ),
		) : null;
	}

	public static function filename( $quote ) {
		$name = sanitize_file_name( remove_accents( $quote['company'] ? $quote['company'] : $quote['customer'], 'de_DE' ) );
		$name = preg_replace( '/[^A-Za-z0-9_-]+/', '', $name );
		return 'Angebot-' . $quote['number'] . ( $name ? '-' . $name : '' ) . '.pdf';
	}

	public static function recent() {
		$args = array(
			'post_type'   => self::TYPE,
			'post_status' => 'private',
			'numberposts' => 50,
			'fields'      => 'ids',
		);
		if ( ! current_user_can( 'ea_manage' ) ) {
			$args['author'] = get_current_user_id();
		}
		return array_values( array_filter( array_map( array( __CLASS__, 'summary' ), get_posts( $args ) ) ) );
	}
}
