<?php
namespace EM;

use EM_Event;
use EM_Events;
use EM_Ticket;
use EM_DateTime;
use EM\Recurrences\Recurrence_Set;

/**
 * Outputs schema.org Event structured data as JSON-LD on single event pages, including the schedule and upcoming dates of recurring and repeating events.
 */
class Event_Schema {

	const DAYS = array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' );

	public static function init() {
		add_action( 'wp_head', array( static::class, 'output' ), 20 );
	}

	public static function is_enabled() {
		return (bool) apply_filters( 'em_event_schema_enabled', get_option( 'dbem_schema_enabled', 1 ) );
	}

	public static function output() {
		if ( ! static::is_enabled() || ! is_singular( EM_POST_TYPE_EVENT ) || post_password_required() ) {
			return;
		}
		$EM_Event = em_get_event( get_queried_object_id(), 'post_id' );
		if ( ! $EM_Event instanceof EM_Event || ! $EM_Event->event_id ) {
			return;
		}
		echo static::get_script( $EM_Event );
	}

	/**
	 * @param EM_Event $EM_Event
	 * @return string A script tag holding the JSON-LD graph, or an empty string when there is nothing to describe.
	 */
	public static function get_script( $EM_Event ) {
		$graph = static::get_graph( $EM_Event );
		if ( ! $graph ) {
			return '';
		}
		$data = array( '@context' => 'https://schema.org', '@graph' => $graph );
		// JSON_HEX_TAG keeps a "</script>" inside event text from closing the tag, which matters because slashes are left unescaped.
		$json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
		return $json ? '<script type="application/ld+json" class="em-event-schema">' . $json . "</script>\n" : '';
	}

	/**
	 * @param EM_Event $EM_Event
	 * @return array List of schema.org nodes for the page.
	 */
	public static function get_graph( $EM_Event ) {
		$graph = array();
		if ( $EM_Event->is_published() && $EM_Event->event_status == 1 ) {
			if ( $EM_Event->is_recurring( true ) ) {
				$graph = static::get_series_graph( $EM_Event );
			} else {
				foreach ( static::get_dated_events( $EM_Event, static::get_occurrences_limit( $EM_Event ) ) as $Dated_Event ) {
					$graph[] = static::get_event( $Dated_Event );
				}
			}
		}
		return apply_filters( 'em_event_schema_graph', array_values( array_filter( $graph ) ), $EM_Event );
	}

	/**
	 * Describes one dated event, which may be a single event, a recurrence, or a repeated event with its own page.
	 *
	 * @param EM_Event $EM_Event
	 * @return array
	 */
	public static function get_event( $EM_Event ) {
		$url  = $EM_Event->get_permalink();
		$data = array(
			'@type'       => 'Event',
			'@id'         => static::get_id( $EM_Event ),
			'name'        => static::clean_text( $EM_Event->event_name ),
			'description' => static::get_description( $EM_Event ),
			'url'         => $url,
			'startDate'   => static::format_date( $EM_Event, 'start' ),
			'endDate'     => static::format_date( $EM_Event, 'end' ),
			'eventStatus' => $EM_Event->is_cancelled() ? 'https://schema.org/EventCancelled' : 'https://schema.org/EventScheduled',
		);
		$data  = array_merge( $data, static::get_common( $EM_Event ) );
		$offers = static::get_offers( $EM_Event );
		if ( $offers ) {
			$data['offers'] = $offers;
		}
		return apply_filters( 'em_event_schema', array_filter( $data ), $EM_Event );
	}

	/**
	 * A recurring or repeating event: an EventSeries carrying the recurrence pattern, plus a dated Event for each upcoming occurrence pointing back to it.
	 *
	 * @param EM_Event $EM_Event the recurring or repeating parent
	 * @return array
	 */
	public static function get_series_graph( $EM_Event ) {
		$series_id = $EM_Event->get_permalink() . '#series';
		// startDate, endDate and location stay on the series although schema.org suggests leaving dates to the schedule, because Google validates an EventSeries as an Event and reports it as invalid without them.
		$series = array(
			'@type'       => 'EventSeries',
			'@id'         => $series_id,
			'name'        => static::clean_text( $EM_Event->event_name ),
			'description' => static::get_description( $EM_Event ),
			'url'         => $EM_Event->get_permalink(),
			'startDate'   => static::format_date( $EM_Event, 'start' ),
			'endDate'     => static::format_date( $EM_Event, 'end' ),
			'eventStatus' => $EM_Event->is_cancelled() ? 'https://schema.org/EventCancelled' : 'https://schema.org/EventScheduled',
		);
		$series    = array_merge( $series, static::get_common( $EM_Event ) );
		$schedules = static::get_schedules( $EM_Event );
		if ( $schedules ) {
			$series['eventSchedule'] = count( $schedules ) > 1 ? $schedules : current( $schedules );
		}
		$graph       = array();
		$occurrences = array();
		$limit       = static::get_occurrences_limit( $EM_Event );
		foreach ( static::get_occurrences( $EM_Event ) as $occurrence ) {
			foreach ( static::get_dated_events( $occurrence, max( 1, $limit - count( $occurrences ) ) ) as $Dated_Event ) {
				if ( count( $occurrences ) >= $limit ) {
					break 2;
				}
				if ( $Dated_Event->is_timeslot() && $Dated_Event->end()->getTimestamp() < time() ) {
					continue;
				}
				$node = static::get_event( $Dated_Event );
				if ( $node ) {
					$node['superEvent'] = array( '@id' => $series_id );
					$occurrences[]      = array( '@id' => $node['@id'] );
					$graph[]            = $node;
				}
			}
		}
		if ( $occurrences ) {
			$series['subEvent'] = $occurrences;
		}
		array_unshift( $graph, apply_filters( 'em_event_schema_series', array_filter( $series ), $EM_Event ) );
		return $graph;
	}

	/**
	 * @param EM_Event $EM_Event
	 * @return EM_Event[] The next upcoming occurrences of a recurring or repeating event, cancelled ones included so they can be marked as such.
	 */
	public static function get_occurrences( $EM_Event ) {
		$set_ids = array_map( 'absint', array_keys( $EM_Event->get_recurrence_sets()->include ) );
		$limit   = static::get_occurrences_limit( $EM_Event );
		if ( ! $set_ids || ! $limit ) {
			return array();
		}
		return EM_Events::get( array(
			'recurrence_set' => $set_ids,
			'scope'          => 'future',
			'limit'          => $limit,
			'orderby'        => 'event_start',
			'order'          => 'ASC',
			'status'         => 1,
			'active'         => null,
			'cancelled'      => null,
			'timeslots'      => false,
			'blog'           => false,
		) );
	}

	/**
	 * @param EM_Event $EM_Event the recurring or repeating parent
	 * @return int How many dated events, counting each timeslot as one, are listed for the series.
	 */
	public static function get_occurrences_limit( $EM_Event ) {
		return absint( apply_filters( 'em_event_schema_occurrences_limit', 10, $EM_Event ) );
	}

	/**
	 * Google asks for a separate Event per performance, so a date split into timeslots is described once per timeslot rather than as one event spanning them all.
	 *
	 * With a limit, only that many upcoming timeslots are described: each one is a node with its own offers and the queries their availability costs, and a diary of appointments has thousands, which made one page view run some 100,000 queries.
	 *
	 * @param EM_Event $EM_Event a single event, recurrence or repeated event
	 * @param int $limit the most timeslots to describe, past ones left out, or 0 for every timeslot
	 * @return EM_Event[] The event itself, or one event per timeslot when it has more than one, cancelled timeslots included.
	 */
	public static function get_dated_events( $EM_Event, $limit = 0 ) {
		if ( $EM_Event->is_timeslot() || ! $EM_Event->get_option( 'dbem_event_timeranges_enabled' ) ) {
			return array( $EM_Event );
		}
		$events = array();
		$slots  = 0;
		foreach ( $EM_Event->get_timeranges()->get_timeslots() as $Timeslot ) {
			if ( ! $Timeslot->timeslot_id ) {
				continue;
			}
			$slots++;
			if ( $limit && count( $events ) >= $limit ) {
				if ( $slots > 1 ) {
					break;
				}
				continue;
			}
			// Judged on the slot's own row, since loading a dated event for each slot that has passed cost a long-running diary hundreds of queries.
			if ( $limit && $Timeslot->end->getTimestamp() < time() ) {
				continue;
			}
			$events[] = em_get_event( $EM_Event->event_id . ':' . $Timeslot->timeslot_id );
		}
		// A date whose timeslots have all passed is described once, as itself.
		return $slots > 1 && $events ? $events : array( $EM_Event );
	}

	/**
	 * @param EM_Event $EM_Event
	 * @return array One schema.org Schedule per include set and time range.
	 */
	public static function get_schedules( $EM_Event ) {
		$Recurrence_Sets = $EM_Event->get_recurrence_sets();
		$except          = array();
		foreach ( $Recurrence_Sets->exclude as $Recurrence_Set ) {
			foreach ( $Recurrence_Set->get_recurrence_days() as $timestamp ) {
				$except[] = ( new EM_DateTime( $timestamp, $Recurrence_Set->timezone ) )->format( 'Y-m-d' );
			}
		}
		$schedules = array();
		foreach ( $Recurrence_Sets->include as $Recurrence_Set ) {
			foreach ( static::get_set_schedules( $Recurrence_Set, $except ) as $schedule ) {
				$schedules[] = apply_filters( 'em_event_schema_schedule', $schedule, $Recurrence_Set, $EM_Event );
			}
		}
		return array_values( array_filter( $schedules ) );
	}

	/**
	 * @param Recurrence_Set $Recurrence_Set
	 * @param string[] $except Excluded dates as Y-m-d.
	 * @return array
	 */
	protected static function get_set_schedules( $Recurrence_Set, $except = array() ) {
		$base     = array( '@type' => 'Schedule' );
		$timezone = (string) $Recurrence_Set->timezone;
		if ( $timezone && in_array( $timezone, timezone_identifiers_list(), true ) ) {
			$base['scheduleTimezone'] = $timezone;
		}
		$interval = max( 1, absint( $Recurrence_Set->interval ) );
		$days     = array();
		foreach ( explode( ',', (string) $Recurrence_Set->byday ) as $day ) {
			if ( is_numeric( $day ) && isset( static::DAYS[ $day ] ) ) {
				$days[] = 'https://schema.org/' . static::DAYS[ $day ];
			}
		}
		$ranges = array();
		if ( $Recurrence_Set->freq === 'on' ) {
			foreach ( (array) $Recurrence_Set->recurrence_dates as $date ) {
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) ) {
					$ranges[] = array( 'startDate' => $date, 'endDate' => $date, 'repeatCount' => 1 );
				}
			}
		} else {
			$range = array(
				'startDate' => $Recurrence_Set->start_date,
				'endDate'   => $Recurrence_Set->end_date,
			);
			switch ( $Recurrence_Set->freq ) {
				case 'daily':
					$range['repeatFrequency'] = 'P' . $interval . 'D';
					break;
				case 'weekly':
					$range['repeatFrequency'] = 'P' . $interval . 'W';
					$range['byDay']           = $days;
					break;
				case 'monthly':
					$range['repeatFrequency'] = 'P' . $interval . 'M';
					$range['byDay']           = $days;
					if ( $Recurrence_Set->byweekno ) {
						$range['byMonthWeek'] = (int) $Recurrence_Set->byweekno;
					}
					break;
				case 'yearly':
					$range['repeatFrequency'] = 'P' . $interval . 'Y';
					$start                    = new EM_DateTime( $Recurrence_Set->start_date, $Recurrence_Set->timezone );
					$range['byMonth']         = (int) $start->format( 'n' );
					$range['byMonthDay']      = (int) $start->format( 'j' );
					break;
				default:
					return array();
			}
			$range['exceptDate'] = array_values( array_unique( array_filter( $except, function ( $date ) use ( $range ) {
				return $date >= $range['startDate'] && $date <= $range['endDate'];
			} ) ) );
			$ranges[] = $range;
		}
		$times = array();
		if ( ! $Recurrence_Set->all_day ) {
			foreach ( $Recurrence_Set->get_timeranges()->get_timeranges() as $Timerange ) {
				if ( ! $Timerange->is_all_day() ) {
					$times[] = array( 'startTime' => $Timerange->timerange_start, 'endTime' => $Timerange->timerange_end );
				}
			}
		}
		if ( ! $times ) {
			$times[] = array();
		}
		$duration_days = absint( $Recurrence_Set->duration );
		$schedules     = array();
		foreach ( $ranges as $range ) {
			foreach ( $times as $time ) {
				$schedule = array_merge( $base, $range, $time );
				if ( $duration_days ) {
					$schedule['duration'] = static::iso_duration( $duration_days, $time );
				}
				$schedules[] = array_filter( $schedule, function ( $value ) {
					return $value !== array() && $value !== null && $value !== '';
				} );
			}
		}
		return $schedules;
	}

	/**
	 * @param int $days Extra days each occurrence runs into.
	 * @param array $time startTime and endTime of the occurrence, if timed.
	 * @return string ISO 8601 duration.
	 */
	protected static function iso_duration( $days, $time ) {
		$seconds = $days * DAY_IN_SECONDS;
		if ( ! empty( $time['startTime'] ) && ! empty( $time['endTime'] ) ) {
			$seconds += strtotime( '1970-01-01 ' . $time['endTime'] . ' UTC' ) - strtotime( '1970-01-01 ' . $time['startTime'] . ' UTC' );
		}
		$d        = intdiv( $seconds, DAY_IN_SECONDS );
		$h        = intdiv( $seconds % DAY_IN_SECONDS, HOUR_IN_SECONDS );
		$m        = intdiv( $seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS );
		$duration = 'P' . ( $d ? $d . 'D' : '' );
		if ( $h || $m ) {
			$duration .= 'T' . ( $h ? $h . 'H' : '' ) . ( $m ? $m . 'M' : '' );
		}
		return $duration === 'P' ? 'P0D' : $duration;
	}

	/**
	 * Image, location, attendance mode and organizers, shared by series and dated events.
	 *
	 * @param EM_Event $EM_Event
	 * @return array
	 */
	protected static function get_common( $EM_Event ) {
		$data  = array();
		$image = $EM_Event->get_image_url();
		if ( $image ) {
			$data['image'] = array( $image );
		}
		$attendance = $EM_Event->get_schema_attendance();
		// A URL is a plain link rather than a virtual location in bookings, but an event whose only location is a link is described as online here, since search engines report an event with no location as invalid.
		if ( ! $attendance && $EM_Event->has_event_location() && $EM_Event->event_location_type === \EM_Event_Locations\URL::$type ) {
			$url = $EM_Event->get_event_location()->get_public_url();
			if ( $url ) {
				$attendance = array(
					'eventAttendanceMode' => 'https://schema.org/OnlineEventAttendanceMode',
					'location'            => array( '@type' => 'VirtualLocation', 'url' => $url ),
				);
			}
		}
		$data       = array_merge( $data, $attendance );
		$organizers = static::get_organizers( $EM_Event );
		if ( $organizers ) {
			$data['organizer'] = count( $organizers ) > 1 ? $organizers : current( $organizers );
		}
		return $data;
	}

	/**
	 * @param EM_Event $EM_Event
	 * @return array Organization nodes from the organizers taxonomy; the event owner is never used since that would publish an account holder's name.
	 */
	protected static function get_organizers( $EM_Event ) {
		$organizers = array();
		if ( Organizers::is_enabled() ) {
			$source = $EM_Event->is_recurrence() ? $EM_Event->get_parent() : $EM_Event;
			foreach ( Organizers::get_event_organizers( $source ) as $term ) {
				$organizers[] = array_filter( array(
					'@type' => 'Organization',
					'name'  => static::clean_text( $term->name ),
					'url'   => esc_url_raw( Organizers::get_meta( $term->term_id, 'organizer_website' ) ),
				) );
			}
		}
		return apply_filters( 'em_event_schema_organizers', $organizers, $EM_Event );
	}

	/**
	 * @param EM_Event $EM_Event
	 * @return array Offer nodes for the tickets a guest can see.
	 */
	public static function get_offers( $EM_Event ) {
		$offers = array();
		if ( ! $EM_Event->event_rsvp || ! $EM_Event->get_option( 'dbem_rsvp_enabled' ) || $EM_Event->is_cancelled() ) {
			return $offers;
		}
		$currency = $EM_Event->get_option( 'dbem_bookings_currency' );
		$url      = $EM_Event->get_permalink();
		foreach ( $EM_Event->get_tickets()->tickets as $EM_Ticket ) {
			/* @var EM_Ticket $EM_Ticket */
			// Recurrence tickets store NULL and inherit status, name and restrictions from their parent ticket, which only the shortcut properties resolve.
			if ( ! $EM_Ticket->status || $EM_Ticket->members || static::is_sale_over( $EM_Ticket, $EM_Event ) ) {
				continue;
			}
			$offer = array(
				'@type'         => 'Offer',
				'name'          => static::clean_text( $EM_Ticket->name ),
				'price'         => number_format( (float) $EM_Ticket->get_price(), 2, '.', '' ),
				'priceCurrency' => $currency,
				'url'           => $url,
			);
			$availability = static::get_availability( $EM_Ticket );
			if ( $availability ) {
				$offer['availability'] = $availability;
			}
			if ( ! empty( $EM_Ticket->ticket_start ) ) {
				$offer['validFrom'] = $EM_Ticket->start()->format( 'c' );
			}
			$offers[] = apply_filters( 'em_event_schema_offer', $offer, $EM_Ticket, $EM_Event );
		}
		return array_values( array_filter( $offers ) );
	}

	/**
	 * Whether a ticket can no longer be bought, because its own sale or the event's bookings have closed. Such tickets are left out, as Google only accepts in stock, sold out and preorder offers.
	 * @param EM_Ticket $EM_Ticket
	 * @param EM_Event $EM_Event
	 * @return bool
	 */
	protected static function is_sale_over( $EM_Ticket, $EM_Event ) {
		$now = time();
		return ( ! empty( $EM_Ticket->ticket_end ) && $EM_Ticket->end()->getTimestamp() < $now ) || $EM_Event->rsvp_end()->getTimestamp() <= $now;
	}

	/**
	 * @param EM_Ticket $EM_Ticket
	 * @return string|null schema.org ItemAvailability URL, or null for a ticket not on sale yet, which Google describes by its validFrom date alone.
	 */
	protected static function get_availability( $EM_Ticket ) {
		if ( $EM_Ticket->get_available_spaces() <= 0 ) {
			return 'https://schema.org/SoldOut';
		}
		if ( ! empty( $EM_Ticket->ticket_start ) && $EM_Ticket->start()->getTimestamp() > time() ) {
			return null;
		}
		return 'https://schema.org/InStock';
	}

	/**
	 * @param EM_Event $EM_Event
	 * @return string
	 */
	public static function get_id( $EM_Event ) {
		if ( $EM_Event->is_timeslot() ) {
			return $EM_Event->get_permalink() . '#event-' . absint( $EM_Event->event_id ) . '-' . $EM_Event->timeslot_id;
		}
		return $EM_Event->get_permalink() . ( $EM_Event->is_recurrence() ? '#event-' . $EM_Event->event_id : '#event' );
	}

	/**
	 * @param EM_Event $EM_Event
	 * @param string $when start or end
	 * @return string An ISO 8601 date for all-day events, otherwise a date and time with the event's UTC offset.
	 */
	public static function format_date( $EM_Event, $when ) {
		$EM_DateTime = $when === 'end' ? $EM_Event->end() : $EM_Event->start();
		if ( ! $EM_DateTime->valid ) {
			return '';
		}
		return $EM_Event->event_all_day ? $EM_DateTime->format( 'Y-m-d' ) : $EM_DateTime->format( 'c' );
	}

	/**
	 * @param EM_Event $EM_Event
	 * @return string
	 */
	public static function get_description( $EM_Event ) {
		$text = $EM_Event->post_excerpt ? $EM_Event->post_excerpt : $EM_Event->post_content;
		$text = wp_trim_words( static::clean_text( strip_shortcodes( excerpt_remove_blocks( (string) $text ) ) ), 55, '…' );
		return apply_filters( 'em_event_schema_description', $text, $EM_Event );
	}

	/**
	 * @param string $text
	 * @return string Plain text with tags removed and entities decoded.
	 */
	protected static function clean_text( $text ) {
		// Block tags become spaces first, or adjacent paragraphs run together once the tags are stripped.
		$text = preg_replace( '#<(/?(?:p|div|br|li|ul|ol|h[1-6]|blockquote|tr|td|th|figure|figcaption|section|article|pre)\b[^>]*)>#i', ' <$1>', (string) $text );
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) );
	}
}
Event_Schema::init();
