<?php
namespace EM;

use EM_Booking, EM_Event, EM_Scripts_and_Styles;
use EM\Conversion_Tracking\Destination, EM\Conversion_Tracking\Destinations;

include_once __DIR__ . '/conversion-tracking/destination.php';
include_once __DIR__ . '/conversion-tracking/destinations/gtm.php';
include_once __DIR__ . '/conversion-tracking/destinations/ga4.php';
include_once __DIR__ . '/conversion-tracking/destinations/meta-pixel.php';
include_once __DIR__ . '/conversion-tracking/destinations/umami.php';
include_once __DIR__ . '/conversion-tracking/destinations/plausible.php';
include_once __DIR__ . '/conversion-tracking/destinations/matomo.php';
include_once __DIR__ . '/conversion-tracking/destinations/fathom.php';

/**
 * Conversion tracking: tells the site's analytics and advertising tools about bookings as GA4 ecommerce events, always pushed to the dataLayer for Google Tag Manager, and sent to each destination turned on in the settings (see get_destinations()) through its adapter in includes/js/conversion-tracking.js.
 *
 * A booking reports a purchase, or a lead when it is free (see get_conversion()), in the booking_add reply when it is made. A booking still waiting for an online payment, such as one paid on Stripe's or PayPal's own page, reports nothing until the payment reaches it, and the visitor's browser then claims it once from any page of the site (see get_claim_reply()), so a return from paying or a reload counts it once.
 *
 * On for new installs and off for sites that had Events Manager before (option dbem_conversion_tracking), and nothing is printed or loaded while it is off. Each destination is sent events through the tag the page already has, those that need no more than that are on until turned off, and a tag is added to the site only when asked for the details given (option dbem_conversion_tracking_destinations). The Conversion Tracking add-on sends the same conversions from the server, on em_conversion_tracking_booking.
 */
class Conversion_Tracking {

	/**
	 * AJAX action that hands a visitor's browser the conversions of the bookings it made that have since been paid, see get_claim_reply().
	 * @var string
	 */
	public static $claim_action = 'em_conversion_claim';

	/**
	 * Events whose booking card the page printed, by event ID, for the view_item event, printed with the page's footer.
	 * @var array
	 */
	public static $card_items = array();

	public static function init() {
		add_action( 'init', array( static::class, 'hooks' ) );
		add_filter( 'pre_update_option_dbem_conversion_tracking_destinations', array( static::class, 'sanitize_destinations' ) );
	}

	/**
	 * Attaches conversion tracking while it is on. Runs on init, before the booking actions are handled, see em_init_actions().
	 */
	public static function hooks() {
		if ( ! static::is_enabled() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( static::class, 'enqueue_scripts' ) );
		add_action( 'em_booking_form_header', array( static::class, 'output_form_item' ) );
		add_filter( 'em_booking_checkout_get_card_vars', array( static::class, 'add_card_item' ), 10, 2 );
		add_action( 'wp_footer', array( static::class, 'output_card_items' ) );
		add_filter( 'em_action_booking_add', array( static::class, 'booking_add_reply' ), 110, 2 );
		add_action( 'wp_ajax_' . static::$claim_action, array( static::class, 'claim' ) );
		add_action( 'wp_ajax_nopriv_' . static::$claim_action, array( static::class, 'claim' ) );
	}

	/**
	 * Whether bookings are reported to the site's tags (option dbem_conversion_tracking).
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) apply_filters( 'em_conversion_tracking_is_enabled', (bool) em_get_option( 'dbem_conversion_tracking' ) );
	}

	/**
	 * Enqueues the tracking script on every front-end page, since a visitor can come back from paying to any page, with what it needs to know: where to claim paid bookings, the currency, and the destinations to send events to, with the tags to add.
	 */
	public static function enqueue_scripts() {
		$js_min = EM_Scripts_and_Styles::get_minified_extension_js();
		wp_enqueue_script( 'em-conversion-tracking', plugins_url( 'includes/js/conversion-tracking' . $js_min . '.js', EM_FILE ), array(), EM_VERSION, true );
		wp_localize_script( 'em-conversion-tracking', 'EM_Conversion_Tracking', static::get_script_vars() );
	}

	/**
	 * The tracking script's settings.
	 * @return array
	 */
	public static function get_script_vars() {
		$vars = array(
			'ajaxurl'      => admin_url( 'admin-ajax.php' ),
			'action'       => static::$claim_action,
			'currency'     => em_get_option( 'dbem_bookings_currency', 'USD' ),
			'destinations' => array(),
		);
		foreach ( static::get_enabled_destinations() as $id => $class ) {
			$vars['destinations'][ $id ] = $class::get_script_vars();
		}
		/**
		 * The tracking script's settings, as EM_Conversion_Tracking in the page.
		 * @param array $vars 'ajaxurl', 'action', 'currency' and 'destinations' (by id, what each enabled destination's adapter gets, see Destination::get_script_vars(); an add-on that sends a destination's events from the server adds 'server', the GA4 names of those events, so the browser leaves them out for that destination, or 'relay', with the 'url' of the site's own endpoint and the GA4 names of the 'events' the browser sends there for the add-on to send on, instead of to the destination's tag)
		 */
		return apply_filters( 'em_conversion_tracking_get_script_vars', $vars );
	}

	/* ------------------------------------------------------------------------------------------------------------------
	* Destinations
	* ------------------------------------------------------------------------------------------------------------------ */

	/**
	 * Where bookings can be reported, by id, each a class extending EM\Conversion_Tracking\Destination whose $id is that id. The tracking script sends events to those enabled through its adapter of the same id.
	 * @return string[]
	 */
	public static function get_destinations() {
		/**
		 * Where bookings can be reported, by id. A destination's browser adapter goes in em_conversion_tracking_destinations in the tracking script, under the same id.
		 * @param string[] $destinations class names extending EM\Conversion_Tracking\Destination, by id
		 */
		$destinations = apply_filters( 'em_conversion_tracking_destinations', array(
			'gtm'       => Destinations\GTM::class,
			'ga4'       => Destinations\GA4::class,
			'meta'      => Destinations\Meta_Pixel::class,
			'umami'     => Destinations\Umami::class,
			'plausible' => Destinations\Plausible::class,
			'matomo'    => Destinations\Matomo::class,
			'fathom'    => Destinations\Fathom::class,
		) );
		return array_filter( is_array( $destinations ) ? $destinations : array(), function ( $class, $id ) {
			return is_string( $class ) && is_subclass_of( $class, Destination::class ) && $class::$id === $id;
		}, ARRAY_FILTER_USE_BOTH );
	}

	/**
	 * A destination's class by its id, or null when there is none.
	 * @param string $id
	 * @return string|null
	 */
	public static function get_destination( $id ) {
		$destinations = static::get_destinations();
		return isset( $destinations[ $id ] ) ? $destinations[ $id ] : null;
	}

	/**
	 * The destinations bookings are reported to, by id.
	 * @return string[]
	 */
	public static function get_enabled_destinations() {
		return array_filter( static::get_destinations(), function ( $class ) {
			return $class::is_enabled();
		} );
	}

	/**
	 * The groups the settings list destinations under, by the group a destination names, in the order shown.
	 * @return string[]
	 */
	public static function get_destination_groups() {
		return apply_filters( 'em_conversion_tracking_destination_groups', array(
			'tags'      => __( 'Tag managers', 'events-manager' ),
			'analytics' => __( 'Analytics', 'events-manager' ),
			'ads'       => __( 'Advertising', 'events-manager' ),
		) );
	}

	/**
	 * Cleans dbem_conversion_tracking_destinations as it is saved, keeping each destination's own settings (see Destination::sanitize()).
	 * @param mixed $value
	 * @return array
	 */
	public static function sanitize_destinations( $value ) {
		$value = is_array( $value ) ? $value : array();
		$clean = array();
		foreach ( static::get_destinations() as $id => $class ) {
			$raw = isset( $value[ $id ] ) && is_array( $value[ $id ] ) ? $value[ $id ] : array();
			/**
			 * A destination's settings as saved, for add-ons that print fields in its row to keep their own.
			 * @param array $settings what the destination keeps
			 * @param array $raw what the settings form sent
			 * @param string $class the destination's class
			 */
			$clean[ $id ] = apply_filters( 'em_conversion_tracking_sanitize_destination', $class::sanitize( $raw ), $raw, $class );
		}
		return $clean;
	}

	/**
	 * Prints the destinations in the Conversion Tracking settings, by group.
	 */
	public static function output_settings() {
		$destinations = static::get_destinations();
		foreach ( static::get_destination_groups() as $group => $label ) {
			$classes = array_filter( $destinations, function ( $class ) use ( $group ) {
				return $class::$group === $group;
			} );
			if ( ! $classes ) {
				continue;
			}
			echo '<tr class="em-header em-conversion-tracking-group" data-group="' . esc_attr( $group ) . '"><td colspan="2"><h4>' . esc_html( $label ) . '</h4></td></tr>';
			foreach ( $classes as $class ) {
				$class::output_settings();
			}
		}
	}

	/* ------------------------------------------------------------------------------------------------------------------
	* Conversions
	* ------------------------------------------------------------------------------------------------------------------ */

	/**
	 * What a booking reports: a purchase, a lead for a free booking (or a purchase at zero when dbem_conversion_tracking_free says so), pending while it waits for an online payment that has not reached it yet, or nothing for a booking that was rejected, cancelled, is on a waiting list or is only a hold.
	 *
	 * The value reported is always the booking's total, so a booking paid by deposit converts once, for its total, when its first payment lands.
	 *
	 * @param EM_Booking $EM_Booking
	 * @return string purchase, lead, pending or an empty string
	 */
	public static function get_conversion( $EM_Booking ) {
		$status = (int) $EM_Booking->booking_status;
		if ( empty( $EM_Booking->booking_id ) || in_array( $status, array( 2, 3, 6, 7, 8, 10 ), true ) ) {
			$conversion = '';
		} elseif ( $EM_Booking->get_price() <= 0 ) {
			$conversion = em_get_option( 'dbem_conversion_tracking_free', 'lead' ) === 'purchase' ? 'purchase' : 'lead';
		} elseif ( $status === 4 && (float) $EM_Booking->get_total_paid() <= 0 ) {
			$conversion = 'pending';
		} else {
			$conversion = 'purchase';
		}
		/**
		 * What a booking reports to the site's tags.
		 * @param string $conversion purchase, lead, pending or an empty string for nothing
		 * @param EM_Booking $EM_Booking
		 */
		return apply_filters( 'em_conversion_tracking_get_conversion', $conversion, $EM_Booking );
	}

	/**
	 * The event a converted booking sends, named as GA4 names it (purchase or generate_lead; each destination's adapter maps it to its own, such as Meta's Purchase and Lead), with GA4's ecommerce parameters and the ID that lets a destination drop the copy sent from the server.
	 *
	 * @param EM_Booking $EM_Booking
	 * @param string $conversion purchase or lead
	 * @return array 'event', 'id' and 'params'
	 */
	public static function get_event( $EM_Booking, $conversion ) {
		$name   = $conversion === 'lead' ? 'generate_lead' : 'purchase';
		$params = array(
			'transaction_id' => static::get_transaction_id( $EM_Booking ),
			'value'          => (float) $EM_Booking->get_price(),
			'currency'       => $EM_Booking->get_currency(),
			'items'          => static::get_booking_items( $EM_Booking ),
		);
		if ( $name === 'purchase' ) {
			$params['tax'] = (float) $EM_Booking->get_price_taxes();
		}
		$event = array(
			'event'  => $name,
			'id'     => static::get_event_id( $EM_Booking, $name ),
			'params' => $params,
		);
		/**
		 * The event a converted booking sends to the site's tags, in the browser and from the server.
		 * @param array $event 'event', 'id' and 'params'
		 * @param EM_Booking $EM_Booking
		 * @param string $conversion purchase or lead
		 */
		return apply_filters( 'em_conversion_tracking_get_event', $event, $EM_Booking, $conversion );
	}

	/**
	 * The transaction ID a booking reports: its booking ID, with the site's ID before it on a multisite network whose sites keep their own bookings.
	 * @param EM_Booking $EM_Booking
	 * @return string
	 */
	public static function get_transaction_id( $EM_Booking ) {
		$id = (string) $EM_Booking->booking_id;
		if ( is_multisite() && ! EM_MS_GLOBAL ) {
			$id = get_current_blog_id() . '-' . $id;
		}
		return $id;
	}

	/**
	 * The ID of an event a booking sends, the same in the browser and from the server so a destination that matches them, such as Meta, counts it once.
	 * @param EM_Booking $EM_Booking
	 * @param string $name the GA4 event name
	 * @return string
	 */
	public static function get_event_id( $EM_Booking, $name ) {
		return 'em-' . static::get_transaction_id( $EM_Booking ) . '-' . $name;
	}

	/**
	 * A booking's tickets as GA4 items: the ticket ID, its event's name with the ticket's as its variant, the event's first category, the price of one place with tax, and the places booked. Each ticket names its own event, so a Multiple Bookings order lists every event in it.
	 * @param EM_Booking $EM_Booking
	 * @return array[]
	 */
	public static function get_booking_items( $EM_Booking ) {
		$items = array();
		foreach ( $EM_Booking->get_tickets_bookings() as $EM_Ticket_Bookings ) {
			$spaces    = (int) $EM_Ticket_Bookings->get_spaces();
			$EM_Ticket = $EM_Ticket_Bookings->get_ticket();
			if ( ! $spaces || ! $EM_Ticket ) {
				continue;
			}
			$items[] = static::get_item( $EM_Ticket->get_event(), $EM_Ticket, round( (float) $EM_Ticket_Bookings->get_price_with_taxes() / $spaces, 2 ), $spaces );
		}
		/**
		 * A booking's tickets as GA4 items.
		 * @param array[] $items
		 * @param EM_Booking $EM_Booking
		 */
		return apply_filters( 'em_conversion_tracking_get_booking_items', $items, $EM_Booking );
	}

	/**
	 * The tickets an event offers as GA4 items, for viewing it and starting to book it, with the event's lowest price as the value.
	 * @param EM_Event $EM_Event
	 * @return array 'event_id', 'currency', 'value' and 'items'
	 */
	public static function get_event_data( $EM_Event ) {
		$items = array();
		foreach ( $EM_Event->get_bookings()->get_available_tickets() as $EM_Ticket ) {
			$items[] = static::get_item( $EM_Event, $EM_Ticket, round( (float) $EM_Ticket->get_price_with_tax(), 2 ) );
		}
		$data = array(
			'event_id' => (int) $EM_Event->event_id,
			'currency' => em_get_option( 'dbem_bookings_currency', 'USD' ),
			'value'    => $items ? min( wp_list_pluck( $items, 'price' ) ) : 0,
			'items'    => $items,
		);
		/**
		 * What an event's booking form or card tells the tracking script about it for view_item, begin_checkout and add_payment_info.
		 * @param array $data 'event_id', 'currency', 'value' and 'items'
		 * @param EM_Event $EM_Event
		 */
		return apply_filters( 'em_conversion_tracking_get_event_data', $data, $EM_Event );
	}

	/**
	 * One ticket as a GA4 item.
	 * @param EM_Event $EM_Event
	 * @param \EM_Ticket $EM_Ticket
	 * @param float $price
	 * @param int $quantity
	 * @return array
	 */
	protected static function get_item( $EM_Event, $EM_Ticket, $price, $quantity = 1 ) {
		$item = array(
			'item_id'      => (string) $EM_Ticket->ticket_id,
			'item_name'    => $EM_Event ? $EM_Event->event_name : $EM_Ticket->ticket_name,
			'item_variant' => $EM_Ticket->ticket_name,
			'price'        => (float) $price,
			'quantity'     => (int) $quantity,
		);
		if ( $EM_Event ) {
			foreach ( $EM_Event->get_categories() as $EM_Category ) {
				$item['item_category'] = $EM_Category->name;
				break;
			}
		}
		return $item;
	}

	/* ------------------------------------------------------------------------------------------------------------------
	* Booking replies and claims
	* ------------------------------------------------------------------------------------------------------------------ */

	/**
	 * Adds what a booking reports to the booking_add reply as 'tracking': its event under 'events' once it has converted, or under 'pending' the booking and the token its browser claims it with once it is paid. Serves any reply that places a booking, such as Pro's Multiple Bookings checkout, whose replies say 'result' rather than 'success'.
	 * @param array $return
	 * @param EM_Booking $EM_Booking
	 * @return array
	 */
	public static function booking_add_reply( $return, $EM_Booking ) {
		if ( ( empty( $return['success'] ) && empty( $return['result'] ) ) || ! $EM_Booking instanceof EM_Booking || empty( $EM_Booking->booking_id ) ) {
			return $return;
		}
		$conversion = static::get_conversion( $EM_Booking );
		if ( $conversion === 'pending' ) {
			$return['tracking'] = array( 'pending' => array( static::get_claim( $EM_Booking ) ) );
		} elseif ( $conversion ) {
			$return['tracking'] = array( 'events' => array( static::get_browser_event( $EM_Booking, $conversion ) ) );
			static::mark_sent( $EM_Booking, 'browser' );
		}
		/**
		 * A booking made through the booking form, with what it reports. The Conversion Tracking add-on sends it from the server here, or once its payment is recorded when it is pending.
		 * @param EM_Booking $EM_Booking
		 * @param string $conversion purchase, lead, pending or an empty string
		 */
		do_action( 'em_conversion_tracking_booking', $EM_Booking, $conversion );
		return $return;
	}

	/**
	 * The event a converted booking sends to the browser that made it, with the claim that proves it did ('claim'), which the browser hands back with the event when it relays it to the site.
	 * @param EM_Booking $EM_Booking
	 * @param string $conversion purchase or lead
	 * @return array 'event', 'id', 'params' and 'claim'
	 */
	public static function get_browser_event( $EM_Booking, $conversion ) {
		$event          = static::get_event( $EM_Booking, $conversion );
		$event['claim'] = static::get_claim( $EM_Booking );
		return $event;
	}

	/**
	 * What a browser keeps to claim a booking's conversion once it is paid.
	 * @param EM_Booking $EM_Booking
	 * @return array 'booking_id' and 'token'
	 */
	public static function get_claim( $EM_Booking ) {
		return array(
			'booking_id' => (int) $EM_Booking->booking_id,
			'token'      => static::get_claim_token( $EM_Booking ),
		);
	}

	/**
	 * The token that proves a browser made a booking. It names the booking's UUID, which only the booking's own replies carry.
	 * @param EM_Booking $EM_Booking
	 * @return string
	 */
	public static function get_claim_token( $EM_Booking ) {
		return substr( hash_hmac( 'sha256', static::$claim_action . '|' . $EM_Booking->booking_id . '|' . $EM_Booking->booking_uuid, wp_salt( 'nonce' ) ), 0, 24 );
	}

	/**
	 * Answers the claim action with get_claim_reply() for the claims the browser posted as JSON in 'bookings'.
	 */
	public static function claim() {
		$claims = isset( $_POST['bookings'] ) && is_string( $_POST['bookings'] ) ? json_decode( wp_unslash( $_POST['bookings'] ), true ) : array();
		wp_send_json( static::get_claim_reply( is_array( $claims ) ? $claims : array() ) );
	}

	/**
	 * The conversions a browser may have for the bookings it claims: the event of each booking that has converted and was not yet sent to a browser, which is then marked sent, so a booking counts once however many pages ask. A claim whose token does not match, or whose booking has nothing to report any more, is answered as done the same way as one sent, so it tells nothing about a booking.
	 *
	 * @param array $claims each with 'booking_id' and 'token', see get_claim()
	 * @return array 'events' to send, 'pending' booking IDs to claim again later and 'done' booking IDs to forget
	 */
	public static function get_claim_reply( $claims ) {
		$reply = array( 'events' => array(), 'pending' => array(), 'done' => array() );
		foreach ( array_slice( $claims, 0, 10 ) as $claim ) {
			$booking_id = is_array( $claim ) && isset( $claim['booking_id'] ) ? absint( $claim['booking_id'] ) : 0;
			$token      = is_array( $claim ) && isset( $claim['token'] ) && is_string( $claim['token'] ) ? $claim['token'] : '';
			if ( ! $booking_id ) {
				continue;
			}
			$EM_Booking = em_get_booking( $booking_id );
			if ( empty( $EM_Booking->booking_id ) || $token === '' || ! hash_equals( static::get_claim_token( $EM_Booking ), $token ) ) {
				$reply['done'][] = $booking_id;
				continue;
			}
			$conversion = static::get_conversion( $EM_Booking );
			if ( $conversion === 'pending' ) {
				$reply['pending'][] = $booking_id;
				continue;
			}
			$reply['done'][] = $booking_id;
			if ( $conversion && ! static::was_sent( $EM_Booking, 'browser' ) ) {
				$reply['events'][] = static::get_browser_event( $EM_Booking, $conversion );
				static::mark_sent( $EM_Booking, 'browser' );
			}
		}
		return $reply;
	}

	/**
	 * Whether a booking's conversion was already sent somewhere: to a browser ('browser'), or from the server to a destination, by its id.
	 * @param EM_Booking $EM_Booking
	 * @param string $where
	 * @return bool
	 */
	public static function was_sent( $EM_Booking, $where ) {
		$sent = $EM_Booking->get_meta( 'tracking' );
		return is_array( $sent ) && ! empty( $sent[ $where ] );
	}

	/**
	 * Records when a booking's conversion was sent somewhere, in its own meta row so writers for other places do not overwrite it.
	 * @param EM_Booking $EM_Booking
	 * @param string $where
	 */
	public static function mark_sent( $EM_Booking, $where ) {
		$EM_Booking->update_meta( 'tracking', time(), $where );
	}

	/* ------------------------------------------------------------------------------------------------------------------
	* Event data in the page
	* ------------------------------------------------------------------------------------------------------------------ */

	/**
	 * Prints an event's data (get_event_data()) inside its booking form, including a form loaded by AJAX such as a recurring event's date.
	 * @param EM_Event $EM_Event
	 */
	public static function output_form_item( $EM_Event ) {
		if ( $EM_Event instanceof EM_Event ) {
			echo '<script type="application/json" class="em-conversion-tracking-item">' . wp_json_encode( static::get_event_data( $EM_Event ), JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>';
		}
	}

	/**
	 * Notes an event whose booking card the page prints, so its data is printed with the footer, see output_card_items().
	 * @param array $card_vars
	 * @param EM_Event $EM_Event
	 * @return array
	 */
	public static function add_card_item( $card_vars, $EM_Event ) {
		if ( $EM_Event instanceof EM_Event && ! empty( $EM_Event->event_id ) ) {
			static::$card_items[ $EM_Event->event_id ] = static::get_event_data( $EM_Event );
		}
		return $card_vars;
	}

	/**
	 * Prints the data of the events whose booking cards the page printed, by event ID.
	 */
	public static function output_card_items() {
		if ( static::$card_items ) {
			echo '<script type="application/json" id="em-conversion-tracking-cards">' . wp_json_encode( static::$card_items, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>';
		}
	}
}
Conversion_Tracking::init();
