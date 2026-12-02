<?php
/**
 * This template will display the date strip for a recurring event, a side-scrolling row of its upcoming dates, allowing to pick recurrence dates to load the booking form selection.
 * The strip holds a page of dates, and loads the pages either side of it as it is scrolled or another month is chosen, which the booking_recurrence_dates action answers with this template again.
 */
/* @var EM_Event $EM_Event */
/* @var int $id */
/* @var array $dates_args arguments for the page of dates to show, see EM\Recurrences\Recurrence_Dates::get() */
$id = $id ?? $EM_Event->event_id;
$recurrence_dates = EM\Recurrences\Recurrence_Dates::get( $EM_Event, $dates_args ?? array() );
$timeslot_options = em_booking_timeslots_get_display_options( $EM_Event );
$today = ( new EM_DateTime( 'now', $recurrence_dates['timezone'] ) )->getDate();
$current_month = substr( $recurrence_dates['selected'] ?: ( $recurrence_dates['start'] ?: $today ), 0, 7 );
$month = false;
?>
<div id="em-booking-dates-<?php echo $id; ?>" class="em-booking-dates" data-picker="<?php echo $EM_Event->has_timeslots() ? 'date_time' : 'date'; ?>" data-timezone="<?php echo esc_attr( $recurrence_dates['timezone'] ); ?>" data-start="<?php echo esc_attr( $recurrence_dates['start'] ); ?>" data-end="<?php echo esc_attr( $recurrence_dates['end'] ); ?>" data-previous="<?php echo $recurrence_dates['has_previous'] ? 1 : 0; ?>" data-next="<?php echo $recurrence_dates['has_next'] ? 1 : 0; ?>" data-months="<?php echo esc_attr( implode( ',', $recurrence_dates['months'] ) ); ?>">
	<div class="em-booking-dates-nav input">
		<input type="month" class="em-booking-dates-month" value="<?php echo esc_attr( $current_month ); ?>" min="<?php echo esc_attr( reset( $recurrence_dates['months'] ) ); ?>" max="<?php echo esc_attr( end( $recurrence_dates['months'] ) ); ?>" aria-label="<?php esc_attr_e( 'Month', 'events-manager' ); ?>">
		<div class="em-booking-dates-arrows">
			<button type="button" class="em-booking-dates-prev" aria-label="<?php esc_attr_e( 'Previous', 'events-manager' ); ?>" disabled>
				<svg viewBox="0 0 15 15" xmlns="http://www.w3.org/2000/svg"><path d="M10 14L3 7.5L10 1" stroke="currentColor" stroke-linecap="square"></path></svg>
			</button>
			<button type="button" class="em-booking-dates-next" aria-label="<?php esc_attr_e( 'Next', 'events-manager' ); ?>">
				<svg viewBox="0 0 15 15" xmlns="http://www.w3.org/2000/svg"><path d="M5 14L12 7.5L5 1" stroke="currentColor" stroke-linecap="square"></path></svg>
			</button>
		</div>
	</div>
	<div class="em-booking-dates-list" role="group" aria-label="<?php esc_attr_e( 'Dates', 'events-manager' ); ?>">
		<?php foreach ( $recurrence_dates['dates'] as $date => $recurrence_date ) : ?>
			<?php if ( $month && $month !== substr( $date, 0, 7 ) ) : ?>
				<span class="em-booking-dates-divider" aria-hidden="true"><span><?php echo esc_html( date_i18n( substr( $date, 5, 2 ) === '01' ? 'M Y' : 'M', strtotime( $date ) ) ); ?></span></span>
			<?php endif; ?>
			<?php $month = substr( $date, 0, 7 ); ?>
			<?php include em_locate_template( 'forms/bookingform/recurring/date.php' ); ?>
		<?php endforeach; ?>
	</div>
</div>
