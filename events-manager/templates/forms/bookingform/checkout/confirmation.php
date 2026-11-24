<?php
/**
 * What replaces the checkout's form once a booking is made: a thank you, a banner with the booking's feedback and actions, and the booking's details. A booking since cancelled or not accepted shows its event and why instead, in the neutral look, and a booking whose payment the visitor is back from but which has not reached it yet says it is being confirmed.
 *
 * @var EM_Booking $EM_Booking
 * @var EM_Event $EM_Event
 * @var string $message the booking feedback message or the gateway's thank you, HTML allowed in posts, see \EM\Booking_Checkout::get_placed_view()
 * @var bool $awaiting whether the payment the visitor is back from has not reached the booking yet
 * @var array[] $actions links under the banner, each with 'label', 'url', 'class' and optionally 'target' (_self for a link that stays in the overlay's frame, such as another checkout document) and 'html' (its own markup, printed in place of the link), see \EM\Booking_Checkout::get_confirmation_actions()
 * @var array[] $rows the booking's details, each with 'key', 'label' and 'value' (HTML), see EM_Booking::get_checkout_details() and checkout/booking-details.php
 */
$status    = (int) $EM_Booking->booking_status;
$cancelled = in_array( $status, [ 2, 3 ], true );
if ( $cancelled ) {
	$title   = $status === 2 ? __( 'This booking was not accepted', 'events-manager' ) : __( 'This booking has been cancelled', 'events-manager' );
	$message = '';
} elseif ( $awaiting ) {
	$title   = __( 'We are confirming your payment', 'events-manager' );
	$message = esc_html__( 'This usually takes a few moments. This page updates once your payment is confirmed.', 'events-manager' );
} else {
	$title = $status === 1 ? __( 'Your booking is confirmed', 'events-manager' ) : __( 'Your booking has been received', 'events-manager' );
}
$name = trim( (string) $EM_Booking->get_person()->first_name );
if ( $name === '' ) {
	$parts = preg_split( '/\s+/', trim( (string) $EM_Booking->get_person()->get_name() ) );
	$name  = $parts ? $parts[0] : '';
}
?>
<?php if ( $cancelled ) : ?>
<div class="em-booking-checkout-done-mark">
	<p class="em-booking-checkout-done-title"><?php echo esc_html( $EM_Event->event_name ); ?></p>
</div>
<?php else : ?>
<div class="em-booking-checkout-done-mark">
	<span class="em-booking-checkout-done-icon"><span class="em-icon em-icon-checkmark" aria-hidden="true"></span></span>
	<div>
		<?php /* translators: %s is the first name of the person who booked */ ?>
		<p class="em-booking-checkout-done-title"><?php echo esc_html( $name !== '' ? sprintf( __( 'Thank you, %s', 'events-manager' ), $name ) : __( 'Thank you', 'events-manager' ) ); ?></p>
		<p class="em-booking-checkout-done-event"><?php echo esc_html( $EM_Event->event_name ); ?></p>
	</div>
</div>
<?php endif; ?>
<div class="em-checkout-notice em-checkout-notice-<?php echo $cancelled ? 'info' : 'success'; ?> em-checkout-notice-panel" role="status" tabindex="-1">
	<p class="em-checkout-notice-title"><?php echo esc_html( $title ); ?></p>
	<?php if ( $message !== '' ) : ?>
		<div class="em-checkout-notice-message"><?php echo wp_kses_post( $message ); ?></div>
	<?php endif; ?>
	<?php if ( $actions ) : ?>
		<div class="em-checkout-notice-actions">
			<?php foreach ( $actions as $action ) : ?>
				<?php if ( !empty( $action['html'] ) ) : ?>
					<span class="<?php echo esc_attr( trim( 'em-checkout-notice-action-html ' . $action['class'] ) ); ?>"><?php echo $action['html']; ?></span>
				<?php else : ?>
					<a class="<?php echo esc_attr( trim( 'em-checkout-notice-action ' . $action['class'] ) ); ?>" href="<?php echo esc_url( $action['url'] ); ?>"<?php echo !empty( $action['target'] ) ? ' target="' . esc_attr( $action['target'] ) . '"' : ''; ?>><?php echo esc_html( $action['label'] ); ?></a>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
<?php do_action( 'em_booking_checkout_confirmation_before_details', $EM_Event, $EM_Booking ); // do not delete ?>
<?php em_locate_template( 'checkout/booking-details.php', true, [ 'EM_Booking' => $EM_Booking, 'rows' => $rows ] ); ?>
