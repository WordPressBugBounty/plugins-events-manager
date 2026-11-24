<?php
/**
 * The checkout's summary rail for an event booked by date and time until a date and time is chosen: the event with its image and place, and what is still to be chosen. Printed as a direct child of the shell's root, after the summary toggle naming its id. Once the chosen date's or time's booking form loads, its summary section is the rail, as for any other event, and this one is hidden by the checkout stylesheet.
 *
 * @var EM_Event $EM_Event
 * @var EM_Booking $EM_Booking the event's booking intent
 * @var string $id the aside's id, which the summary toggle names
 * @var string $picker what is picked before tickets, see \EM\Booking_Checkout::get_picker()
 */
$choose = [
	'date'      => __( 'Choose a date', 'events-manager' ),
	'date_time' => __( 'Choose a date and time', 'events-manager' ),
	'time'      => __( 'Choose a time', 'events-manager' ),
];
$meta   = [ esc_html( $choose[ $picker ] ?? $choose['date_time'] ) ];
if ( $EM_Event->has_location() ) {
	$meta[] = $EM_Event->output( '#_LOCATIONNAME' );
} elseif ( $EM_Event->has_event_location() ) {
	$meta[] = esc_html( $EM_Event->get_event_location()->get_label() );
}
/* this filter is documented in templates/forms/bookingform/checkout/summary-header.php */
$meta = apply_filters( 'em_booking_checkout_summary_meta', $meta, $EM_Booking );
?>
<aside class="em-checkout-aside em-checkout-booking-summary em-booking-checkout-pending" id="<?php echo esc_attr( $id ); ?>" aria-label="<?php esc_attr_e( 'Booking summary', 'events-manager' ); ?>">
	<div class="em-checkout-aside-inner">
		<div class="em-checkout-items"><?php
		em_locate_template(
			'checkout/summary-item.php',
			true,
			[
				'name'  => $EM_Event->event_name,
				'meta'  => $meta,
				'image' => (string) $EM_Event->get_image_url( 'thumbnail' ),
			]
		);
		?></div>
	</div>
</aside>
