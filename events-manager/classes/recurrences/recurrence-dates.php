<?php
namespace EM\Recurrences;

use EM_Bookings, EM_DateTime, EM_Event, EM_Events;

/**
 * The upcoming dates of a recurring event as its booking form's date strip lists them (forms/bookingform/recurring/dates.php): a page of days at a time, each either a date the event can be booked on, a fully booked date, or a day with nothing to book.
 */
class Recurrence_Dates {

	/**
	 * How many of the event's dates one page of the strip holds.
	 * @var int
	 */
	public static $limit = 21;

	/**
	 * Every upcoming occurrence of each event already asked about, by event id and timezone.
	 * @var array
	 */
	protected static $occurrences = array();

	/**
	 * Gets a page of the dates of a recurring event, with what the date strip needs to move to the pages either side of it.
	 *
	 * Accepted arguments:
	 * - timezone: the timezone the dates are in, the event's own by default
	 * - from: the day the page starts on as Y-m-d, the event's next date by default
	 * - direction: 'next' for the page starting on that day, 'previous' for the page ending the day before it
	 * - limit: how many of the event's dates the page holds
	 * - show_empty: whether days with nothing to book are listed (dbem_bookings_dates_show_empty)
	 * - show_fully_booked: whether fully booked dates are shown as such, rather than as days with nothing to book (dbem_bookings_dates_show_fully_booked)
	 *
	 * @param EM_Event $EM_Event
	 * @param array $args
	 * @return array dates (keyed by Y-m-d, each with status, spaces and selectable), start and end (the days the page covers), has_previous, has_next, months (every Y-m the event has dates in), selected (the date chosen when the strip first shows) and timezone
	 */
	public static function get( $EM_Event, $args = array() ) {
		$args = array_merge( array(
			'timezone'          => $EM_Event->event_timezone,
			'from'              => false,
			'direction'         => 'next',
			'limit'             => static::$limit,
			'show_empty'        => (bool) $EM_Event->get_option( 'dbem_bookings_dates_show_empty', 1 ),
			'show_fully_booked' => (bool) $EM_Event->get_option( 'dbem_bookings_dates_show_fully_booked', 1 ),
		), $args );
		$limit  = max( 1, absint( $args['limit'] ) );
		$result = array(
			'dates'        => array(),
			'start'        => false,
			'end'          => false,
			'has_previous' => false,
			'has_next'     => false,
			'months'       => array(),
			'selected'     => false,
			'timezone'     => $args['timezone'],
		);
		$occurrences = static::get_occurrences( $EM_Event, $args['timezone'] );
		if ( empty( $occurrences ) ) {
			return apply_filters( 'em_recurrence_dates_get', $result, $EM_Event, $args );
		}
		$event_dates = array_keys( $occurrences );
		foreach ( $event_dates as $date ) {
			$result['months'][ substr( $date, 0, 7 ) ] = true;
		}
		$result['months'] = array_keys( $result['months'] );

		$from = preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', (string) $args['from'] ) ? $args['from'] : $event_dates[0];
		if ( $args['direction'] === 'previous' ) {
			$candidates = array_reverse( array_filter( $event_dates, function ( $date ) use ( $from ) {
				return $date < $from;
			} ) );
		} else {
			$candidates = array_values( array_filter( $event_dates, function ( $date ) use ( $from ) {
				return $date >= $from;
			} ) );
		}

		// the page is counted in dates that will be shown, and gives up on a long run of dates that are left out rather than load every one of them
		$dates    = array();
		$examined = 0;
		$reached  = false;
		foreach ( $candidates as $date ) {
			if ( count( $dates ) >= $limit || $examined >= $limit * 5 ) {
				break;
			}
			$examined++;
			$reached         = $date;
			$recurrence_date = static::get_date( $EM_Event, $occurrences[ $date ], $args );
			if ( $args['show_empty'] || $recurrence_date['status'] !== 'unavailable' ) {
				$dates[ $date ] = $recurrence_date;
			}
		}
		if ( $args['direction'] === 'previous' ) {
			$result['start'] = $reached ?: $from;
			$result['end']   = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
			$dates           = array_reverse( $dates, true );
		} else {
			$result['start'] = $from;
			$result['end']   = $reached ?: $from;
		}
		$result['has_previous'] = $event_dates[0] < $result['start'];
		$result['has_next']     = end( $event_dates ) > $result['end'];

		if ( $args['show_empty'] && $reached ) {
			// every day the page covers is listed, the ones the event does not run on among them
			$day = $result['start'];
			while ( $day <= $result['end'] ) {
				$result['dates'][ $day ] = isset( $dates[ $day ] ) ? $dates[ $day ] : array( 'status' => 'unavailable', 'spaces' => 0, 'selectable' => false );
				$day                     = gmdate( 'Y-m-d', strtotime( $day . ' +1 day' ) );
			}
		} else {
			$result['dates'] = $dates;
		}

		if ( !$args['from'] ) {
			foreach ( $result['dates'] as $date => $recurrence_date ) {
				if ( $recurrence_date['status'] === 'available' ) {
					$result['selected'] = $date;
					break;
				}
			}
		}
		return apply_filters( 'em_recurrence_dates_get', $result, $EM_Event, $args );
	}

	/**
	 * Gets what the date strip shows for one date from the occurrences of the event on it, which are loaded here to read their bookings.
	 * @param EM_Event $EM_Event the recurring event
	 * @param array $event_ids the occurrences on the date, as event ids or event:timeslot ids
	 * @param array $args as passed to get()
	 * @return array status (available, fully-booked or unavailable), spaces (those left over the occurrences that can be booked) and selectable
	 */
	public static function get_date( $EM_Event, $event_ids, $args = array() ) {
		$spaces       = 0;
		$available    = false;
		$fully_booked = false;
		$waitable     = false;
		foreach ( $event_ids as $event_id ) {
			$occurrence = em_get_event( $event_id );
			if ( !$occurrence->event_id || !$occurrence->event_rsvp || $occurrence->event_active_status === 0 ) {
				continue;
			}
			$EM_Bookings      = $occurrence->get_bookings();
			$available_spaces = $EM_Bookings->get_available_spaces();
			$is_fully_booked  = $available_spaces <= 0 && !EM_Bookings::$disable_restrictions;
			// as in forms/bookingform/timeslots/timeslot.php, a full occurrence may still be one to choose, such as to join its waitlist
			$can_book = apply_filters( 'em_booking_timeslot_can_book', $EM_Bookings->is_open(), $occurrence, $is_fully_booked );
			if ( $is_fully_booked ) {
				$fully_booked = true;
				$waitable     = $waitable || $can_book;
			} elseif ( $can_book ) {
				$available = true;
				$spaces   += $available_spaces;
			}
		}
		if ( $available ) {
			$recurrence_date = array( 'status' => 'available', 'spaces' => $spaces, 'selectable' => true );
		} elseif ( $fully_booked && !empty( $args['show_fully_booked'] ) ) {
			// a full date is only worth choosing when its full times are listed for it
			$timeslot_options = em_booking_timeslots_get_display_options( $EM_Event );
			$recurrence_date  = array( 'status' => 'fully-booked', 'spaces' => 0, 'selectable' => $waitable && $timeslot_options['show_unavailable'] );
		} else {
			$recurrence_date = array( 'status' => 'unavailable', 'spaces' => 0, 'selectable' => false );
		}
		return apply_filters( 'em_recurrence_dates_get_date', $recurrence_date, $EM_Event, $event_ids, $args );
	}

	/**
	 * Gets every upcoming occurrence of a recurring event by the date it starts on in a timezone, without loading the events themselves.
	 * @param EM_Event $EM_Event
	 * @param string $timezone
	 * @return array event ids (event:timeslot for a timeslot) keyed by Y-m-d, in date order
	 */
	public static function get_occurrences( $EM_Event, $timezone = '' ) {
		$timezone = $timezone ?: $EM_Event->event_timezone;
		$key      = $EM_Event->event_id . '|' . $timezone;
		if ( !isset( static::$occurrences[ $key ] ) ) {
			$has_timeslots = $EM_Event->has_timeslots();
			$rows          = EM_Events::get( array(
				'recurrence'     => $EM_Event->event_id,
				'scope'          => 'future',
				'timezone_scope' => $timezone,
				'timeslots'      => $has_timeslots,
				'limit'          => false,
				'array'          => true,
			) );
			$occurrences = array();
			foreach ( $rows as $row ) {
				// both are stored in UTC, and the day an occurrence falls on is the day it starts in the timezone asked for
				$start    = !empty( $row['timeslot_start'] ) ? $row['timeslot_start'] : $row['event_start'];
				$date     = ( new EM_DateTime( $start, 'UTC' ) )->getDate( $timezone );
				$event_id = $has_timeslots && !empty( $row['timeslot_id'] ) ? $row['event_id'] . ':' . $row['timeslot_id'] : $row['event_id'];
				$occurrences[ $date ][ $start . ' ' . $event_id ] = $event_id;
			}
			ksort( $occurrences );
			foreach ( $occurrences as $date => $event_ids ) {
				ksort( $event_ids );
				$occurrences[ $date ] = array_values( $event_ids );
			}
			static::$occurrences[ $key ] = $occurrences;
		}
		return apply_filters( 'em_recurrence_dates_get_occurrences', static::$occurrences[ $key ], $EM_Event, $timezone );
	}

	/**
	 * Gets the date an occurrence of a recurring event starts on in a timezone, which a change of timezone can make the day before or after the date it was chosen on.
	 * @param EM_Event $EM_Event the recurring event
	 * @param string $event_id the occurrence's event id, or event:timeslot for a timeslot
	 * @param string $timezone
	 * @return string|false the date as Y-m-d, or false when the id is not of one of the event's occurrences
	 */
	public static function get_occurrence_date( $EM_Event, $event_id, $timezone = '' ) {
		if ( !preg_match( '/^[0-9]+(:[0-9]+)?$/', (string) $event_id ) ) return false;
		$occurrence = em_get_event( $event_id );
		if ( !$occurrence || !$occurrence->event_id || !$occurrence->is_recurrence() || absint( $occurrence->get_recurring_event()->event_id ) !== absint( $EM_Event->event_id ) ) return false;
		return $occurrence->start()->copy()->setTimezone( $timezone ?: $EM_Event->event_timezone )->getDate();
	}
}
