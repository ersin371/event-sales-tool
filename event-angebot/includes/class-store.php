<?php
namespace EventAngebot;

defined( 'ABSPATH' ) || exit;

/** Preisliste und Einstellungen. */
class Store {

	public static function is_sample() {
		return false === get_option( 'ea_catalog' );
	}

	public static function catalog() {
		$catalog = get_option( 'ea_catalog' );
		if ( ! is_array( $catalog ) ) {
			return self::sample();
		}
		// Preislisten aus Version 1.0 kennen Steuer, Pauschalen und Bilder noch nicht.
		$catalog += array( 'base_tax' => 200 );
		foreach ( $catalog['categories'] as &$category ) {
			$food      = preg_match( '/speise|essen|men(ü|u)|buffet|dessert|snack/iu', $category['name'] );
			$category += array(
				'tax'  => $food ? 100 : 200,
				'flat' => false,
			);
			foreach ( $category['items'] as &$item ) {
				$item += array( 'image' => 0 );
			}
			unset( $item );
		}
		return $catalog;
	}

	/** Preisliste stammt aus Version 1.0 und wurde seit der Umstellung auf Nettopreise nicht geprüft. */
	public static function needs_review() {
		$catalog = get_option( 'ea_catalog' );
		return is_array( $catalog ) && ! isset( $catalog['base_tax'] );
	}

	/** Nur aktive Einträge, für das Verkaufstool und die Berechnung. */
	public static function active_catalog() {
		$catalog = self::catalog();
		$out     = array();
		foreach ( $catalog['categories'] as $category ) {
			$category['items'] = array_values(
				array_filter(
					$category['items'],
					function ( $item ) {
						return $item['active'];
					}
				)
			);
			foreach ( $category['items'] as &$item ) {
				$item['img'] = $item['image'] ? (string) wp_get_attachment_image_url( $item['image'], 'medium_large' ) : '';
			}
			unset( $item );
			if ( $category['items'] ) {
				$out[] = $category;
			}
		}
		return array(
			'base'       => $catalog['base'],
			'base_tax'   => $catalog['base_tax'],
			'categories' => $out,
		);
	}

	/**
	 * Prüft die Eingaben der Preisseite. Gibt die Preisliste oder einen WP_Error zurück.
	 */
	public static function clean_catalog( $raw ) {
		$base = is_array( $raw ) ? Money::parse( $raw['base'] ?? '' ) : null;
		if ( null === $base ) {
			return new \WP_Error( 'ea', 'Der Grundpreis fehlt oder ist keine gültige Zahl.' );
		}
		$tax = function ( $value ) {
			return in_array( (int) $value, Money::TAX_RATES, true ) ? (int) $value : 200;
		};
		$categories = array();
		$seen       = array();
		$id         = function ( $value ) use ( &$seen ) {
			$value = sanitize_key( $value );
			if ( '' === $value || isset( $seen[ $value ] ) ) {
				$value = 'i' . strtolower( wp_generate_password( 10, false ) );
			}
			$seen[ $value ] = true;
			return $value;
		};
		foreach ( (array) ( $raw['categories'] ?? array() ) as $cat ) {
			$name = sanitize_text_field( $cat['name'] ?? '' );
			if ( '' === $name ) {
				return new \WP_Error( 'ea', 'Jede Kategorie braucht einen Namen.' );
			}
			$items = array();
			foreach ( (array) ( $cat['items'] ?? array() ) as $item ) {
				$item_name = sanitize_text_field( $item['name'] ?? '' );
				$price     = Money::parse( $item['price'] ?? '' );
				if ( '' === $item_name || null === $price ) {
					return new \WP_Error( 'ea', sprintf( 'In „%s“ fehlt bei einem Eintrag der Name oder ein gültiger Preis.', $name ) );
				}
				$items[] = array(
					'id'     => $id( $item['id'] ?? '' ),
					'name'   => $item_name,
					'desc'   => sanitize_text_field( $item['desc'] ?? '' ),
					'price'  => $price,
					'active' => ! empty( $item['active'] ),
					'image'  => wp_attachment_is_image( absint( $item['image'] ?? 0 ) ) ? absint( $item['image'] ) : 0,
				);
			}
			$categories[] = array(
				'id'       => $id( $cat['id'] ?? '' ),
				'name'     => $name,
				'multiple' => ! empty( $cat['multiple'] ),
				'required' => ! empty( $cat['required'] ),
				'flat'     => ! empty( $cat['flat'] ),
				'tax'      => $tax( $cat['tax'] ?? 200 ),
				'items'    => $items,
			);
		}
		return array(
			'base'       => $base,
			'base_tax'   => $tax( $raw['base_tax'] ?? 200 ),
			'categories' => $categories,
		);
	}

	public static function settings() {
		return wp_parse_args(
			(array) get_option( 'ea_settings', array() ),
			array(
				'company'    => get_bloginfo( 'name' ),
				'contact'    => '',
				'logo'       => 0,
				'color'      => '#14505c',
				'valid_days' => 30,
				'intro'      => 'Vielen Dank für Ihr Interesse. Gerne bieten wir Ihnen für Ihre Veranstaltung Folgendes an:',
				'price_note' => 'Alle Einzelpreise sind Nettopreise in Euro.',
				'tax_note'   => 'Alle Preise in Euro inklusive gesetzlicher Mehrwertsteuer.', // Nur noch für Angebote aus Version 1.0.
				'closing'    => 'Wir freuen uns auf Ihre Veranstaltung.',
			)
		);
	}

	/** Schwarz oder Weiß, je nachdem was auf der Hausfarbe besser lesbar ist. */
	public static function on_color( $hex ) {
		$lum = 0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = hexdec( substr( $hex, 1 + 2 * $i, 2 ) ) / 255;
			$lum += $weight * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
		}
		return $lum > 0.179 ? '#101a1c' : '#ffffff';
	}

	private static function sample() {
		$item = function ( $id, $name, $desc, $price ) {
			return array(
				'id'     => $id,
				'name'   => $name,
				'desc'   => $desc,
				'price'  => $price,
				'active' => true,
				'image'  => 0,
			);
		};
		return array(
			'base'       => 150000,
			'base_tax'   => 200,
			'categories' => array(
				array(
					'id'       => 'hauptspeise',
					'name'     => 'Hauptspeise',
					'flat'     => false,
					'tax'      => 100,
					'multiple' => false,
					'required' => true,
					'items'    => array(
						$item( 'rind', 'Rinderfilet', 'mit Kartoffelgratin und Bohnen', 2900 ),
						$item( 'huhn', 'Hähnchenbrust', 'mit Rosmarinkartoffeln und Gemüse', 2100 ),
						$item( 'lachs', 'Lachsfilet', 'mit Zitronenrisotto', 2600 ),
						$item( 'veggie', 'Gemüselasagne', 'vegetarisch', 1800 ),
					),
				),
				array(
					'id'       => 'getraenke',
					'name'     => 'Getränke',
					'flat'     => false,
					'tax'      => 200,
					'multiple' => true,
					'required' => true,
					'items'    => array(
						$item( 'softdrinks', 'Alkoholfreie Getränke', 'Wasser, Säfte, Softdrinks', 900 ),
						$item( 'bierwein', 'Bier und Wein', 'Fassbier, Weiß- und Rotwein', 1400 ),
						$item( 'sekt', 'Sektempfang', 'ein Glas pro Person', 500 ),
						$item( 'kaffee', 'Kaffee und Tee', '', 350 ),
					),
				),
				array(
					'id'       => 'nachspeise',
					'name'     => 'Nachspeise',
					'flat'     => false,
					'tax'      => 100,
					'multiple' => false,
					'required' => false,
					'items'    => array(
						$item( 'tiramisu', 'Tiramisu', '', 700 ),
						$item( 'mousse', 'Mousse au Chocolat', 'mit Beeren', 750 ),
						$item( 'obst', 'Frische Früchte', 'vegan', 550 ),
					),
				),
				array(
					'id'       => 'unterhaltung',
					'name'     => 'Unterhaltung',
					'flat'     => true,
					'tax'      => 200,
					'multiple' => true,
					'required' => false,
					'items'    => array(
						$item( 'orchester', 'Orchester', '', 200000 ),
						$item( 'dj', 'DJ', '', 80000 ),
					),
				),
			),
		);
	}
}
