<?php
namespace EventAngebot;

defined( 'ABSPATH' ) || exit;

/** Beträge werden überall als ganze Cent gerechnet, damit nichts rundet. */
class Money {

	/** "1.500", "1.500,00", "24,5" oder "24.50" in Cent; null bei ungültiger Eingabe. */
	public static function parse( $text ) {
		$text = preg_replace( '/[\s€\x{00a0}]/u', '', (string) $text );
		if ( false !== strpos( $text, ',' ) ) {
			if ( ! preg_match( '/^(\d+|\d{1,3}(\.\d{3})+),\d{1,2}$/', $text ) ) {
				return null;
			}
			$text = str_replace( array( '.', ',' ), array( '', '.' ), $text );
		} elseif ( preg_match( '/^\d{1,3}(\.\d{3})+$/', $text ) ) {
			$text = str_replace( '.', '', $text );
		}
		if ( ! preg_match( '/^\d{1,7}(\.\d{1,2})?$/', $text ) ) {
			return null;
		}
		return (int) round( (float) $text * 100 );
	}

	public static function format( $cents ) {
		return number_format( $cents / 100, 2, ',', '.' ) . "\u{00a0}€";
	}

	/** Steuersätze in Zehntelprozent, damit auch 4,9 % eine ganze Zahl ist. */
	const TAX_RATES = array( 200, 130, 100, 49, 0 );

	public static function rate( $rate ) {
		return str_replace( '.', ',', (string) ( $rate / 10 ) ) . "\u{00a0}%";
	}

	/** Steuer je Satz auf die Nettosumme dieses Satzes, höchster Satz zuerst. Gleiche Regel wie in app.js. */
	public static function taxes( array $net_by_rate ) {
		krsort( $net_by_rate );
		$out = array();
		foreach ( $net_by_rate as $rate => $net ) {
			if ( $net ) {
				$out[] = array(
					'rate'   => $rate,
					'net'    => $net,
					'amount' => intdiv( $net * $rate + 500, 1000 ),
				);
			}
		}
		return $out;
	}

	/** Ohne Währungszeichen, für Eingabefelder. */
	public static function input( $cents ) {
		return number_format( $cents / 100, 2, ',', '.' );
	}
}
