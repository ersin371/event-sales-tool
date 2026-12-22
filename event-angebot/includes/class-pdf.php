<?php
namespace EventAngebot;

defined( 'ABSPATH' ) || exit;

require_once DIR . '/lib/tfpdf/font/unifont/ttfonts.php';
require_once DIR . '/lib/tfpdf/tfpdf.php';

class Pdf_Document extends Pdf\tFPDF {

	const LEFT   = 20;
	const RIGHT  = 190;
	const BOTTOM = 268;

	private $quote;
	private $settings;

	public function __construct( array $quote ) {
		parent::__construct();
		$this->quote    = $quote;
		$this->settings = Store::settings();
		$this->fontpath = DIR . '/lib/tfpdf/font/';
		$this->AddFont( 'Source', '', 'SourceSans3-Regular.ttf', true );
		$this->AddFont( 'Source', 'B', 'SourceSans3-Bold.ttf', true );
		$this->SetMargins( self::LEFT, 18, 20 );
		$this->SetAutoPageBreak( false );
		$this->AliasNbPages();
		$this->SetTitle( 'Angebot ' . $quote['number'], true );
	}

	public static function render( array $quote ) {
		$pdf = new self( $quote );
		$pdf->compose();
		return $pdf->Output( 'S' );
	}

	/** Testangebote sind auf jeder Seite unübersehbar gekennzeichnet. */
	public function Header() {
		if ( empty( $this->quote['test'] ) ) {
			return;
		}
		$this->SetFillColor( 176, 32, 24 );
		$this->Rect( 0, 0, 210, 11, 'F' );
		$this->font( 13, 'B' );
		$this->SetTextColor( 255 );
		$this->SetXY( 0, 3 );
		$this->Cell( 210, 5, 'Testangebot, nicht gültig', 0, 0, 'C' );
		// Diagonaler Schriftzug hinter dem Inhalt, um 50 Grad um die Seitenmitte gedreht.
		$this->font( 80, 'B' );
		$this->SetTextColor( 248, 222, 219 );
		$cos = cos( deg2rad( 50 ) );
		$sin = sin( deg2rad( 50 ) );
		$x   = 105 * $this->k;
		$y   = ( $this->h - 148 ) * $this->k;
		$this->_out( sprintf( 'q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm', $cos, $sin, -$sin, $cos, $x, $y, -$x, -$y ) );
		$this->SetXY( 0, 133 );
		$this->Cell( 210, 30, 'TESTANGEBOT', 0, 0, 'C' );
		$this->_out( 'Q' );
	}

	public function Footer() {
		$this->font( 8.5 );
		$this->gray( 105 );
		$parts = array_filter( array_map( 'trim', explode( "\n", $this->settings['contact'] ) ) );
		array_unshift( $parts, $this->settings['company'] );
		$y = 279;
		foreach ( array_slice( $this->wrap( implode( '  ·  ', array_filter( $parts ) ), 145 ), 0, 3 ) as $line ) {
			$this->text_at( self::LEFT, $y, $line );
			$y += 4;
		}
		$this->SetXY( self::RIGHT - 9, 279 );
		$this->Cell( 0, 5, $this->PageNo() . ' / {nb}' );
	}

	private function compose() {
		$q = $this->quote;
		$s = $this->settings;
		$this->AddPage();
		$this->letterhead();

		// Empfänger links, Eckdaten rechts.
		$this->SetY( 52 );
		foreach ( array_filter( array( $q['company'], $q['customer'], $q['phone'], $q['email'] ) ) as $i => $line ) {
			$this->paragraph( $line, 80, 11, 5.2 );
		}
		$after = $this->GetY();
		$this->SetY( 52 );
		foreach (
			array(
				'Angebotsnummer' => $q['number'],
				'Datum'          => self::date( $q['created'] ),
				'Gültig bis'     => self::date( $q['valid'] ),
				'Ansprechpartner' => $q['seller'],
			) as $label => $value
		) {
			$y = $this->GetY();
			$this->font( 10 );
			$this->gray( 105 );
			$this->text_at( 118, $y, $label );
			$this->gray( 25 );
			foreach ( $this->wrap( $value, 42 ) as $line ) {
				$this->text_at( 148, $y, $line );
				$y += 5.2;
			}
			$this->SetY( $y );
		}

		$this->SetY( max( $after, $this->GetY(), 72 ) + 12 );
		$this->paragraph( 'Angebot' . ( $q['occasion'] ? ': ' . $q['occasion'] : '' ), 170, 20, 9, 'B' );
		$this->Ln( 1 );
		$facts = self::date( $q['date'], true ) . ( $q['time'] ? ', ' . $q['time'] . ' Uhr' : '' )
			. '  ·  ' . number_format( $q['persons'], 0, ',', '.' ) . ( 1 === $q['persons'] ? ' Person' : ' Personen' );
		$this->paragraph( $facts, 170, 12, 6 );
		$this->Ln( 5 );
		if ( $s['intro'] ) {
			$this->paragraph( $s['intro'], 160, 10.5, 5.2 );
			$this->Ln( 5 );
		}

		$this->table_head();
		$this->row( 'Grundpreis', '', '', 'pauschal', $q['base'], $q['base_tax'] ?? null );
		foreach ( $q['lines'] as $line ) {
			$this->row( $line['name'], $line['category'], $line['desc'], empty( $line['flat'] ) ? Money::format( $line['price'] ) . ' × ' . number_format( $q['persons'], 0, ',', '.' ) : 'pauschal', $line['amount'], $line['tax'] ?? null );
		}
		$this->total();

		$note = isset( $q['taxes'] ) ? $s['price_note'] : $s['tax_note'];
		if ( $note ) {
			$this->paragraph( $note, 170, 9.5, 4.8, '', 90 );
		}
		if ( $q['note'] ) {
			$this->Ln( 6 );
			$this->room( 16 );
			$this->paragraph( 'Anmerkungen', 170, 10.5, 5.5, 'B' );
			$this->paragraph( $q['note'], 160, 10.5, 5.2 );
		}
		if ( $s['closing'] ) {
			$this->Ln( 7 );
			$this->paragraph( $s['closing'], 160, 10.5, 5.2 );
		}
	}

	private function letterhead() {
		$logo = $this->settings['logo'] ? get_attached_file( $this->settings['logo'] ) : '';
		if ( $logo && is_readable( $logo ) ) {
			$size = getimagesize( $logo );
			if ( $size && $size[0] && $size[1] ) {
				$scale = min( 65 / $size[0], 22 / $size[1] );
				try {
					$this->Image( $logo, self::LEFT, 16, $size[0] * $scale, $size[1] * $scale, IMAGETYPE_PNG === $size[2] ? 'PNG' : 'JPG' );
					return;
				} catch ( \Exception $e ) {
					error_log( 'Event-Angebot: Logo nicht lesbar: ' . $e->getMessage() ); // Weiter mit dem Firmennamen.
				}
			}
		}
		$this->SetY( 20 );
		$this->paragraph( $this->settings['company'], 170, 17, 8, 'B' );
	}

	private function table_head() {
		$y = $this->GetY();
		$this->font( 9.5 );
		$this->gray( 105 );
		$this->text_at( self::LEFT, $y, 'Leistung' );
		if ( isset( $this->quote['taxes'] ) ) {
			$this->right_at( 118, $y, 'MwSt.' );
		}
		$this->right_at( 155, $y, isset( $this->quote['taxes'] ) ? 'Einzelpreis' : 'Preis pro Person' );
		$this->right_at( self::RIGHT, $y, isset( $this->quote['taxes'] ) ? 'Betrag netto' : 'Betrag' );
		$this->rule( $y + 6, 0.5, true );
		$this->SetY( $y + 8.5 );
	}

	private function row( $name, $category, $desc, $unit, $amount, $tax ) {
		$this->font( 11, 'B' );
		$names = $this->wrap( $name, 78 );
		$this->font( 9.5 );
		$sub    = $this->wrap( implode( ': ', array_filter( array( $category, $desc ) ) ), 78 );
		$sub    = array_filter( $sub, 'strlen' );
		$height = count( $names ) * 5.2 + count( $sub ) * 4.6 + 2.5;
		if ( $this->GetY() + $height > self::BOTTOM ) {
			$this->AddPage();
			$this->SetY( 20 );
			$this->table_head();
		}
		$y = $this->GetY();
		$this->font( 11 );
		$this->gray( 25 );
		if ( null !== $tax ) {
			$this->right_at( 118, $y, Money::rate( $tax ) );
		}
		$this->right_at( 155, $y, $unit );
		$this->right_at( self::RIGHT, $y, Money::format( $amount ) );
		$this->font( 11, 'B' );
		foreach ( $names as $line ) {
			$this->text_at( self::LEFT, $y, $line );
			$y += 5.2;
		}
		$this->font( 9.5 );
		$this->gray( 90 );
		foreach ( $sub as $line ) {
			$this->text_at( self::LEFT, $y, $line );
			$y += 4.6;
		}
		$this->rule( $y + 2.5, 0.15 );
		$this->SetY( $y + 5 );
	}

	private function total() {
		$taxes = $this->quote['taxes'] ?? array();
		$this->room( 26 + 6 * count( $taxes ) );
		if ( $taxes ) {
			$rows = array( array( 'Summe netto', $this->quote['net'] ) );
			foreach ( $taxes as $tax ) {
				$rows[] = array( Money::rate( $tax['rate'] ) . ' MwSt. auf ' . Money::format( $tax['net'] ), $tax['amount'] );
			}
			$this->font( 11 );
			$this->gray( 25 );
			foreach ( $rows as $row ) {
				$this->right_at( 155, $this->GetY(), $row[0] );
				$this->right_at( self::RIGHT, $this->GetY(), Money::format( $row[1] ) );
				$this->SetY( $this->GetY() + 6 );
			}
			$this->SetY( $this->GetY() + 1.5 );
		}
		list( $r, $g, $b ) = $this->rgb( $this->settings['color'] );
		$y = $this->GetY() + 1;
		$this->SetFillColor( $r, $g, $b );
		$this->Rect( self::LEFT, $y, 170, 13, 'F' );
		list( $r, $g, $b ) = $this->rgb( Store::on_color( $this->settings['color'] ) );
		$this->SetTextColor( $r, $g, $b );
		$this->font( 14, 'B' );
		$this->text_at( self::LEFT + 4, $y + 4, isset( $this->quote['taxes'] ) ? 'Gesamtpreis brutto' : 'Gesamtpreis' );
		$this->right_at( self::RIGHT - 4, $y + 4, Money::format( $this->quote['total'] ) );
		$this->SetY( $y + 17 );
	}

	private function paragraph( $text, $width, $size, $leading, $style = '', $gray = 25 ) {
		$this->font( $size, $style );
		foreach ( $this->wrap( $text, $width ) as $line ) {
			$this->room( $leading );
			// Nach einem Seitenwechsel hat die Fußzeile Schrift und Farbe geändert.
			$this->font( $size, $style );
			$this->gray( $gray );
			$this->text_at( self::LEFT, $this->GetY(), $line );
			$this->SetY( $this->GetY() + $leading );
		}
	}

	private function room( $height ) {
		if ( $this->GetY() + $height > self::BOTTOM ) {
			$this->AddPage();
			$this->SetY( 20 );
		}
	}

	/** Umbruch nach Wörtern; zu lange Wörter werden getrennt. */
	private function wrap( $text, $width ) {
		$out  = array();
		$text = preg_replace( '/[\x{10000}-\x{10FFFF}\x{FE0F}\x{200D}]/u', '', $text ); // Emojis fehlen in der Schrift.
		foreach ( explode( "\n", str_replace( "\r", '', $text ) ) as $source ) {
			$line = '';
			foreach ( explode( ' ', $source ) as $word ) {
				$try = '' === $line ? $word : $line . ' ' . $word;
				if ( $this->GetStringWidth( $try ) <= $width ) {
					$line = $try;
					continue;
				}
				if ( '' !== $line ) {
					$out[] = $line;
				}
				while ( $this->GetStringWidth( $word ) > $width ) {
					$n = mb_strlen( $word ) - 1;
					while ( $n > 1 && $this->GetStringWidth( mb_substr( $word, 0, $n ) ) > $width ) {
						--$n;
					}
					$out[] = mb_substr( $word, 0, $n );
					$word  = mb_substr( $word, $n );
				}
				$line = $word;
			}
			$out[] = $line;
		}
		return $out;
	}

	private function font( $size, $style = '' ) {
		$this->SetFont( 'Source', $style, $size );
	}

	private function gray( $value ) {
		$this->SetTextColor( $value );
	}

	private function text_at( $x, $y, $text ) {
		$this->SetXY( $x, $y );
		$this->cMargin = 0;
		$this->Cell( 0, 5, $text );
	}

	private function right_at( $x, $y, $text ) {
		$this->cMargin = 0;
		$this->SetXY( $x - 60, $y );
		$this->Cell( 60, 5, $text, 0, 0, 'R' );
	}

	private function rule( $y, $width, $brand = false ) {
		list( $r, $g, $b ) = $brand ? $this->rgb( $this->settings['color'] ) : array( 200, 205, 206 );
		$this->SetDrawColor( $r, $g, $b );
		$this->SetLineWidth( $width );
		$this->Line( self::LEFT, $y, self::RIGHT, $y );
	}

	private function rgb( $hex ) {
		return array_map( 'hexdec', str_split( substr( $hex, 1 ), 2 ) );
	}

	private static function date( $ymd, $weekday = false ) {
		$date = \DateTime::createFromFormat( '!Y-m-d', $ymd );
		$days = array( 'Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag' );
		return ( $weekday ? $days[ (int) $date->format( 'w' ) ] . ', ' : '' ) . $date->format( 'd.m.Y' );
	}
}
