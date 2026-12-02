<?php
namespace EM;

use EM_Booking, EM_Booking_Intents, EM_Bookings, EM_Event, EM_Notices;

/**
 * The booking checkout: an opt-in replacement for the inline booking form. The event page shows a booking card with one button, which opens the checkout shell (Checkout) holding the event's booking form, either as its own page or framed in an overlay over the event page.
 *
 * The form inside the checkout is the booking form itself (placeholders/bookingform.php through its checkout variant forms/bookingform/booking-checkout.php), so its actions, filters and theme overrides apply as on the event page, and payment gateways, custom forms, coupons and consent keep working. What the checkout adds attaches through the booking form's own actions, see add_form_hooks(). Events the checkout cannot serve yet keep the inline form, decided by is_eligible().
 *
 * Its hooks are attached on init only while the checkout is on (see hooks()), while the shell stays available to any flow.
 */
class Booking_Checkout {

	/**
	 * Query argument on an event's permalink that serves the checkout document, also posted by the checkout's form with its summary and booking requests.
	 * @var string
	 */
	public static $query_var = 'em_checkout';

	/**
	 * Booking action (em-actions.php) answering with a fresh booking card for an event, used by the event page after a booking made in the overlay.
	 * @var string
	 */
	public static $card_action = 'booking_checkout_card';

	/**
	 * Booking action (em-actions.php) answering with a placed booking's confirmation again, once a payment method has taken payment in the page after the booking was made, see get_confirmation_reply().
	 * @var string
	 */
	public static $confirmation_action = 'booking_checkout_confirmation';

	/**
	 * Query argument on the checkout address of a placed booking that proves the visitor is the one who made it, see placed_url().
	 * @var string
	 */
	public static $proof_var = '_wpnonce';

	public static function init() {
		add_action( 'init', array( static::class, 'hooks' ) );
		add_action( 'em_admin_notice_v-update', array( static::class, 'upgrade_notice' ) );
	}

	/**
	 * Takes down the 7.7 upgrade notice once the checkout is on, as it says the booking form stays as it is until the checkout is switched on. Every version's notice is named v-update, so that one is known by its post link.
	 * @param \EM_Admin_Notice $EM_Admin_Notice
	 */
	public static function upgrade_notice( $EM_Admin_Notice ) {
		if ( strpos( (string) $EM_Admin_Notice->message, 'pxlink.cc/em-7-7' ) !== false && static::is_enabled() ) {
			\EM_Admin_Notices::remove( $EM_Admin_Notice->name, $EM_Admin_Notice->network );
			$EM_Admin_Notice->name = '';
		}
	}

	/**
	 * Attaches the booking checkout to the site while it is on, and what it adds to the booking form when the request comes from the checkout, see add_form_hooks(). Runs on init, once the option and anything filtering it can be read.
	 */
	public static function hooks() {
		if ( ! static::is_enabled() ) {
			return;
		}
		add_action( 'wp', array( static::class, 'hide_admin_bar' ) );
		// ahead of canonical redirects and other plugins, which would otherwise send the visitor elsewhere
		add_action( 'template_redirect', array( static::class, 'template_redirect' ), 1 );
		add_filter( 'em_checkout_get_asset_selectors', array( static::class, 'get_asset_selectors' ) );
		add_filter( 'em_enqueue_assets', array( static::class, 'em_enqueue_assets' ) );
		add_filter( 'em_wp_localize_script', array( static::class, 'em_wp_localize_script' ) );
		add_filter( 'em_action_booking_add', array( static::class, 'booking_add_reply' ), 100, 2 );
		add_filter( 'em_booking_get_post', array( static::class, 'mark_checkout_booking' ), 10, 2 );
		if ( static::is_checkout_request() ) {
			static::add_form_hooks();
		}
	}

	/**
	 * Whether the site uses the checkout instead of the inline booking form (option dbem_bookings_checkout).
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) apply_filters( 'em_booking_checkout_is_enabled', (bool) em_get_option( 'dbem_bookings_checkout' ) );
	}

	/**
	 * Whether the current request is the checkout's: its document, or a summary refresh or booking its form posts.
	 * @return bool
	 */
	public static function is_checkout_request() {
		return ! empty( $_REQUEST[ static::$query_var ] ) && static::is_enabled();
	}

	/**
	 * Whether an event's booking form is replaced by the booking card and checkout. This is the one place that decides it: events the checkout cannot serve yet keep the inline form.
	 *
	 * @param EM_Event $EM_Event
	 * @return bool
	 */
	public static function is_eligible( $EM_Event ) {
		$eligible = static::is_enabled()
			&& $EM_Event instanceof EM_Event
			&& ! empty( $EM_Event->event_id )
			&& ! empty( $EM_Event->post_id )
			&& $EM_Event->event_rsvp
			&& ! ( is_admin() && ! wp_doing_ajax() )
			// repeating events, whose dates are events with pages of their own, keep the inline form for now
			&& ! $EM_Event->is_repeating()
			&& ! $EM_Event->is_repeated();
		// Multiple Bookings mode adds bookings to a cart rather than booking them, which only an add-on that says it serves the mode can offer, and the cart's checkout does not offer a date or time first
		if ( $eligible && get_option( 'dbem_multiple_bookings' ) ) {
			$eligible = static::supports_multiple_bookings() && static::get_picker( $EM_Event ) === '' && ! $EM_Event->is_recurrence() && ! $EM_Event->is_timeslot();
		}
		/**
		 * Whether an event gets the booking card and checkout rather than the inline booking form.
		 * @param bool $eligible
		 * @param EM_Event $EM_Event
		 */
		return (bool) apply_filters( 'em_booking_checkout_is_eligible', $eligible, $EM_Event );
	}

	/**
	 * What a visitor picks in an event's booking form before its tickets, as the inline form asks for it: a date (a recurring event), a date and then a time (a recurring event whose dates have timeslots), a time (an event with timeslots), or nothing. The checkout prints the same picker, see forms/bookingform/booking-checkout.php.
	 * @param EM_Event $EM_Event
	 * @return string date, date_time, time, or an empty string
	 */
	public static function get_picker( $EM_Event ) {
		$picker = '';
		if ( $EM_Event->is_recurring() ) {
			$picker = $EM_Event->has_timeslots() ? 'date_time' : 'date';
		} elseif ( $EM_Event->has_timeslots() ) {
			$picker = 'time';
		}
		return apply_filters( 'em_booking_checkout_get_picker', $picker, $EM_Event );
	}

	/**
	 * The fragment of a checkout address that has its picker choose an occurrence of the event, a date of a recurring event or a timeslot, in the form the inline form's picker reads (date@time, or a date whose times are still to be chosen). Empty for an event that is not an occurrence.
	 * @param EM_Event $EM_Event
	 * @return string
	 */
	public static function get_occurrence_hash( $EM_Event ) {
		$hash = '';
		if ( $EM_Event->is_timeslot() ) {
			$hash = '#' . $EM_Event->start()->getDate() . '@' . $EM_Event->start()->getTime();
		} elseif ( $EM_Event->is_recurrence() ) {
			// the timeslots of a recurring event's dates are its own, so a date of one still has a time to choose
			$parent = $EM_Event->get_parent();
			$hash   = '#' . $EM_Event->start()->getDate() . ( $parent && $parent->has_timeslots() ? '' : '@' . $EM_Event->start()->getTime() );
		}
		return $hash;
	}

	/**
	 * Whether a booking is for an event or one of its occurrences (a date of a recurring event, or a timeslot), which are booked in the event's checkout.
	 * @param EM_Booking $EM_Booking
	 * @param EM_Event $EM_Event
	 * @return bool
	 */
	public static function is_booking_for( $EM_Booking, $EM_Event ) {
		$booked = $EM_Booking->get_event();
		// a timeslot of a recurrence is two steps from its recurring event
		for ( $i = 0; $booked instanceof EM_Event && $i < 3; $i++ ) {
			if ( (int) $booked->event_id === (int) $EM_Event->event_id ) {
				return true;
			}
			$booked = $booked->get_parent();
		}
		return false;
	}

	/**
	 * Whether an event's booking card lists its tickets, so they are chosen on the event page and the checkout opens with them chosen (option dbem_bookings_checkout_card_tickets). Only for an event that picks nothing first (see get_picker()), and not in Multiple Bookings mode, whose card adds the event to a cart.
	 * @param EM_Event $EM_Event
	 * @return bool
	 */
	public static function has_card_tickets( $EM_Event ) {
		$has = (bool) em_get_option( 'dbem_bookings_checkout_card_tickets' ) && static::get_picker( $EM_Event ) === '' && ! $EM_Event->is_recurrence() && ! $EM_Event->is_timeslot() && ! get_option( 'dbem_multiple_bookings' );
		/**
		 * Whether an event's booking card lists its tickets for choosing on the event page.
		 * @param bool $has
		 * @param EM_Event $EM_Event
		 */
		return (bool) apply_filters( 'em_booking_checkout_has_card_tickets', $has, $EM_Event );
	}

	/**
	 * Whether something serves the checkout in Pro's Multiple Bookings mode, where the booking form adds a booking to a cart and the cart is checked out on its own. Nothing does unless it says so on the filter, so a site whose Pro cannot serve the mode keeps the inline form.
	 * @return bool
	 */
	public static function supports_multiple_bookings() {
		return (bool) apply_filters( 'em_booking_checkout_supports_multiple_bookings', false );
	}

	/**
	 * The checkout address for an event.
	 * @param EM_Event $EM_Event
	 * @param array $args extra query arguments, such as em_tickets to preselect quantities
	 * @return string
	 */
	public static function url( $EM_Event, $args = array() ) {
		return add_query_arg( array_merge( array( static::$query_var => 1 ), $args ), $EM_Event->get_permalink() );
	}

	/**
	 * The booking form variables for an event, as EM_Event::output_booking_form() prepares them for the inline form.
	 * @param EM_Event $EM_Event
	 * @return array
	 */
	public static function get_booking_vars( $EM_Event ) {
		$vars = $EM_Event->get_bookings()->get_booking_vars();
		// a guest may still be offered member tickets, so they are asked to log in rather than told bookings are closed
		if ( ! $vars['is_open'] && ! is_user_logged_in() && $EM_Event->get_bookings()->is_open( true ) ) {
			$vars['is_open']      = true;
			$vars['can_book']     = false;
			$vars['show_tickets'] = $EM_Event->get_option( 'dbem_bookings_tickets_show_unavailable' ) && $EM_Event->get_option( 'dbem_bookings_tickets_show_member_tickets' );
		}
		return $vars;
	}

	/**
	 * What the booking card and checkout offer for an event, in the order placeholders/bookingform.php decides it: booked, disabled, cancelled, full, closed, login or open.
	 * @param EM_Event $EM_Event
	 * @param array $vars see get_booking_vars()
	 * @return string
	 */
	public static function get_state( $EM_Event, $vars ) {
		if ( $vars['already_booked'] && ! em_get_option( 'dbem_bookings_double' ) ) {
			$state = 'booked';
		} elseif ( ! $EM_Event->event_rsvp ) {
			$state = 'disabled';
		} elseif ( $EM_Event->event_active_status === 0 ) {
			$state = 'cancelled';
		} elseif ( $EM_Event->get_bookings()->get_available_spaces() <= 0 && ! EM_Bookings::$disable_restrictions ) {
			$state = 'full';
		} elseif ( ! $vars['is_open'] || $vars['tickets_count'] < 1 ) {
			$state = 'closed';
		} elseif ( ! $vars['can_book'] ) {
			$state = 'login';
		} else {
			$state = 'open';
		}
		return apply_filters( 'em_booking_checkout_get_state', $state, $EM_Event, $vars );
	}

	/**
	 * The status message the inline form shows for a state, from the same em_booking_form_status_* actions so anything hooked there (such as a waiting list) still shows.
	 * @param EM_Event $EM_Event
	 * @param string $state
	 * @return string
	 */
	public static function get_status_message( $EM_Event, $state ) {
		$actions = array(
			'booked'    => 'em_booking_form_status_already_booked',
			'disabled'  => 'em_booking_form_status_disabled',
			'cancelled' => 'em_booking_form_status_cancelled',
			'full'      => 'em_booking_form_status_full',
			'closed'    => 'em_booking_form_status_closed',
		);
		if ( $state === 'login' ) {
			return '<p>' . $EM_Event->get_option( 'dbem_booking_feedback_log_in' ) . '</p>';
		}
		if ( empty( $actions[ $state ] ) ) {
			return '';
		}
		ob_start();
		do_action( $actions[ $state ], $EM_Event );
		return ob_get_clean();
	}

	/**
	 * The price line of the booking card: Free, the one price of the available tickets, the lowest with From, or Free to the highest when the cheapest are free.
	 * @param EM_Event $EM_Event
	 * @return string
	 */
	public static function get_price_label( $EM_Event ) {
		$prices = array();
		foreach ( $EM_Event->get_bookings()->get_available_tickets() as $EM_Ticket ) {
			$prices[] = (float) $EM_Ticket->get_price();
		}
		if ( ! $prices ) {
			foreach ( $EM_Event->get_bookings()->get_tickets() as $EM_Ticket ) {
				$prices[] = (float) $EM_Ticket->get_price();
			}
		}
		if ( ! $prices || max( $prices ) <= 0 ) {
			$label = __( 'Free', 'events-manager' );
		} elseif ( min( $prices ) === max( $prices ) ) {
			$label = $EM_Event->format_price( min( $prices ) );
		} elseif ( min( $prices ) <= 0 ) {
			/* translators: %s is the highest ticket price, when some tickets are free */
			$label = sprintf( __( 'Free to %s', 'events-manager' ), $EM_Event->format_price( max( $prices ) ) );
		} else {
			/* translators: %s is the lowest ticket price */
			$label = sprintf( __( 'From %s', 'events-manager' ), $EM_Event->format_price( min( $prices ) ) );
		}
		return apply_filters( 'em_booking_checkout_get_price_label', $label, $EM_Event );
	}

	/**
	 * How many spaces are left, for the card and the checkout's ticket list.
	 * @param EM_Event $EM_Event
	 * @return string
	 */
	public static function get_spaces_label( $EM_Event ) {
		$spaces = (int) $EM_Event->get_bookings()->get_available_spaces();
		/* translators: %d is a number of places */
		$label = $spaces > 0 ? sprintf( _n( '%d place left', '%d places left', $spaces, 'events-manager' ), $spaces ) : '';
		return apply_filters( 'em_booking_checkout_get_spaces_label', $label, $EM_Event, $spaces );
	}

	/* ------------------------------------------------------------------------------------------------------------------
	* The booking card on the event page
	* ------------------------------------------------------------------------------------------------------------------ */

	/**
	 * The booking card printed in place of #_BOOKINGFORM for an eligible event, see placeholders/bookingcard.php.
	 * @param EM_Event $EM_Event
	 * @return string
	 */
	public static function output_card( $EM_Event ) {
		// a gateway confirms the payment a visitor came back from on this action, so it runs before anything counts places
		ob_start();
		do_action( 'em_booking_form_top', $EM_Event );
		$top = ob_get_clean();
		if ( trim( $top ) !== '' ) {
			$EM_Event->get_bookings( true )->get_available_spaces( true );
		}
		ob_start();
		em_locate_template( 'placeholders/bookingcard.php', true, static::get_card_vars( $EM_Event, $top ) );
		return ob_get_clean();
	}

	/**
	 * The variables the booking card (placeholders/bookingcard.php) receives for an event: its state, price line, note, status message, notice, and its button, which opens the checkout while the event can be booked and asks a guest to log in when only members can.
	 * @param EM_Event $EM_Event
	 * @param string|null $top what em_booking_form_top already printed, see get_card_notice()
	 * @return array
	 */
	public static function get_card_vars( $EM_Event, $top = null ) {
		$vars   = static::get_booking_vars( $EM_Event );
		$state  = static::get_state( $EM_Event, $vars );
		$notice = static::get_card_notice( $EM_Event, $state, $top );
		$url    = static::url( $EM_Event );
		$login  = wp_login_url( $EM_Event->get_permalink() );
		$picker  = static::get_picker( $EM_Event );
		$tickets = $state === 'open' && static::has_card_tickets( $EM_Event );
		$button  = array();
		if ( $tickets ) {
			$button = array(
				'label' => __( 'Checkout', 'events-manager' ),
				'url'   => $url,
				'rel'   => 'nofollow',
			);
		} elseif ( $state === 'open' ) {
			$labels = array(
				'date'      => __( 'Choose a date', 'events-manager' ),
				'date_time' => __( 'Choose a date', 'events-manager' ),
				'time'      => __( 'Choose a time', 'events-manager' ),
			);
			$button = array(
				'label' => $picker ? $labels[ $picker ] : __( 'Book now', 'events-manager' ),
				'url'   => $url . static::get_occurrence_hash( $EM_Event ),
				'rel'   => 'nofollow',
			);
		} elseif ( $state === 'login' ) {
			$button = array(
				'label' => __( 'Log in to book', 'events-manager' ),
				'url'   => $login,
			);
		}
		$card_vars = array(
			'EM_Event'    => $EM_Event,
			'state'       => $state,
			'url'         => $url,
			'price'       => static::get_price_label( $EM_Event ),
			'note'        => $state === 'open' ? static::get_card_note( $EM_Event, $picker ) : '',
			'message'     => $state === 'open' ? '' : static::get_status_message( $EM_Event, $state ),
			'login_url'   => $login,
			'button'      => $button,
			'notice'      => isset( $notice['html'] ) ? $notice['html'] : '',
			'notice_type' => isset( $notice['type'] ) ? $notice['type'] : '',
			'tickets'     => $tickets,
		);
		/**
		 * What the booking card shows for an event, such as a state of an add-on's own with its note and button (Pro's Multiple Bookings mode says an event already in the cart is there, with a button to check out).
		 * @param array $card_vars the variables placeholders/bookingcard.php receives
		 * @param EM_Event $EM_Event
		 */
		return apply_filters( 'em_booking_checkout_get_card_vars', $card_vars, $EM_Event );
	}

	/**
	 * The note under the booking card's price while the event can be booked: how many places are left, or for an event booked by date and time (where places are counted for each date and time) when it runs, its recurrence pattern or its date.
	 * @param EM_Event $EM_Event
	 * @param string $picker see get_picker()
	 * @return string
	 */
	public static function get_card_note( $EM_Event, $picker ) {
		if ( $picker === 'date' || $picker === 'date_time' ) {
			$note = $EM_Event->output( '#_RECURRINGPATTERN' );
		} elseif ( $picker === 'time' ) {
			$note = $EM_Event->output( '#_EVENTDATES' );
		} else {
			$note = static::get_spaces_label( $EM_Event );
		}
		return $note;
	}

	/**
	 * What the inline booking form would have printed above itself, such as a payment gateway's thank you when the visitor comes back from paying offsite, or why a payment was cancelled: the em_booking_form_top action, and the site's notices while the event can be booked.
	 *
	 * The type is taken from where the notice comes from: a payment gateway's return (payment_complete) is a success and anything else printed on em_booking_form_top is information, while the site's notices go by their own kind (errors, alerts, confirmations and information), the strongest kind winning.
	 *
	 * @param EM_Event $EM_Event
	 * @param string $state see get_state()
	 * @param string|null $top what em_booking_form_top already printed, or null to fire it here
	 * @return array 'html' and 'type' (success, error, warning or info), or an empty array when nothing printed
	 */
	public static function get_card_notice( $EM_Event, $state, $top = null ) {
		global $EM_Notices;
		if ( $top === null ) {
			ob_start();
			do_action( 'em_booking_form_top', $EM_Event );
			$top = ob_get_clean();
		}
		$html  = trim( $top );
		$types = array();
		if ( $html !== '' ) {
			$types[] = ! empty( $_GET['payment_complete'] ) ? 'success' : 'info';
		}
		if ( $state === 'open' && $EM_Notices instanceof EM_Notices && ! did_action( 'admin_notices' ) ) {
			$kinds = array(
				'error'   => $EM_Notices->count_errors(),
				'warning' => $EM_Notices->count_alerts(),
				'success' => $EM_Notices->count_confirms(),
				'info'    => $EM_Notices->count_infos(),
			);
			foreach ( $kinds as $type => $count ) {
				if ( $count > 0 ) {
					$types[] = $type;
				}
			}
			$html = trim( $html . $EM_Notices );
		}
		$notice = array();
		if ( $html !== '' ) {
			foreach ( array( 'error', 'warning', 'success', 'info' ) as $type ) {
				if ( in_array( $type, $types, true ) ) {
					break;
				}
			}
			$notice = array(
				'html' => $html,
				'type' => $type,
			);
		}
		return apply_filters( 'em_booking_checkout_get_card_notice', $notice, $EM_Event, $state );
	}

	/* ------------------------------------------------------------------------------------------------------------------
	* The checkout document
	* ------------------------------------------------------------------------------------------------------------------ */

	/**
	 * The event a request for the checkout document is for, or null when it is not such a request.
	 * @return EM_Event|null
	 */
	protected static function requested_event() {
		if ( empty( $_GET[ static::$query_var ] ) || ! is_singular( EM_POST_TYPE_EVENT ) || ! static::is_enabled() ) {
			return null;
		}
		$EM_Event = em_get_event( get_queried_object_id(), 'post_id' );
		return $EM_Event && $EM_Event->event_id ? $EM_Event : null;
	}

	/**
	 * Keeps the admin bar off the checkout document, see Checkout::hide_admin_bar().
	 */
	public static function hide_admin_bar() {
		if ( ! empty( $_GET[ static::$query_var ] ) && is_singular( EM_POST_TYPE_EVENT ) && static::is_enabled() ) {
			Checkout::hide_admin_bar();
		}
	}

	public static function template_redirect() {
		$EM_Event = static::requested_event();
		if ( ! $EM_Event ) {
			return;
		}
		$returned = isset( $_GET['booking_id'] );
		$headers  = array();
		if ( $returned ) {
			// the address carries the proof, which the next page the visitor opens must not be told
			$headers[] = 'Referrer-Policy: no-referrer';
		}
		Checkout::send_headers( static::get_document_headers( $headers ) );
		// a return the checkout cannot show still lands where the inline form or the card prints the gateway's thank you
		$fallback = $EM_Event->get_permalink();
		if ( $returned ) {
			$fallback = add_query_arg( array_map( 'rawurlencode', static::return_args() ), $fallback );
		}
		if ( ! $EM_Event->is_viewable() || ( ! $returned && ! static::is_eligible( $EM_Event ) ) ) {
			wp_safe_redirect( $fallback );
			exit;
		}
		$overlay = Checkout::is_overlay();
		// a booking already made is shown whether or not the event can still be booked, such as once its last places went to this booking
		if ( $returned ) {
			$placed = static::returned_booking( $EM_Event );
			if ( ! $placed ) {
				wp_safe_redirect( $fallback );
				exit;
			}
			$template_args = static::get_placed_vars( $placed['booking'], $placed['message'], $overlay );
		} else {
			$template_args = static::get_template_vars( $EM_Event, $overlay );
		}
		static::output_document( $EM_Event, $template_args );
		exit;
	}

	/**
	 * The variables the booking form's checkout variant (forms/bookingform/booking-checkout.php) receives for an event: the booking form's own, see get_booking_vars(), and what the checkout can offer.
	 * @param EM_Event $EM_Event
	 * @param bool $overlay whether the checkout is framed over the event page
	 * @return array
	 */
	public static function get_template_vars( $EM_Event, $overlay = false ) {
		$vars = static::get_booking_vars( $EM_Event );
		return array_merge(
			$vars,
			array(
				'state'   => static::get_state( $EM_Event, $vars ),
				'overlay' => (bool) $overlay,
				'placed'  => false,
				'picker'  => static::get_picker( $EM_Event ),
			)
		);
	}

	/**
	 * The variables the booking form's checkout variant receives for a booking already made, as the checkout shows it once the visitor is back from paying.
	 * @param EM_Booking $EM_Booking
	 * @param string $message what the gateway paid with says
	 * @param bool $overlay
	 * @return array
	 */
	public static function get_placed_vars( $EM_Booking, $message, $overlay ) {
		$placed = static::get_placed_view( $EM_Booking, $message, array( 'returned' => true, 'overlay' => (bool) $overlay ) );
		return array(
			'EM_Event'     => $EM_Booking->get_event(),
			'EM_Booking'   => $EM_Booking,
			'id'           => (int) $EM_Booking->booking_id,
			'state'        => 'placed',
			'overlay'      => $overlay,
			'placed'       => true,
			'picker'       => '',
			'confirmation' => $placed['confirmation'],
			'summary'      => $placed['summary'],
			'reference'    => $placed['reference'],
			'status'       => $placed['status'],
			'script'       => array(
				'booking_id' => $placed['booking_id'],
				'awaiting'   => $placed['awaiting'],
				'refresh'    => isset( $placed['refresh'] ) ? $placed['refresh'] : null,
				// the address the page keeps once it has loaded: the gateway's own additions dropped, the proof kept so a reload shows it again
				'url'        => static::placed_url( $EM_Booking, array_diff_key( static::return_args(), array( 'booking_id' => 0 ) ) + ( $overlay ? array( Checkout::$overlay_var => 1 ) : array() ) ),
			),
		);
	}

	/**
	 * Prints the checkout document for an event with the booking form's checkout variant in it, see Checkout::output_document().
	 * @param EM_Event $EM_Event
	 * @param array $template_args the variables forms/bookingform/booking-checkout.php receives
	 */
	public static function output_document( $EM_Event, $template_args ) {
		static::prepare_document( $EM_Event, $template_args );
		Checkout::output_document(
			array(
				/* translators: %s is the event name */
				'title'         => sprintf( __( 'Book %s', 'events-manager' ), $EM_Event->event_name ),
				'overlay'       => ! empty( $template_args['overlay'] ),
				'template'      => 'forms/bookingform/booking-checkout.php',
				'template_args' => $template_args,
			)
		);
	}

	/**
	 * Sets the checkout document up for an event, before the shell prints it: the booking form's scripts unless the booking is already placed, the booking checkout's own assets, and the XSS filter EM_Event::output_booking_form() adds for old overridden booking forms.
	 * @param EM_Event $EM_Event
	 * @param array $template_args the variables forms/bookingform/booking-checkout.php receives
	 */
	public static function prepare_document( $EM_Event, $template_args ) {
		$GLOBALS['EM_Event'] = $EM_Event;
		if ( ! defined( 'EM_XSS_BOOKINGFORM_FILTER' ) && locate_template( 'plugins/events-manager/placeholders/bookingform.php' ) ) {
			add_filter( 'em_booking_form_action_url', 'esc_url' );
			define( 'EM_XSS_BOOKINGFORM_FILTER', true );
		}
		add_action( 'wp_enqueue_scripts', array( static::class, 'enqueue_document_assets' ), 101 );
		if ( empty( $template_args['placed'] ) ) {
			add_action( 'wp_enqueue_scripts', array( 'EM_Bookings', 'enqueue_js' ), 101 );
		}
		do_action( 'em_booking_checkout_prepare_document', $EM_Event, $template_args['EM_Booking'] );
	}

	/**
	 * The booking checkout's own assets in its document, and anything an add-on adds there (gateways print their booking form scripts in the footer through the em_booking_js action).
	 */
	public static function enqueue_document_assets() {
		static::enqueue_assets();
		do_action( 'em_booking_checkout_enqueue_document_assets' );
	}

	/**
	 * The arguments a payment gateway's return address adds that the checkout keeps: payment_complete (the gateway paid with) and booking_id.
	 * @return array
	 */
	protected static function return_args() {
		$args = array();
		if ( ! empty( $_GET['payment_complete'] ) && is_string( $_GET['payment_complete'] ) ) {
			$args['payment_complete'] = sanitize_key( wp_unslash( $_GET['payment_complete'] ) );
		}
		if ( ! empty( $_GET['booking_id'] ) && is_scalar( $_GET['booking_id'] ) ) {
			$args['booking_id'] = absint( $_GET['booking_id'] );
		}
		return $args;
	}

	/**
	 * The placed booking a checkout address asks for (booking_id), when it was made in the checkout, belongs to the event and the visitor may see it, see can_see_placed(). The payment the visitor comes back from is checked first, see get_return_message(), and the booking read again from the database after that check, see em_get_booking().
	 *
	 * @param EM_Event $EM_Event
	 * @return array|null 'booking' and 'message' (what the gateway paid with says), or null when there is nothing the visitor may see
	 */
	public static function returned_booking( $EM_Event ) {
		$booking_id = ! empty( $_GET['booking_id'] ) && is_scalar( $_GET['booking_id'] ) ? absint( $_GET['booking_id'] ) : 0;
		$EM_Booking = $booking_id ? em_get_booking( $booking_id ) : null;
		if ( ! $EM_Booking || empty( $EM_Booking->booking_id ) || ! static::is_booking_for( $EM_Booking, $EM_Event ) || (int) $EM_Booking->booking_status === EM_Booking_Intents::STATUS || ! static::is_checkout_booking( $EM_Booking ) ) {
			return null;
		}
		$proof = isset( $_GET[ static::$proof_var ] ) && is_string( $_GET[ static::$proof_var ] ) ? wp_unslash( $_GET[ static::$proof_var ] ) : '';
		if ( ! static::can_see_placed( $EM_Booking, $proof ) ) {
			return null;
		}
		$message = static::get_return_message( $EM_Booking, static::return_args() );
		// the gateway's check may have changed the booking through another object, so it is read again rather than taken from the request's
		$fresh = em_get_booking( (int) $EM_Booking->booking_id, true );
		if ( ! empty( $fresh->booking_id ) ) {
			$EM_Booking = $fresh;
		}
		return array(
			'booking' => $EM_Booking,
			'message' => $message,
		);
	}

	/**
	 * What the payment a visitor comes back from says, once whatever they paid with has checked it, shown with the placed booking. Core has nothing to check, so this is empty unless a payment gateway answers on the filter.
	 * @param EM_Booking $EM_Booking
	 * @param array $args the return arguments, see return_args()
	 * @return string
	 */
	public static function get_return_message( $EM_Booking, $args = array() ) {
		/**
		 * Lets whatever the visitor paid with check the payment they come back from, before the booking is shown, and give the message to show with it.
		 * @param string $message
		 * @param EM_Booking $EM_Booking
		 * @param array $args the return arguments, see return_args()
		 */
		return (string) apply_filters( 'em_booking_checkout_get_return_message', '', $EM_Booking, $args );
	}

	/**
	 * Whether the visitor may see a placed booking in the checkout: the logged-in person who made it, or whoever holds the proof its checkout address carries, see placed_url(). Booking ids are sequential, so an id alone shows nothing.
	 *
	 * @param EM_Booking $EM_Booking
	 * @param string $proof
	 * @return bool
	 */
	public static function can_see_placed( $EM_Booking, $proof = '' ) {
		$allowed = false;
		if ( $EM_Booking instanceof EM_Booking && ! empty( $EM_Booking->booking_id ) ) {
			$user_id = get_current_user_id();
			if ( $user_id && (int) $EM_Booking->person_id === $user_id ) {
				$allowed = true;
			} elseif ( is_string( $proof ) && $proof !== '' && ! empty( $EM_Booking->booking_uuid ) ) {
				$allowed = (bool) wp_verify_nonce( $proof, static::confirmation_nonce_action( $EM_Booking ) );
			}
		}
		/**
		 * Whether the visitor may see a placed booking in the checkout.
		 * @param bool $allowed
		 * @param EM_Booking $EM_Booking
		 * @param string $proof
		 */
		return (bool) apply_filters( 'em_booking_checkout_can_see_placed', $allowed, $EM_Booking, $proof );
	}

	/**
	 * The checkout address that shows a placed booking to the visitor who made it, with the proof can_see_placed() accepts, for a payment gateway to send them back to.
	 *
	 * @param EM_Booking $EM_Booking
	 * @param array $args extra query arguments, such as payment_complete
	 * @return string
	 */
	public static function placed_url( $EM_Booking, $args = array() ) {
		$args = array_merge(
			array(
				'booking_id'       => (int) $EM_Booking->booking_id,
				static::$proof_var => wp_create_nonce( static::confirmation_nonce_action( $EM_Booking ) ),
			),
			$args
		);
		return apply_filters( 'em_booking_checkout_placed_url', static::url( $EM_Booking->get_event(), $args ), $EM_Booking, $args );
	}

	/**
	 * Whether a booking was made in the checkout, which mark_checkout_booking() records on it, so that a payment gateway asking for its return address in a later request can still tell.
	 * @param EM_Booking $EM_Booking
	 * @return bool
	 */
	public static function is_checkout_booking( $EM_Booking ) {
		return $EM_Booking instanceof EM_Booking && ! empty( $EM_Booking->booking_meta['booking_checkout'] );
	}

	/**
	 * Marks a booking submitted from the checkout as it reads the request, on em_booking_get_post, so it is saved with the mark.
	 * @param bool $result
	 * @param EM_Booking $EM_Booking
	 * @return bool
	 */
	public static function mark_checkout_booking( $result, $EM_Booking ) {
		if ( ! empty( $_REQUEST[ static::$query_var ] ) && $EM_Booking instanceof EM_Booking ) {
			$EM_Booking->booking_meta['booking_checkout'] = 1;
		}
		return $result;
	}

	/**
	 * The headers the checkout document is sent with, see Checkout::get_document_headers().
	 * @param string[] $headers headers to add, such as a referrer policy
	 * @return string[]
	 */
	public static function get_document_headers( $headers = array() ) {
		return apply_filters( 'em_booking_checkout_get_document_headers', Checkout::get_document_headers( $headers ) );
	}

	/* ------------------------------------------------------------------------------------------------------------------
	* What the checkout adds to the booking form
	* ------------------------------------------------------------------------------------------------------------------ */

	/**
	 * Attaches what the checkout adds to the booking form through the form's own actions and filters, for the checkout's requests only (see is_checkout_request()): the field telling its requests apart, the steppers, the places left under the tickets, the event and hold line at the top of the summary, what was paid and what is due under a placed booking's total, the amount due above the button, the summary shown whatever the summary settings, and the checkout's button wording.
	 */
	public static function add_form_hooks() {
		add_action( 'em_booking_form_header', array( static::class, 'form_header' ), 10, 2 );
		add_filter( 'em_event_get_tickets_style', array( static::class, 'get_tickets_style' ), 10, 2 );
		add_action( 'em_booking_form_after_tickets', array( static::class, 'places_left' ), 10, 2 );
		add_action( 'em_booking_form_summary_header', array( static::class, 'summary_header' ), 10, 2 );
		add_action( 'em_booking_form_summary_after_total', array( Checkout::class, 'summary_balance' ), 10, 1 );
		add_action( 'em_booking_form_before_buttons', array( static::class, 'amount_due' ), 10, 1 );
		foreach ( array( 'dbem_bookings_summary', 'dbem_bookings_summary_free' ) as $option ) {
			add_filter( 'option_' . $option, array( static::class, 'shows_summary' ) );
		}
		foreach ( array( 'dbem_bookings_submit_button', 'dbem_bookings_submit_button_paid', 'dbem_bookings_submit_button_processing' ) as $option ) {
			add_filter( 'option_' . $option, array( static::class, 'get_button_text' ), 10, 2 );
		}
	}

	/**
	 * Detaches what add_form_hooks() attached, such as once a checkout is printed somewhere the inline form is printed too.
	 */
	public static function remove_form_hooks() {
		remove_action( 'em_booking_form_header', array( static::class, 'form_header' ), 10 );
		remove_filter( 'em_event_get_tickets_style', array( static::class, 'get_tickets_style' ), 10 );
		remove_action( 'em_booking_form_after_tickets', array( static::class, 'places_left' ), 10 );
		remove_action( 'em_booking_form_summary_header', array( static::class, 'summary_header' ), 10 );
		remove_action( 'em_booking_form_summary_after_total', array( Checkout::class, 'summary_balance' ), 10 );
		remove_action( 'em_booking_form_before_buttons', array( static::class, 'amount_due' ), 10 );
		foreach ( array( 'dbem_bookings_summary', 'dbem_bookings_summary_free' ) as $option ) {
			remove_filter( 'option_' . $option, array( static::class, 'shows_summary' ) );
		}
		foreach ( array( 'dbem_bookings_submit_button', 'dbem_bookings_submit_button_paid', 'dbem_bookings_submit_button_processing' ) as $option ) {
			remove_filter( 'option_' . $option, array( static::class, 'get_button_text' ), 10 );
		}
	}

	/**
	 * Tells the checkout's summary and booking requests apart from the inline form's, inside the form on em_booking_form_header, and in the overlay says so too, for the confirmation's links, see get_confirmation_actions(). A form the date and time picker loads into the overlay is asked for with the overlay's flag in the request rather than in the document's address.
	 * @param EM_Event $EM_Event
	 * @param EM_Booking $EM_Booking
	 */
	public static function form_header( $EM_Event, $EM_Booking = null ) {
		echo '<input type="hidden" name="' . esc_attr( static::$query_var ) . '" value="1">';
		if ( Checkout::is_overlay() || ! empty( $_REQUEST[ Checkout::$overlay_var ] ) ) {
			echo '<input type="hidden" name="' . esc_attr( Checkout::$overlay_var ) . '" value="1">';
		}
	}

	/**
	 * Lists tickets with steppers whatever the site's ticket selection style, on em_event_get_tickets_style in the checkout.
	 * @param string $style
	 * @param EM_Event $EM_Event
	 * @return string
	 */
	public static function get_tickets_style( $style, $EM_Event = null ) {
		return 'stepper';
	}

	/**
	 * How many places are left once those chosen are taken, under the tickets on em_booking_form_after_tickets, see forms/bookingform/checkout/places-left.php.
	 * @param EM_Event $EM_Event
	 * @param EM_Booking $EM_Booking
	 */
	public static function places_left( $EM_Event, $EM_Booking = null ) {
		em_locate_template( 'forms/bookingform/checkout/places-left.php', true, array( 'EM_Event' => $EM_Event ) );
	}

	/**
	 * The event and the hold line at the top of the summary rail, on em_booking_form_summary_header, see forms/bookingform/checkout/summary-header.php.
	 * @param EM_Event $EM_Event
	 * @param EM_Booking $EM_Booking
	 */
	public static function summary_header( $EM_Event, $EM_Booking ) {
		em_locate_template( 'forms/bookingform/checkout/summary-header.php', true, array( 'EM_Event' => $EM_Event, 'EM_Booking' => $EM_Booking ) );
	}

	/**
	 * The amount taken when the booking is made, above the button on em_booking_form_before_buttons, while a payment method can take it, see forms/bookingform/checkout/amount-due.php.
	 * @param EM_Event $EM_Event
	 */
	public static function amount_due( $EM_Event ) {
		if ( static::takes_payment( $EM_Event ) ) {
			$EM_Booking = $EM_Event->get_bookings()->get_intent_default();
			em_locate_template(
				'forms/bookingform/checkout/amount-due.php',
				true,
				array(
					'EM_Event'   => $EM_Event,
					'EM_Booking' => $EM_Booking,
					'amount'     => static::get_amount_due_now( $EM_Booking ),
				)
			);
		}
	}

	/**
	 * Whether anything can take a payment in an event's booking form, which is what prints in its confirm section (Pro's payment methods, for one).
	 * @param EM_Event $EM_Event
	 * @return bool
	 */
	public static function takes_payment( $EM_Event = null ) {
		$takes = has_action( 'em_booking_form_confirm_footer' ) || has_action( 'em_booking_form_confirm' );
		return (bool) apply_filters( 'em_booking_checkout_takes_payment', $takes, $EM_Event );
	}

	/**
	 * What a booking is charged when it is made, which is less than its price when it pays part now, such as a deposit.
	 * @param EM_Booking $EM_Booking
	 * @return float
	 */
	public static function get_amount_due_now( $EM_Booking ) {
		$amount = $EM_Booking->get_spaces() > 0 ? (float) $EM_Booking->get_price() : 0;
		return (float) apply_filters( 'em_booking_checkout_get_amount_due_now', $amount, $EM_Booking );
	}

	/**
	 * Shows the booking form's summary in the checkout, where it is the summary rail, whatever the summary settings say for the inline form.
	 * @param mixed $value
	 * @return int
	 */
	public static function shows_summary( $value ) {
		return 1;
	}

	/**
	 * The checkout's wording for the booking form's button in place of the site's button text options: Complete booking, Pay with the amount (the booking form script puts in the amount the booking intent takes now) while a payment method takes it, and Processing.
	 * @param string $text the option's value
	 * @param string $option dbem_bookings_submit_button, dbem_bookings_submit_button_paid or dbem_bookings_submit_button_processing
	 * @return string
	 */
	public static function get_button_text( $text, $option = 'dbem_bookings_submit_button' ) {
		if ( $option === 'dbem_bookings_submit_button_processing' ) {
			$checkout_text = __( 'Processing', 'events-manager' );
		} elseif ( $option === 'dbem_bookings_submit_button_paid' && static::takes_payment() ) {
			/* translators: %s is an amount, such as $10.00 */
			$checkout_text = __( 'Pay %s', 'events-manager' );
		} else {
			$checkout_text = __( 'Complete booking', 'events-manager' );
		}
		/**
		 * The checkout's wording for its button.
		 * @param string $checkout_text
		 * @param string $option the button text option it replaces
		 * @param string $text the option's value
		 */
		return apply_filters( 'em_booking_checkout_get_button_text', $checkout_text, $option, $text );
	}

	/* ------------------------------------------------------------------------------------------------------------------
	* Placed bookings and the confirmation
	* ------------------------------------------------------------------------------------------------------------------ */

	/**
	 * Adds what the checkout shows once a booking is made to the booking_add reply: the confirmation, the summary with what is due, and the booking's reference and status.
	 * @param array $return
	 * @param EM_Booking $EM_Booking
	 * @return array
	 */
	public static function booking_add_reply( $return, $EM_Booking ) {
		if ( empty( $_REQUEST[ static::$query_var ] ) || empty( $return['success'] ) || ! $EM_Booking instanceof EM_Booking || empty( $EM_Booking->booking_id ) ) {
			return $return;
		}
		// a payment method that takes payment in the page after the booking is made (card fields confirmed by script) changes the booking after this reply, so the checkout asks for the confirmation again
		$refresh            = (int) $EM_Booking->booking_status !== 1 && $EM_Booking->get_price() > 0;
		$return['checkout'] = static::get_placed_view( $EM_Booking, isset( $return['message'] ) ? $return['message'] : '', array( 'refresh' => $refresh ) );
		return $return;
	}

	/**
	 * What the checkout shows for a placed booking: its confirmation, the summary with what is due, and its reference and status.
	 *
	 * Once the visitor is back from paying ($args 'returned'), a booking still waiting for that payment, such as one whose gateway has not yet notified the site, says so instead of thanking them for it, and carries what the checkout asks for its confirmation again with ('refresh') until it changes. A booking just made whose payment is taken in the page afterwards ($args 'refresh') carries it too. The message travels with that request signed, see get_message_signature(), so the confirmation it comes back to keeps its links and formatting.
	 *
	 * @param EM_Booking $EM_Booking
	 * @param string $message the booking feedback message, or the gateway's thank you after a return
	 * @param array $args 'returned' when the visitor is back from paying, 'refresh' when a booking just made asks for its confirmation again, 'overlay' when it is shown framed in the overlay (by default when the request says so, as the checkout's form and its requests for the confirmation do there)
	 * @return array
	 */
	public static function get_placed_view( $EM_Booking, $message = '', $args = array() ) {
		$awaiting = ! empty( $args['returned'] ) && static::awaits_payment( $EM_Booking );
		$overlay  = isset( $args['overlay'] ) ? (bool) $args['overlay'] : ! empty( $_REQUEST[ Checkout::$overlay_var ] );
		$view     = array(
			'booking_id'   => (int) $EM_Booking->booking_id,
			'reference'    => Checkout::get_booking_reference( $EM_Booking ),
			'status'       => Checkout::get_booking_status( $EM_Booking ),
			'confirmation' => static::render_confirmation( $EM_Booking, $message, array( 'awaiting' => $awaiting, 'overlay' => $overlay ) ),
			'summary'      => Checkout::get_booking_summary_html( $EM_Booking ),
			'awaiting'     => $awaiting,
		);
		if ( ! empty( $args['returned'] ) || ! empty( $args['refresh'] ) ) {
			$view['refresh'] = array(
				'action'    => static::$confirmation_action,
				'nonce'     => wp_create_nonce( static::confirmation_nonce_action( $EM_Booking ) ),
				'message'   => (string) $message,
				'signature' => static::get_message_signature( $EM_Booking, (string) $message ),
			);
			if ( ! empty( $args['returned'] ) ) {
				$view['refresh']['returned'] = 1;
			}
		}
		/**
		 * What the checkout shows for a placed booking, in the booking_add reply, a confirmation asked for again and the placed document.
		 * @param array $view
		 * @param EM_Booking $EM_Booking
		 * @param string $message
		 * @param array $args see get_placed_view()
		 */
		return apply_filters( 'em_booking_checkout_get_placed_view', $view, $EM_Booking, $message, $args );
	}

	/**
	 * Whether a booking the visitor is back from paying for still waits for that payment: awaiting online payment with nothing paid.
	 * @param EM_Booking $EM_Booking
	 * @return bool
	 */
	public static function awaits_payment( $EM_Booking ) {
		$awaiting = (int) $EM_Booking->booking_status === 4 && $EM_Booking->get_price() > 0 && (float) $EM_Booking->get_total_paid() <= 0;
		return (bool) apply_filters( 'em_booking_checkout_awaits_payment', $awaiting, $EM_Booking );
	}

	/**
	 * The nonce action that lets whoever made a booking in the checkout ask for its confirmation again. It names the booking's UUID, which only the booking's own replies carry, so a guest's nonce is not one anyone could make.
	 * @param EM_Booking $EM_Booking
	 * @return string
	 */
	protected static function confirmation_nonce_action( $EM_Booking ) {
		return static::$confirmation_action . '_' . $EM_Booking->booking_id . '_' . $EM_Booking->booking_uuid;
	}

	/**
	 * The signature of a confirmation message the server handed to the page for a placed booking, which the page sends back when it asks for the confirmation again, so that HTML coming back in that request is shown only when it is the server's own, see get_confirmation_reply().
	 * @param EM_Booking $EM_Booking
	 * @param string $message
	 * @return string
	 */
	public static function get_message_signature( $EM_Booking, $message ) {
		return hash_hmac( 'sha256', static::confirmation_nonce_action( $EM_Booking ) . '|' . $message, wp_salt( 'nonce' ) );
	}

	/**
	 * Whether a request may have a placed booking's confirmation again (see get_confirmation_reply()): a booking made in the checkout, asked for with the nonce its own replies carry, while the checkout is on.
	 * @param EM_Booking $EM_Booking
	 * @param string $nonce
	 * @return bool
	 */
	public static function can_refresh_confirmation( $EM_Booking, $nonce ) {
		return static::is_enabled() && static::is_checkout_booking( $EM_Booking ) && ! empty( $EM_Booking->booking_id ) && is_string( $nonce ) && $nonce !== '' && wp_verify_nonce( $nonce, static::confirmation_nonce_action( $EM_Booking ) );
	}

	/**
	 * The reply to the booking_checkout_confirmation booking action in em-actions.php, as the booking actions answer: the placed view (see get_placed_view()) as 'checkout' for whoever may have it, see can_refresh_confirmation(), and otherwise a refusal that reads the same whatever the booking, so it tells nothing about one. The message the request sends back keeps its HTML only with the signature it was handed out with, see get_message_signature(), and is shown as text otherwise.
	 * @param EM_Booking $EM_Booking the requested booking
	 * @return array 'result', 'success', 'message', and 'checkout' or 'errors'
	 */
	public static function get_confirmation_reply( $EM_Booking ) {
		$nonce = isset( $_REQUEST['nonce'] ) && is_string( $_REQUEST['nonce'] ) ? $_REQUEST['nonce'] : '';
		if ( ! static::can_refresh_confirmation( $EM_Booking, $nonce ) ) {
			$feedback = __( 'This booking could not be found.', 'events-manager' );
			return array(
				'result'  => false,
				'success' => false,
				'message' => $feedback,
				'errors'  => array( $feedback ),
			);
		}
		$message   = isset( $_REQUEST['message'] ) && is_string( $_REQUEST['message'] ) ? wp_unslash( $_REQUEST['message'] ) : '';
		$signature = isset( $_REQUEST['signature'] ) && is_string( $_REQUEST['signature'] ) ? wp_unslash( $_REQUEST['signature'] ) : '';
		if ( ! hash_equals( static::get_message_signature( $EM_Booking, $message ), $signature ) ) {
			$message = wp_strip_all_tags( $message );
		}
		return array(
			'result'   => true,
			'success'  => true,
			'message'  => '',
			'checkout' => static::get_placed_view( $EM_Booking, $message, array( 'returned' => ! empty( $_REQUEST['returned'] ) ) ),
		);
	}

	/**
	 * The actions offered once a booking is made: add the event to a calendar unless the booking was cancelled or not accepted (the event page's Add To Calendar button and its dropdown, #_EVENTADDTOCALENDAR), and the visitor's bookings when they have an account and the site a My Bookings page. An add-on adds its own on the filter, such as Pro's Pay now for a booking its payment page can take payment for.
	 * @param EM_Booking $EM_Booking
	 * @param array $args 'awaiting' when the payment the visitor is back from has not reached the booking yet, 'overlay' when the confirmation is framed in the overlay, so a link to another checkout document can keep it there (see Checkout::$overlay_var)
	 * @return array[] each with 'label', 'url', 'class' and optionally 'target' (_self for a link that stays in the overlay's frame) and 'html' (the action's own markup, printed in place of a link to 'url' inside an element with 'class')
	 */
	public static function get_confirmation_actions( $EM_Booking, $args = array() ) {
		$actions = array();
		if ( ! in_array( (int) $EM_Booking->booking_status, array( 2, 3 ), true ) ) {
			$actions[] = array(
				'label' => __( 'Add to calendar', 'events-manager' ),
				'url'   => $EM_Booking->get_event()->get_ical_url(),
				'class' => 'em-checkout-notice-action-secondary',
				'html'  => $EM_Booking->get_event()->output( '#_EVENTADDTOCALENDAR' ),
			);
		}
		if ( is_user_logged_in() && em_get_option( 'dbem_my_bookings_page' ) ) {
			$actions[] = array(
				'label' => __( 'View my bookings', 'events-manager' ),
				'url'   => em_get_my_bookings_url(),
				'class' => '',
			);
		}
		$args = array_merge( array( 'awaiting' => false, 'overlay' => false ), $args );
		/**
		 * The actions offered once a booking is made, see get_confirmation_actions(). An action with 'html' is printed as that markup inside an element with its 'class'; one without is a link to its 'url', and an action's 'label' and 'url' stay filled either way.
		 * @param array[] $actions each with 'label', 'url', 'class', and optionally 'target' and 'html'
		 * @param EM_Booking $EM_Booking
		 * @param array $args 'awaiting' and 'overlay'
		 */
		return apply_filters( 'em_booking_checkout_get_confirmation_actions', $actions, $EM_Booking, $args );
	}

	/**
	 * What replaces the form once a booking is made, see forms/bookingform/checkout/confirmation.php.
	 * @param EM_Booking $EM_Booking
	 * @param string $message the booking feedback message, HTML the server made or verified, which the template filters to what posts allow, as the settings it comes from are on saving
	 * @param array $args 'awaiting' when the payment the visitor is back from has not reached the booking yet, 'overlay' when it is framed in the overlay, see get_placed_view()
	 * @return string
	 */
	public static function render_confirmation( $EM_Booking, $message = '', $args = array() ) {
		ob_start();
		em_locate_template(
			'forms/bookingform/checkout/confirmation.php',
			true,
			array(
				'EM_Booking' => $EM_Booking,
				'EM_Event'   => $EM_Booking->get_event(),
				'message'    => (string) $message,
				'awaiting'   => ! empty( $args['awaiting'] ),
				'actions'    => static::get_confirmation_actions( $EM_Booking, array( 'awaiting' => ! empty( $args['awaiting'] ), 'overlay' => ! empty( $args['overlay'] ) ) ),
				'rows'       => $EM_Booking->get_checkout_details(),
			)
		);
		return ob_get_clean();
	}

	/* ------------------------------------------------------------------------------------------------------------------
	* Assets
	* ------------------------------------------------------------------------------------------------------------------ */

	/**
	 * The booking card loads the shell's stylesheet and script too, for the overlay it opens the checkout in.
	 * @param string[] $selectors
	 * @return string[]
	 */
	public static function get_asset_selectors( $selectors ) {
		$selectors[] = '.em-booking-card';
		return $selectors;
	}

	/**
	 * Adds the booking checkout's script to EM's lazy asset loader for a page with a booking card, set up from the loader's em_booking_checkout_js_loaded event. Its styles are the main stylesheet's (the card) and the shell's.
	 * @param array $assets
	 * @return array
	 */
	public static function em_enqueue_assets( $assets ) {
		$assets['.em-booking-card'] = array(
			'js' => array(
				'em-booking-checkout' => array(
					'url'   => EM_DIR_URI . 'includes/js/booking-checkout' . \EM_Scripts_and_Styles::get_minified_extension_js() . '.js?v=' . EM_VERSION,
					'event' => 'em_booking_checkout_js_loaded',
				),
			),
		);
		// a card listing its tickets uses the booking form script's steppers, which the booking checkout script sets up on the card once both have loaded, in whichever order
		$assets['.em-booking-card-tickets'] = array(
			'js' => array(
				'em-bookings' => array(
					'url'   => EM_DIR_URI . 'includes/js/bookingsform' . \EM_Scripts_and_Styles::get_minified_extension_js() . '.js?v=' . EM_VERSION,
					'event' => 'em_booking_form_js_loaded',
				),
			),
		);
		return $assets;
	}

	/**
	 * The booking checkout script's strings and settings, as EM.bookingCheckout.
	 * @param array $em_localized_js
	 * @return array
	 */
	public static function em_wp_localize_script( $em_localized_js ) {
		$em_localized_js['bookingCheckout'] = array(
			'queryVar'     => static::$query_var,
			'cardAction'   => static::$card_action,
			'dialog'       => __( 'Book this event', 'events-manager' ),
			'complete'     => __( 'Complete booking', 'events-manager' ),
			'choose'       => __( 'Choose your tickets', 'events-manager' ),
			'checkout'     => __( 'Checkout', 'events-manager' ),
			'free'         => __( 'Free', 'events-manager' ),
			'required'     => __( 'This field is required.', 'events-manager' ),
			'nameMissing'  => __( 'Enter your name.', 'events-manager' ),
			'emailMissing' => __( 'Enter an email address for your booking.', 'events-manager' ),
			'emailBad'     => __( 'Enter a valid email address.', 'events-manager' ),
			'consent'      => __( 'Please tick this box to continue.', 'events-manager' ),
			/* translators: 1: places left after this booking, 2: places available */
			'placesLeft'   => __( '%1$d of %2$d places left', 'events-manager' ),
			/* translators: %s is a time left, such as 9:58 */
			'held'         => __( 'Your places are held for %s', 'events-manager' ),
			'holdEnded'    => __( 'Your hold has ended. You can still book while places are available.', 'events-manager' ),
		);
		return $em_localized_js;
	}

	/**
	 * Enqueues the shell's assets and the booking checkout's script in the checkout document, where they load with it rather than through the lazy loader.
	 */
	public static function enqueue_assets() {
		Checkout::enqueue_assets();
		$js_min = \EM_Scripts_and_Styles::get_minified_extension_js();
		wp_enqueue_script( 'em-booking-checkout', plugins_url( 'includes/js/booking-checkout' . $js_min . '.js', EM_FILE ), array( 'events-manager-checkout' ), EM_VERSION, true );
		Checkout::add_loaded_event( 'em-booking-checkout', 'em_booking_checkout_js_loaded' );
	}
}
Booking_Checkout::init();
