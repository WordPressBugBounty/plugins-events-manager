<?php
/*
 * This file generates the ticket list in the stepper style (the Ticket selection style setting): each ticket with its price and minus and plus buttons for its spaces, for one ticket or several.
 * Each stepper drives the ticket's own em-ticket-select, which stays in the form and shows instead of the stepper until the booking form script is ready or when JavaScript is off, so anything watching that select keeps working.
 * If you want to add to this form, you'd be better off hooking into the actions below, which are the actions of ticket-single.php and tickets-list.php:
 * - One ticket (where the classic style shows ticket-single.php) fires em_booking_form_ticket_header, the em_booking_form_tickets_cols filter, then per column em_booking_form_ticket_info (after the name), em_booking_form_ticket_spaces (after the spaces control) or em_booking_form_ticket_field_{type}, then em_booking_form_ticket_footer.
 * - Several tickets (where the classic style shows tickets-list.php) fire the em_booking_form_tickets_cols filter, then per displayable ticket em_booking_form_tickets_loop_header, the ticket's row with em_booking_form_ticket_info (after the name) and em_booking_form_tickets_col_{type}, then em_booking_form_tickets_loop_footer after the row.
 * What the list actions print are table rows (such as Pro's attendee forms), so several tickets are listed in a table, as in tickets-list.php.
 */
/* @var EM_Event $EM_Event */
/* @var EM_Booking $EM_Booking booking intent */
/* @var string $id */
/* @var int $available_tickets_count */
global $allowedposttags;
$available_tickets_count = $available_tickets_count ?? count( $EM_Event->get_bookings()->get_available_tickets() );
$max_spaces = $EM_Event->get_bookings()->get_booking_max_spaces();
?>
<?php if ( $available_tickets_count == 1 && !em_get_option('dbem_bookings_tickets_single_form') ): ?>
	<?php $EM_Ticket = $EM_Event->get_bookings()->get_available_tickets()->get_first(); /* @var EM_Ticket $EM_Ticket */ ?>
	<div class="em-tickets-stepper em-tickets-single" data-max-spaces="<?php echo absint($max_spaces); ?>">
		<div class="em-ticket em-ticket-<?php echo absint($EM_Ticket->ticket_id); ?>" data-ticket-id="<?php echo absint($EM_Ticket->ticket_id); ?>">
			<?php
			do_action('em_booking_form_ticket_header', $EM_Ticket); //do not delete
			$collumns = $EM_Event->get_tickets()->get_ticket_collumns(); //array of collumn type => title
			?>
			<?php foreach( $collumns as $type => $name ): ?>
				<?php if( $type == 'type' ): ?>
					<div class="em-ticket-type">
						<span class="em-ticket-name"><?php echo wp_kses($EM_Ticket->name, 'em_ticket_name'); ?></span>
						<?php do_action('em_booking_form_ticket_info', $EM_Ticket, $EM_Event); //do not delete ?>
						<?php if( !empty($EM_Ticket->description) ): ?>
						<span class="em-ticket-desc ticket-desc"><?php echo wp_kses($EM_Ticket->description, $allowedposttags); ?></span>
						<?php endif; ?>
					</div>
				<?php elseif( $type == 'price' ): ?>
					<div class="em-ticket-price"><?php echo $EM_Ticket->get_price() > 0 ? esc_html($EM_Ticket->get_price(true)) : esc_html__('Free', 'events-manager'); ?></div>
				<?php elseif( $type == 'spaces' ): ?>
					<div class="em-ticket-spaces">
						<?php if( $EM_Ticket->get_available_spaces() > 1 && ( empty($EM_Ticket->max) || $EM_Ticket->max > 1 ) ): //more than one space available ?>
							<?php
							$default = !empty($_REQUEST['em_tickets'][$EM_Ticket->ticket_id]['spaces']) ? absint($_REQUEST['em_tickets'][$EM_Ticket->ticket_id]['spaces']) : 0;
							$spaces_options = $EM_Ticket->get_spaces_options(false, $default);
							?>
							<?php if( $spaces_options ): ?>
								<?php echo $spaces_options; ?>
								<div class="em-ticket-stepper" data-ticket-id="<?php echo absint($EM_Ticket->ticket_id); ?>">
									<button type="button" class="em-ticket-stepper-button" data-step="-1" aria-label="<?php echo esc_attr( sprintf( __('Remove one %s', 'events-manager'), wp_strip_all_tags($EM_Ticket->name) ) ); ?>" data-nostyle><span class="em-icon em-icon-minus" aria-hidden="true"></span></button>
									<output class="em-ticket-stepper-count" aria-live="polite">0</output>
									<button type="button" class="em-ticket-stepper-button" data-step="1" aria-label="<?php echo esc_attr( sprintf( __('Add one %s', 'events-manager'), wp_strip_all_tags($EM_Ticket->name) ) ); ?>" data-nostyle><span class="em-icon em-icon-plus" aria-hidden="true"></span></button>
								</div>
							<?php else: ?>
								<strong><?php esc_html_e('N/A', 'events-manager'); ?></strong>
							<?php endif; ?>
						<?php else: //if only one space or ticket max spaces per booking is 1 ?>
							<input type="hidden" name="em_tickets[<?php echo absint($EM_Ticket->ticket_id); ?>][spaces]" value="1" class="em-ticket-select" data-ticket-id="<?php echo absint($EM_Ticket->ticket_id); ?>">
							<span class="em-ticket-spaces-fixed">1</span>
						<?php endif; ?>
					</div>
					<?php do_action('em_booking_form_ticket_spaces', $EM_Ticket); //do not delete ?>
				<?php else: ?>
					<?php do_action('em_booking_form_ticket_field_'.$type, $EM_Ticket, $EM_Event); ?>
				<?php endif; ?>
			<?php endforeach; ?>
			<?php do_action('em_booking_form_ticket_footer', $EM_Ticket); //do not delete ?>
		</div>
	</div>
<?php else: ?>
	<?php
	$EM_Tickets = $EM_Event->get_bookings()->get_tickets(); //already instantiated, so should be a quick retrieval.
	$collumns = $EM_Tickets->get_ticket_collumns(); //array of collumn type => title
	?>
	<table class="em-tickets-stepper" data-max-spaces="<?php echo absint($max_spaces); ?>">
		<?php foreach( $EM_Tickets->tickets as $EM_Ticket ): /* @var EM_Ticket $EM_Ticket */ ?>
			<?php if( $EM_Ticket->is_displayable() ): ?>
			<?php do_action('em_booking_form_tickets_loop_header', $EM_Ticket); //do not delete ?>
				<tr class="em-ticket em-ticket-<?php echo absint($EM_Ticket->ticket_id); ?>" data-ticket-id="<?php echo absint($EM_Ticket->ticket_id); ?>">
					<?php foreach( $collumns as $type => $name ): ?>
						<?php if( $type == 'type' ): ?>
							<td class="em-ticket-type">
								<span class="em-ticket-name"><?php echo wp_kses($EM_Ticket->name, 'em_ticket_name'); ?></span>
								<?php do_action('em_booking_form_ticket_info', $EM_Ticket, $EM_Event); //do not delete ?>
								<?php if( !empty($EM_Ticket->description) ): ?>
								<span class="em-ticket-desc ticket-desc"><?php echo wp_kses($EM_Ticket->description, $allowedposttags); ?></span>
								<?php endif; ?>
							</td>
						<?php elseif( $type == 'price' ): ?>
							<td class="em-ticket-price"><?php echo $EM_Ticket->get_price() > 0 ? esc_html($EM_Ticket->get_price(true)) : esc_html__('Free', 'events-manager'); ?></td>
						<?php elseif( $type == 'spaces' ): ?>
							<td class="em-ticket-spaces">
								<?php
								$default = !empty($_REQUEST['em_tickets'][$EM_Ticket->ticket_id]['spaces']) ? absint($_REQUEST['em_tickets'][$EM_Ticket->ticket_id]['spaces']) : 0;
								$spaces_options = $EM_Ticket->get_spaces_options(true, $default);
								?>
								<?php if( $spaces_options ): ?>
									<?php echo $spaces_options; ?>
									<div class="em-ticket-stepper" data-ticket-id="<?php echo absint($EM_Ticket->ticket_id); ?>">
										<button type="button" class="em-ticket-stepper-button" data-step="-1" aria-label="<?php echo esc_attr( sprintf( __('Remove one %s', 'events-manager'), wp_strip_all_tags($EM_Ticket->name) ) ); ?>" data-nostyle><span class="em-icon em-icon-minus" aria-hidden="true"></span></button>
										<output class="em-ticket-stepper-count" aria-live="polite">0</output>
										<button type="button" class="em-ticket-stepper-button" data-step="1" aria-label="<?php echo esc_attr( sprintf( __('Add one %s', 'events-manager'), wp_strip_all_tags($EM_Ticket->name) ) ); ?>" data-nostyle><span class="em-icon em-icon-plus" aria-hidden="true"></span></button>
									</div>
								<?php else: ?>
									<span class="em-ticket-unavailable"><?php esc_html_e('Unavailable', 'events-manager'); ?></span>
								<?php endif; ?>
							</td>
						<?php else: ?>
							<?php do_action('em_booking_form_tickets_col_'.$type, $EM_Ticket, $EM_Event); ?>
						<?php endif; ?>
					<?php endforeach; ?>
				</tr>
			<?php do_action('em_booking_form_tickets_loop_footer', $EM_Ticket); //do not delete ?>
			<?php endif; ?>
		<?php endforeach; ?>
	</table>
<?php endif; ?>