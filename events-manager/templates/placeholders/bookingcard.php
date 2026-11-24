<?php
/**
 * The booking card #_BOOKINGFORM prints in place of the booking form when the booking checkout is on: the price, how many places are left and a button that opens the checkout, or why the event cannot be booked. Above it, whatever the inline form would have shown at its top, such as a payment gateway's thank you after paying offsite.
 *
 * The button is a link, so it works without JavaScript: to the checkout page while the event can be booked, which the booking checkout script opens in an overlay instead for a card whose data-state is open, or where a guest logs in to book, or wherever an add-on's own state sends the visitor. The root's classes come from the styling options as the booking form's do (em_template_classes()), and its state is its data-state.
 *
 * @var EM_Event $EM_Event
 * @var string $state what can be done, see \EM\Booking_Checkout::get_state()
 * @var string $url the checkout's address
 * @var string $price the price line, see \EM\Booking_Checkout::get_price_label()
 * @var string $note how many places are left, while the event can be booked
 * @var string $message why the event cannot be booked, as the inline form says it (HTML)
 * @var string $login_url where a visitor logs in to book
 * @var array $button the button, with 'label', 'url' and optionally 'rel', or empty for none, see \EM\Booking_Checkout::get_card_vars()
 * @var string $notice what the inline form would have printed above itself (HTML), or empty
 * @var string $notice_type the notice's kind: success, error, warning or info
 * @var bool $tickets whether the card lists the tickets for choosing here, see \EM\Booking_Checkout::has_card_tickets(), printed by placeholders/bookingcard/tickets.php in place of the price and button
 */
$tickets = !empty( $tickets );
?>
<div class="<?php em_template_classes( 'booking-card' ); ?>" id="em-booking-card-<?php echo absint( $EM_Event->event_id ); ?>" data-event="<?php echo absint( $EM_Event->event_id ); ?>" data-state="<?php echo esc_attr( $state ); ?>">
	<?php if ( $notice ) : ?>
		<div class="em-booking-card-notice em-booking-card-notice-<?php echo esc_attr( $notice_type ); ?>" role="<?php echo in_array( $notice_type, [ 'error', 'warning' ], true ) ? 'alert' : 'status'; ?>" tabindex="-1"><?php echo $notice; ?></div>
	<?php endif; ?>
	<?php if ( $tickets ) : ?>
		<?php em_locate_template( 'placeholders/bookingcard/tickets.php', true, [ 'EM_Event' => $EM_Event, 'url' => $url, 'button' => $button ] ); ?>
	<?php else : ?>
	<div class="em-booking-card-row">
		<div class="em-booking-card-info">
			<div class="em-booking-card-price"><?php echo esc_html( $price ); ?></div>
			<?php if ( $note ) : ?>
				<div class="em-booking-card-note"><?php echo esc_html( $note ); ?></div>
			<?php endif; ?>
		</div>
		<?php if ( !empty( $button ) ) : ?>
			<a class="em-booking-card-button em-button em-button-1" href="<?php echo esc_url( $button['url'] ); ?>"<?php echo !empty( $button['rel'] ) ? ' rel="' . esc_attr( $button['rel'] ) . '"' : ''; ?>><?php echo esc_html( $button['label'] ); ?></a>
		<?php endif; ?>
	</div>
	<?php endif; ?>
	<?php if ( $message ) : ?>
		<div class="em-booking-card-message"><?php echo $message; ?></div>
	<?php endif; ?>
</div>
