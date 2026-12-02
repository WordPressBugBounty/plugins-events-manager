<?php
/**
 * This template will display a single date in the date strip for a recurring event.
 */
/* @var EM_Event $EM_Event the recurring event */
/* @var string $date the date as Y-m-d */
/* @var array $recurrence_date the date's status (available, fully-booked or unavailable), spaces left and whether it is selectable */
/* @var array $recurrence_dates the page of dates this one is in */
/* @var array $timeslot_options */
/* @var string $today today's date as Y-m-d, in the timezone of the dates */
$timeslot_options = $timeslot_options ?? em_booking_timeslots_get_display_options( $EM_Event );
$timestamp = strtotime( $date );
$is_selected = !empty( $recurrence_dates['selected'] ) && $recurrence_dates['selected'] === $date;
// spaces are only mentioned once few are left, which says the date is filling up without listing what every date holds
$is_scarce = $recurrence_date['status'] === 'available' && $timeslot_options['show_spaces'] && $recurrence_date['spaces'] <= apply_filters( 'em_booking_date_scarce_spaces', 3, $EM_Event );
$status = '';
if ( $recurrence_date['status'] === 'fully-booked' ) {
	$status = __( 'Sold Out', 'events-manager' );
} elseif ( $is_scarce ) {
	/* translators: %d is the number of spaces left on a date */
	$status = sprintf( __( '%d left', 'events-manager' ), $recurrence_date['spaces'] );
}
$label = date_i18n( em_get_date_format(), $timestamp ) . ( $status ? ', ' . $status : '' );
$classes = array( 'em-booking-date', $recurrence_date['status'] );
if ( $is_selected ) $classes[] = 'selected';
if ( $is_scarce ) $classes[] = 'scarce';
?>
<button type="button" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-date="<?php echo esc_attr( $date ); ?>" data-month="<?php echo esc_attr( substr( $date, 0, 7 ) ); ?>" data-month-label="<?php echo esc_attr( date_i18n( substr( $date, 5, 2 ) === '01' ? 'M Y' : 'M', $timestamp ) ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" aria-pressed="<?php echo $is_selected ? 'true' : 'false'; ?>" <?php disabled( !$recurrence_date['selectable'] ); ?>>
	<span class="em-booking-date-weekday"><?php echo esc_html( $date === ( $today ?? '' ) ? __( 'Today', 'events-manager' ) : date_i18n( 'D', $timestamp ) ); ?></span>
	<span class="em-booking-date-day"><?php echo esc_html( date_i18n( 'j', $timestamp ) ); ?></span>
	<span class="em-booking-date-status"><?php echo esc_html( $status ); ?></span>
</button>
