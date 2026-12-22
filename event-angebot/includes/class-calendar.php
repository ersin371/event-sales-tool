<?php
namespace EventAngebot;

defined( 'ABSPATH' ) || exit;

/**
 * Liest belegte Tage aus einem Google-Kalender über dessen private iCal-Adresse.
 * Titel und Details der Termine werden weder gespeichert noch weitergegeben.
 */
class Calendar {

	const CACHE = 'ea_calendar';

	public static function enabled() {
		return (bool) get_option( 'ea_calendar_url' );
	}

	public static function valid_url( $url ) {
		return (bool) preg_match( '#^https://calendar\.google\.com/calendar/ical/[^/\s?]+/(private-[^/\s?]+|public)/(basic|full)\.ics$#', $url );
	}

	/** free, busy oder unknown. Nur "unknown", wenn der Kalender nicht gelesen werden konnte. */
	public static function status( $date ) {
		$events = self::events();
		if ( is_wp_error( $events ) ) {
			return 'unknown';
		}
		return self::busy_days( $events, $date, $date ) ? 'busy' : 'free';
	}

	/** Termine als Tage und Wiederholungsregeln, kurz zwischengespeichert. */
	public static function events() {
		$events = get_transient( self::CACHE );
		if ( is_array( $events ) ) {
			return $events;
		}
		$response = wp_safe_remote_get( get_option( 'ea_calendar_url' ), array( 'timeout' => 8 ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		if ( 200 !== $code || false === strpos( $body, 'BEGIN:VCALENDAR' ) || false === strpos( $body, 'END:VCALENDAR' ) ) {
			return new \WP_Error( 'ea_calendar', 404 === $code ? 'Google findet den Kalender nicht. Bitte die private iCal-Adresse neu kopieren.' : "Google liefert keinen lesbaren Kalender (Antwort $code)." );
		}
		$events = self::parse( $body );
		set_transient( self::CACHE, $events, MINUTE_IN_SECONDS );
		return $events;
	}

	/** Alle belegten Tage von $from bis $to (jeweils Y-m-d, einschließlich). */
	public static function busy_days( array $events, $from, $to ) {
		$busy = array();
		foreach ( $events as $event ) {
			$first = self::shift( $from, -$event['days'] + 1 );
			foreach ( self::starts( $event, $first, $to ) as $start ) {
				for ( $i = 0; $i < $event['days']; $i++ ) {
					$day = self::shift( $start, $i );
					if ( $day >= $from && $day <= $to ) {
						$busy[ $day ] = true;
					}
				}
			}
		}
		ksort( $busy );
		return array_keys( $busy );
	}

	public static function parse( $ics ) {
		$zone = wp_timezone();
		if ( preg_match( '/^X-WR-TIMEZONE:(\S+)/m', $ics, $match ) ) {
			$zone = self::zone( $match[1], $zone );
		}
		$ics       = preg_replace( '/\r?\n[ \t]/', '', $ics ); // Umgebrochene Zeilen zusammensetzen.
		$events    = array();
		$overrides = array();
		preg_match_all( '/^BEGIN:VEVENT\r?$(.*?)^END:VEVENT\r?$/ms', $ics, $blocks );
		foreach ( $blocks[1] as $block ) {
			$block  = preg_replace( '/^BEGIN:VALARM.*?^END:VALARM\r?$/ms', '', $block );
			$fields = array( 'EXDATE' => array() );
			foreach ( preg_split( '/\r?\n/', trim( $block ) ) as $line ) {
				if ( ! preg_match( '/^([A-Z-]+)((?:;[^:"]*(?:"[^"]*")?)*):(.*)$/', $line, $m ) ) {
					continue;
				}
				$tz = preg_match( '/;TZID="?([^;":]+)/', $m[2], $t ) ? self::zone( $t[1], $zone ) : $zone;
				if ( 'EXDATE' === $m[1] ) {
					foreach ( explode( ',', $m[3] ) as $value ) {
						$fields['EXDATE'][] = self::moment( $value, $tz, $zone );
					}
				} elseif ( in_array( $m[1], array( 'DTSTART', 'DTEND', 'RECURRENCE-ID' ), true ) ) {
					$fields[ $m[1] ] = self::moment( $m[3], $tz, $zone );
				} elseif ( in_array( $m[1], array( 'RRULE', 'STATUS', 'UID' ), true ) ) {
					$fields[ $m[1] ] = $m[3];
				}
			}
			$uid = $fields['UID'] ?? '';
			// Verschobene oder abgesagte Einzeltermine einer Serie ersetzen den ursprünglichen Tag.
			if ( ! empty( $fields['RECURRENCE-ID'] ) ) {
				$overrides[ $uid ][] = $fields['RECURRENCE-ID']->format( 'Y-m-d' );
			}
			if ( empty( $fields['DTSTART'] ) || 'CANCELLED' === ( $fields['STATUS'] ?? '' ) ) {
				continue;
			}
			$start = $fields['DTSTART']->format( 'Y-m-d' );
			// Feiern bis in die Früh belegen den Folgetag nicht, deshalb zählt das Ende erst ab 6 Uhr.
			// Ganztägige Termine enden laut iCal um 0 Uhr des Folgetags und passen damit ebenfalls.
			$end      = empty( $fields['DTEND'] ) ? $start : $fields['DTEND']->modify( '-6 hours' )->format( 'Y-m-d' );
			$events[] = array(
				'uid'   => $uid,
				'start' => $start,
				'days'  => max( 1, 1 + self::days_between( $start, $end ) ),
				'rule'  => $fields['RRULE'] ?? '',
				'skip'  => array_map(
					function ( $moment ) {
						return $moment ? $moment->format( 'Y-m-d' ) : '';
					},
					$fields['EXDATE']
				),
			);
		}
		foreach ( $events as &$event ) {
			if ( $event['rule'] ) {
				$event['skip'] = array_merge( $event['skip'], $overrides[ $event['uid'] ] ?? array() );
			}
			unset( $event['uid'] );
		}
		return $events;
	}

	/** Starttage eines Termins zwischen $from und $to, Serien werden aufgelöst. */
	private static function starts( $event, $from, $to ) {
		if ( ! $event['rule'] ) {
			return $event['start'] >= $from && $event['start'] <= $to ? array( $event['start'] ) : array();
		}
		$rule = array();
		foreach ( explode( ';', $event['rule'] ) as $part ) {
			$pair             = explode( '=', $part, 2 );
			$rule[ $pair[0] ] = $pair[1] ?? '';
		}
		$until = isset( $rule['UNTIL'] ) ? self::moment( $rule['UNTIL'], wp_timezone(), wp_timezone() ) : null;
		$last  = $until ? min( $to, $until->format( 'Y-m-d' ) ) : $to;
		$left  = isset( $rule['COUNT'] ) ? (int) $rule['COUNT'] : PHP_INT_MAX;
		$found = array();
		$utc   = new \DateTimeZone( 'UTC' );
		$start = new \DateTimeImmutable( $event['start'], $utc );
		for ( $day = $start; $left > 0 && $day->format( 'Y-m-d' ) <= $last; $day = $day->modify( '+1 day' ) ) {
			$ymd = $day->format( 'Y-m-d' );
			if ( $ymd !== $event['start'] && ! self::matches( $rule, $start, $day ) ) {
				continue;
			}
			--$left;
			if ( $ymd >= $from && ! in_array( $ymd, $event['skip'], true ) ) {
				$found[] = $ymd;
			}
		}
		return $found;
	}

	private static function matches( $rule, $start, $day ) {
		$every   = max( 1, (int) ( $rule['INTERVAL'] ?? 1 ) );
		$weekday = strtoupper( substr( $day->format( 'D' ), 0, 2 ) );
		$byday   = empty( $rule['BYDAY'] ) ? array() : explode( ',', $rule['BYDAY'] );
		$months  = 12 * ( $day->format( 'Y' ) - $start->format( 'Y' ) ) + $day->format( 'n' ) - $start->format( 'n' );
		switch ( $rule['FREQ'] ?? '' ) {
			case 'DAILY':
				return 0 === $start->diff( $day )->days % $every && ( ! $byday || in_array( $weekday, $byday, true ) );
			case 'WEEKLY':
				$weeks = intdiv( $start->modify( 'monday this week' )->diff( $day->modify( 'monday this week' ) )->days, 7 );
				return 0 === $weeks % $every && ( $byday ? in_array( $weekday, $byday, true ) : $day->format( 'N' ) === $start->format( 'N' ) );
			case 'MONTHLY':
				if ( $months % $every ) {
					return false;
				}
				if ( $byday ) {
					$number = (int) ceil( $day->format( 'j' ) / 7 );
					$behind = (int) ceil( ( $day->format( 't' ) - $day->format( 'j' ) + 1 ) / 7 );
					return (bool) array_intersect( array( $weekday, $number . $weekday, '+' . $number . $weekday, '-' . $behind . $weekday ), $byday );
				}
				$dates = empty( $rule['BYMONTHDAY'] ) ? array( $start->format( 'j' ) ) : explode( ',', $rule['BYMONTHDAY'] );
				return in_array( $day->format( 'j' ), $dates, true ) || in_array( (string) ( $day->format( 'j' ) - $day->format( 't' ) - 1 ), $dates, true );
			case 'YEARLY':
				return 0 === $months % ( 12 * $every ) && $day->format( 'j' ) === $start->format( 'j' );
		}
		return false;
	}

	private static function moment( $value, $tz, $zone ) {
		if ( ! preg_match( '/^(\d{8})(?:T(\d{6})(Z?))?$/', trim( $value ), $m ) ) {
			return null;
		}
		if ( empty( $m[2] ) ) {
			return new \DateTimeImmutable( $m[1], $zone );
		}
		return ( new \DateTimeImmutable( $m[1] . 'T' . $m[2], empty( $m[3] ) ? $tz : new \DateTimeZone( 'UTC' ) ) )->setTimezone( $zone );
	}

	private static function zone( $name, $fallback ) {
		try {
			return new \DateTimeZone( trim( $name ) );
		} catch ( \Exception $e ) {
			return $fallback;
		}
	}

	private static function shift( $ymd, $days ) {
		return ( new \DateTimeImmutable( $ymd, new \DateTimeZone( 'UTC' ) ) )->modify( sprintf( '%+d days', $days ) )->format( 'Y-m-d' );
	}

	private static function days_between( $a, $b ) {
		$utc = new \DateTimeZone( 'UTC' );
		return (int) ( new \DateTimeImmutable( $a, $utc ) )->diff( new \DateTimeImmutable( $b, $utc ) )->format( '%r%a' );
	}
}
