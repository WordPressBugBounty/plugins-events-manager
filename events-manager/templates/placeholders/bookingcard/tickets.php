<?php
/**
 * The booking card's ticket list, printed by placeholders/bookingcard.php in place of its price and button when tickets are chosen on the event page (see \EM\Booking_Checkout::has_card_tickets()): each ticket the visitor can book with its price and minus and plus buttons, then the total and the button that opens the checkout with those tickets chosen.
 *
 * It is a form that asks for the checkout's address with the chosen spaces (em_tickets[ID][spaces], which the booking form reads), so it works without JavaScript; with it, the booking checkout script opens that address in the checkout's overlay. It uses the stepper list's markup and classes, so the booking form script's steppers drive each ticket's spaces select as in the booking form. It is not the booking form, so none of the booking form's actions fire here; they fire in the checkout's form, where the tickets arrive chosen.
 *
 * @var EM_Event $EM_Event
 * @var string $url the checkout's address
 * @var array $button the button, with 'label'
 */
global $allowedposttags;
$query = [];
parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
$max_spaces = $EM_Event->get_bookings()->get_booking_max_spaces();
// what the card works out the total with: the site's currency format with its symbol, and its separators
$currency = [
	'format'    => str_replace( '@', em_get_currency_symbol( true ), em_get_option( 'dbem_bookings_currency_format', '@#' ) ),
	'decimal'   => em_get_option( 'dbem_bookings_currency_decimal_point', '.' ),
	'thousands' => em_get_option( 'dbem_bookings_currency_thousands_sep', ',' ),
];
?>
<form class="em-booking-card-tickets" action="<?php echo esc_url( strtok( $url, '?' ) ); ?>" method="get" data-currency="<?php echo esc_attr( wp_json_encode( $currency ) ); ?>">
	<?php foreach ( $query as $name => $value ) : ?>
		<?php if ( is_string( $value ) ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
		<?php endif; ?>
	<?php endforeach; ?>
	<div class="em-tickets-stepper" data-max-spaces="<?php echo absint( $max_spaces ); ?>">
		<?php foreach ( $EM_Event->get_bookings()->get_tickets()->tickets as $EM_Ticket ) : /* @var EM_Ticket $EM_Ticket */ ?>
			<?php if ( $EM_Ticket->is_displayable() ) : ?>
				<?php $spaces_options = $EM_Ticket->get_spaces_options( true, 0 ); ?>
				<div class="em-ticket em-ticket-<?php echo absint( $EM_Ticket->ticket_id ); ?>" data-ticket-id="<?php echo absint( $EM_Ticket->ticket_id ); ?>" data-price="<?php echo esc_attr( (float) $EM_Ticket->get_price() ); ?>">
					<div class="em-ticket-type">
						<span class="em-ticket-name"><?php echo wp_kses( $EM_Ticket->name, 'em_ticket_name' ); ?></span>
						<?php if ( !empty( $EM_Ticket->description ) ) : ?>
							<span class="em-ticket-desc ticket-desc"><?php echo wp_kses( $EM_Ticket->description, $allowedposttags ); ?></span>
						<?php endif; ?>
					</div>
					<div class="em-ticket-price"><?php echo $EM_Ticket->get_price() > 0 ? esc_html( $EM_Ticket->get_price( true ) ) : esc_html__( 'Free', 'events-manager' ); ?></div>
					<div class="em-ticket-spaces">
						<?php if ( $spaces_options ) : ?>
							<?php echo $spaces_options; ?>
							<div class="em-ticket-stepper" data-ticket-id="<?php echo absint( $EM_Ticket->ticket_id ); ?>">
								<button type="button" class="em-ticket-stepper-button" data-step="-1" aria-label="<?php echo esc_attr( sprintf( __( 'Remove one %s', 'events-manager' ), wp_strip_all_tags( $EM_Ticket->name ) ) ); ?>" data-nostyle><span class="em-icon em-icon-minus" aria-hidden="true"></span></button>
								<output class="em-ticket-stepper-count" aria-live="polite">0</output>
								<button type="button" class="em-ticket-stepper-button" data-step="1" aria-label="<?php echo esc_attr( sprintf( __( 'Add one %s', 'events-manager' ), wp_strip_all_tags( $EM_Ticket->name ) ) ); ?>" data-nostyle><span class="em-icon em-icon-plus" aria-hidden="true"></span></button>
							</div>
						<?php else : ?>
							<span class="em-ticket-unavailable"><?php esc_html_e( 'Unavailable', 'events-manager' ); ?></span>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
		<?php endforeach; ?>
	</div>
	<div class="em-booking-card-row">
		<div class="em-booking-card-info">
			<div class="em-booking-card-note em-booking-card-total-label"><?php esc_html_e( 'Total', 'events-manager' ); ?></div>
			<div class="em-booking-card-price em-booking-card-total" data-free="<?php esc_attr_e( 'Free', 'events-manager' ); ?>"><?php echo esc_html( \EM\Booking_Checkout::get_price_label( $EM_Event ) ); ?></div>
		</div>
		<button type="submit" class="em-booking-card-button em-button em-button-1"><?php echo esc_html( $button['label'] ); ?></button>
	</div>
</form>
