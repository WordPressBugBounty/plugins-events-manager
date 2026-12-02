<?php
/**
 * The timezone a booking form's times are shown in, which the visitor can change. It shows as a globe and the timezone with the time there now, and becomes the list of timezones when clicked.
 */
/* @var EM_Event $EM_Event the event whose times are shown, in the timezone they are shown in */
/* @var string $id */
/* @var array $timeslot_options */
$EM_DateTimeZone = $EM_Event->get_timezone();
$now = new EM_DateTime( 'now', $EM_DateTimeZone );
$time_format = !empty( $timeslot_options['time_format'] ) ? $timeslot_options['time_format'] : ( $EM_Event->get_option('dbem_time_format') ?: $EM_Event->get_option('time_format') );
/* translators: 1: a timezone such as Asia/Jakarta, 2: its offset from GMT such as GMT+07:00, 3: the time there now */
$timezone_label = sprintf( __( '%1$s - %2$s (%3$s)', 'events-manager' ), str_replace( '_', ' ', $EM_DateTimeZone->getName() ), 'GMT' . $now->format('P'), $now->i18n( $time_format ) );
$timezone_label = apply_filters( 'em_booking_timezone_label', $timezone_label, $EM_DateTimeZone, $now, $EM_Event, $time_format );
?>
<p class="em-timezone">
	<label for="recurrence-timezone-<?php echo esc_attr( $id ); ?>"><?php esc_html_e('Timezone', 'events-manager'); ?></label>
	<select id="recurrence-timezone-<?php echo esc_attr( $id ); ?>" name="recurrence_timezone" class="em-selectize recurrence_timezone iconified" data-icon="globe" data-label="<?php echo esc_attr( $timezone_label ); ?>">
		<?php echo wp_timezone_choice( $EM_DateTimeZone->getValue(), get_user_locale() ); ?>
	</select>
</p>
