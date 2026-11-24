<?php
/**
 * What the booking is charged when it is made, above the checkout's button, printed on em_booking_form_before_buttons while a payment method can take it. It shows "Due now" when that is part of the price, such as a deposit; the checkout script keeps it in step with the booking intent and shows it only while something is due.
 *
 * @var EM_Event $EM_Event
 * @var EM_Booking $EM_Booking the booking intent
 * @var float $amount the amount taken now, see \EM\Booking_Checkout::get_amount_due_now()
 */
$price = $EM_Booking->get_spaces() > 0 ? (float) $EM_Booking->get_price() : 0;
?>
<div class="em-checkout-due"<?php echo $amount > 0 ? '' : ' hidden'; ?>>
	<span class="em-checkout-due-label" data-label-total="<?php esc_attr_e( 'Total due', 'events-manager' ); ?>" data-label-now="<?php esc_attr_e( 'Due now', 'events-manager' ); ?>"><?php echo $amount < $price ? esc_html__( 'Due now', 'events-manager' ) : esc_html__( 'Total due', 'events-manager' ); ?></span>
	<span class="em-checkout-due-amount"><?php echo esc_html( $EM_Booking->format_price( $amount ) ); ?></span>
</div>
