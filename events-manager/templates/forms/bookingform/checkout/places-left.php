<?php
/**
 * How many places are left, under the tickets in the checkout, printed on em_booking_form_after_tickets. The checkout script counts down from it as places are chosen.
 *
 * @var EM_Event $EM_Event
 */
?>
<p class="em-booking-checkout-places-left" data-available="<?php echo esc_attr( (int) $EM_Event->get_bookings()->get_available_spaces() ); ?>"><?php echo esc_html( \EM\Booking_Checkout::get_spaces_label( $EM_Event ) ); ?></p>
