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

	/** Ohne Währungszeichen, für Eingabefelder. */
	public static function input( $cents ) {
		return number_format( $cents / 100, 2, ',', '.' );
	}
}
