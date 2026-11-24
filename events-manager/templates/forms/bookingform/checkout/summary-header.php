<?php
/**
 * The top of the checkout's summary rail, printed on em_booking_form_summary_header: the event with its image, date and place, the number of places chosen on the image, and the line saying how long the places are held, which the checkout script fills from the booking intent. Filter em_booking_checkout_summary_meta to change the lines under the event's name, which are printed when the page loads and not refreshed with the booking.
 *
 * @var EM_Event $EM_Event
 * @var EM_Booking $EM_Booking the booking intent, or the placed booking
 */
$spaces = $EM_Booking->get_spaces();
$image  = (string) $EM_Event->get_image_url( 'thumbnail' );
$meta   = [ $EM_Event->output( '#_EVENTDATES @ #_EVENTTIMES' ) ];
if ( $EM_Event->has_location() ) {
	$meta[] = $EM_Event->output( '#_LOCATIONNAME' );
} elseif ( $EM_Event->has_event_location() ) {
	$meta[] = esc_html( $EM_Event->get_event_location()->get_label() );
}
/**
 * The lines under the event's name in the checkout's summary rail (and a placed booking's, see EM_Booking::get_checkout_items()), for lines about the event itself. They are printed when the page loads and are not refreshed with the booking, since the summary refresh replaces only .em-booking-form-summary, so lines about the booking (places, seats, a price) belong on the booking form's summary actions, such as em_booking_form_summary_after_tickets.
 * @param string[] $meta lines of HTML
 * @param EM_Booking $EM_Booking the booking intent, or the placed booking
 */
$meta = apply_filters( 'em_booking_checkout_summary_meta', $meta, $EM_Booking );
?>
<div class="em-checkout-items"><?php
em_locate_template(
	'checkout/summary-item.php',
	true,
	[
		'name'        => $EM_Event->event_name,
		'meta'        => $meta,
		'image'       => $image,
		'count'       => $spaces,
		/* translators: %d is a number of places */
		'count_label' => sprintf( _n( '%d place', '%d places', $spaces, 'events-manager' ), $spaces ),
		'badge'       => true,
	]
);
?></div>
<div class="em-booking-checkout-hold" role="timer" hidden></div>
