<?php
/**
 * The summary rail of a placed booking, the same in every checkout flow that shows one (the booking checkout once a booking is made, the payment page): what was booked with its image, date and place, then the booking form's summary of its tickets and costs with what is paid and what is due. A booking without places, such as a posting order, lists the parts of its price under its items and then its total.
 *
 * Printed as a direct child of the shell's root, after checkout/summary-toggle.php naming its id.
 *
 * @var EM_Booking $EM_Booking the placed booking
 * @var string $id the aside's id, which the summary toggle names
 * @var string $label the aside's accessible name, such as "Booking summary"
 * @var array[] $items what was booked, see EM_Booking::get_checkout_items()
 * @var string $summary the booking form's summary of the booking, see \EM\Checkout::get_booking_summary_html()
 */
$id      = $id ?? 'em-checkout-aside-' . $EM_Booking->booking_id;
$label   = $label ?? __( 'Booking summary', 'events-manager' );
$items   = $items ?? $EM_Booking->get_checkout_items();
$summary = $summary ?? \EM\Checkout::get_booking_summary_html( $EM_Booking );
?>
<aside class="em-checkout-aside em-checkout-booking-summary" id="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( $label ); ?>">
	<div class="em-checkout-aside-inner">
		<div class="em-checkout-items"><?php foreach ( $items as $item ) { em_locate_template( 'checkout/summary-item.php', true, $item ); } ?></div>
		<div class="em-booking-form-summary">
			<?php if ( $summary !== '' ) : ?>
				<?php echo $summary; ?>
			<?php else : ?>
				<div class="em-booking-summary" data-amount="<?php echo esc_attr( $EM_Booking->get_price() ); ?>" data-amount-formatted="<?php echo esc_attr( $EM_Booking->get_price( true ) ); ?>">
					<div class="em-bs-section em-bs-section-total">
						<div class="em-bs-row em-bs-row-total">
							<div class="em-bs-cell-desc"><?php esc_html_e( 'Total Price', 'events-manager' ); ?></div>
							<div class="em-bs-cell-price"><?php echo $EM_Booking->get_price() > 0 ? esc_html( $EM_Booking->get_price( true ) ) : esc_html__( 'Free', 'events-manager' ); ?></div>
						</div>
					</div>
					<?php \EM\Checkout::summary_balance( $EM_Booking ); ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</aside>
