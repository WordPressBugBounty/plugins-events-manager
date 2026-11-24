<?php
/**
 * The booking form's checkout variant: the event's booking form (placeholders/bookingform.php, loaded as the inline form loads it, or for an event booked by date and time the picker EM_Event::output_booking_form() prints, forms/bookingform/booking-recurring.php or booking-timeslots.php, which loads the chosen date's or time's booking form) inside the checkout shell, with the shell's header, summary toggle and footer around it. The checkout stylesheet arranges the form: its sections in the main column and its summary section as the summary rail beside them, behind the toggle on a phone. What the checkout adds to the form (the event and hold line in the summary, the places left, the amount due, its button wording) attaches through the form's own actions and filters, see \EM\Booking_Checkout::add_form_hooks().
 *
 * Until a date and time is chosen, the summary rail is forms/bookingform/checkout/summary-pending.php, which the chosen occurrence's summary section replaces as it loads.
 *
 * When the event cannot be booked, a banner says why instead of the form. A booking already made (a visitor back from paying offsite) is shown placed: its summary in the rail and its confirmation in place of the form.
 *
 * For non-advanced users, it's SERIOUSLY NOT recommended you edit this file. The booking form inside it is placeholders/bookingform.php and the files in the forms/bookingform folder, so a copy of those in your theme applies here as it does on the event page, and the booking form actions and filters fire here as they do there. Change the booking form settings, use CSS, or hook into those actions and filters instead.
 *
 * The em, pixelbones and input classes are fixed rather than taken from the styling options, like EM's modals, so the checkout keeps the pixelbones look on any site.
 *
 * @var EM_Event $EM_Event
 * @var EM_Booking $EM_Booking booking intent, or the placed booking when $placed
 * @var int $tickets_count
 * @var int $available_tickets_count
 * @var bool $can_book
 * @var bool $is_open whether there are any available tickets right now
 * @var bool $is_free
 * @var bool $show_tickets
 * @var string|int $id the booking form's id, or the placed booking's id
 * @var bool $already_booked
 * @var string $state what can be done, see \EM\Booking_Checkout::get_state(), or placed for a booking already made
 * @var bool $overlay whether the checkout is framed in an overlay over the event page
 * @var string $picker what is picked before tickets, see \EM\Booking_Checkout::get_picker(): date, date_time, time, or empty
 * @var bool $placed whether this is a booking already made, which the variables below describe
 * @var string $confirmation the placed booking's confirmation, see forms/bookingform/checkout/confirmation.php
 * @var string $summary the placed booking's summary, see \EM\Checkout::get_booking_summary_html()
 * @var string $reference the placed booking's reference
 * @var array $status the placed booking's status pill, 'label' and 'type'
 * @var array $script what the checkout script needs for a placed booking: its id, whether its payment is still being confirmed, how to ask again and the address to keep
 */
$classes = [ 'em', 'pixelbones', 'input', 'em-checkout', 'em-booking-checkout' ];
if ( $overlay ) {
	$classes[] = 'mode-overlay';
}
if ( $placed ) {
	$classes[] = 'booked';
} elseif ( $state !== 'open' ) {
	$classes[] = 'no-summary';
}
$header = [
	'overlay'   => $overlay,
	'back_url'  => $EM_Event->get_permalink(),
	'back_text' => __( 'Back to the event', 'events-manager' ),
	'reference' => $placed ? $reference : '',
	'status'    => $placed ? $status : [],
];
$login_url = wp_login_url( \EM\Booking_Checkout::url( $EM_Event ) );
$picker    = $picker ?? '';
if ( $picker && !$placed ) {
	$classes[] = 'picker-' . str_replace( '_', '-', $picker );
}
$titles    = [
	'date'      => __( 'Date', 'events-manager' ),
	'date_time' => __( 'Date and time', 'events-manager' ),
];
?>
<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-state="<?php echo esc_attr( $state ); ?>" data-event="<?php echo absint( $EM_Event->event_id ); ?>"<?php if ( $placed ) : ?> data-placed="<?php echo esc_attr( wp_json_encode( $script ) ); ?>"<?php endif; ?>>
	<?php em_locate_template( 'checkout/header.php', true, $header ); ?>
	<?php if ( $placed ) : ?>
		<?php em_locate_template( 'checkout/summary-toggle.php', true, [ 'controls' => 'em-checkout-aside-' . $id, 'amount' => $EM_Booking->get_price() > 0 ? $EM_Booking->get_price( true ) : __( 'Free', 'events-manager' ) ] ); ?>
		<?php em_locate_template( 'checkout/booking-summary.php', true, [ 'EM_Booking' => $EM_Booking, 'id' => 'em-checkout-aside-' . $id, 'summary' => $summary ] ); ?>
	<?php elseif ( $state === 'open' && $picker ) : ?>
		<?php em_locate_template( 'checkout/summary-toggle.php', true, [ 'controls' => 'em-booking-checkout-pending-' . $id, 'amount' => \EM\Booking_Checkout::get_price_label( $EM_Event ) ] ); ?>
		<?php em_locate_template( 'forms/bookingform/checkout/summary-pending.php', true, [ 'EM_Event' => $EM_Event, 'EM_Booking' => $EM_Booking, 'id' => 'em-booking-checkout-pending-' . $id, 'picker' => $picker ] ); ?>
	<?php elseif ( $state === 'open' ) : ?>
		<?php em_locate_template( 'checkout/summary-toggle.php', true, [ 'controls' => 'em-booking-form-section-summary-' . $id, 'amount' => $EM_Booking->get_price() > 0 ? $EM_Booking->get_price( true ) : ( $EM_Booking->get_spaces() > 0 || $is_free ? __( 'Free', 'events-manager' ) : $EM_Event->format_price( 0 ) ) ] ); ?>
	<?php endif; ?>
	<main class="em-checkout-main">
		<div class="em-checkout-main-inner">
			<div class="em-checkout-notices"></div>
			<?php if ( $placed ) : ?>
				<div class="em-booking-checkout-confirmation"><?php echo $confirmation; ?></div>
			<?php elseif ( $state === 'open' ) : ?>
				<?php if ( !empty( $titles[ $picker ] ) ) : ?>
					<h3 class="em-booking-section-title em-booking-checkout-picker-title"><?php echo esc_html( $titles[ $picker ] ); ?></h3>
				<?php endif; ?>
				<?php $vars = compact( 'EM_Event', 'EM_Booking', 'tickets_count', 'available_tickets_count', 'can_book', 'is_open', 'is_free', 'show_tickets', 'id', 'already_booked' ); ?>
				<?php if ( $picker === 'date' || $picker === 'date_time' ) : ?>
					<?php em_locate_template( 'forms/bookingform/booking-recurring.php', true, $vars ); ?>
				<?php elseif ( $picker === 'time' ) : ?>
					<?php em_locate_template( 'forms/bookingform/booking-timeslots.php', true, $vars ); ?>
				<?php else : ?>
					<?php em_locate_template( 'placeholders/bookingform.php', true, $vars ); ?>
				<?php endif; ?>
				<div class="em-booking-checkout-confirmation" hidden></div>
			<?php else : ?>
				<?php
				$actions = [];
				if ( $state === 'login' ) {
					$actions[] = [ 'label' => __( 'Log in', 'events-manager' ), 'url' => $login_url, 'class' => 'em-checkout-notice-action-primary' ];
				}
				$actions[] = [ 'label' => __( 'Back to the event', 'events-manager' ), 'url' => $EM_Event->get_permalink() ];
				em_locate_template( 'checkout/notice.php', true, [
					'type'    => 'info',
					'panel'   => true,
					'title'   => $EM_Event->event_name,
					'html'    => \EM\Booking_Checkout::get_status_message( $EM_Event, $state ),
					'actions' => $actions,
				] );
				?>
			<?php endif; ?>
		</div>
	</main>
	<?php em_locate_template( 'checkout/footer.php', true, [ 'EM_Event' => $EM_Event, 'EM_Booking' => $EM_Booking ] ); ?>
</div>
