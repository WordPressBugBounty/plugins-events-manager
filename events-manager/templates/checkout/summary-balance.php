<?php
/**
 * What a placed booking has paid and what is still due, under its total in a checkout's summary rail, printed on em_booking_form_summary_after_total by \EM\Checkout::summary_balance() and under the total of a booking without places, see checkout/booking-summary.php.
 *
 * @var EM_Booking $EM_Booking the placed booking
 */
$paid = (float) $EM_Booking->get_total_paid();
$due  = max( 0, (float) $EM_Booking->get_price() - $paid );
?>
<div class="em-bs-section em-bs-section-balance">
	<div class="em-bs-row em-bs-row-paid">
		<div class="em-bs-cell-desc"><?php esc_html_e( 'Paid', 'events-manager' ); ?></div>
		<div class="em-bs-cell-price"><?php echo $paid > 0 ? '&minus;' . esc_html( $EM_Booking->format_price( $paid ) ) : esc_html( $EM_Booking->format_price( 0 ) ); ?></div>
	</div>
	<div class="em-bs-row em-bs-row-due">
		<div class="em-bs-cell-desc"><?php esc_html_e( 'Amount due', 'events-manager' ); ?></div>
		<div class="em-bs-cell-price"><?php echo esc_html( $EM_Booking->format_price( $due ) ); ?></div>
	</div>
</div>
