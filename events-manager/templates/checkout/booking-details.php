<?php
/**
 * The details of a placed booking, the same in every checkout flow that shows one (the booking checkout's confirmation, the payment page): who it is for, the event, where, the tickets, and whatever add-ons add, such as the booking form's answers, the attendees and how it is paid.
 *
 * @var EM_Booking $EM_Booking the placed booking
 * @var array[] $rows each with 'key', 'label' and 'value' (HTML), and for a form answer the field's 'type', see EM_Booking::get_checkout_details()
 * @var string $title the section's heading, such as "Booking details"
 */
$rows  = $rows ?? $EM_Booking->get_checkout_details();
$title = $title ?? __( 'Booking details', 'events-manager' );
?>
<section class="em-checkout-section em-checkout-details">
	<h2 class="em-checkout-section-title"><?php echo esc_html( $title ); ?></h2>
	<dl class="em-checkout-review">
		<?php foreach ( $rows as $row ) : ?>
			<div class="em-checkout-review-row em-checkout-review-<?php echo esc_attr( $row['key'] ); ?><?php echo !empty( $row['type'] ) ? ' em-checkout-review-type-' . esc_attr( $row['type'] ) : ''; ?>">
				<dt><?php echo esc_html( $row['label'] ); ?></dt>
				<dd><?php echo wp_kses_post( $row['value'] ); ?></dd>
			</div>
		<?php endforeach; ?>
	</dl>
</section>
