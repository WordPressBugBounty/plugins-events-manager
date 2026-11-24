<?php
/**
 * The button that shows and hides the summary rail on a phone, with the amount beside it, printed as a direct child of the shell's root. The shell's script sets it up for whatever its aria-controls names; it is hidden on wide screens, where the rail is always shown.
 *
 * @var string $controls the id of the element holding the summary
 * @var string $amount the amount shown beside the button, such as the total
 * @var string $show_text the button's text while the summary is hidden, "Show booking summary" unless a flow summarizes something else
 * @var string $hide_text the button's text while the summary is shown
 */
$show_text = $show_text ?? __( 'Show booking summary', 'events-manager' );
$hide_text = $hide_text ?? __( 'Hide booking summary', 'events-manager' );
?>
<button type="button" class="em-checkout-summary-toggle" aria-expanded="false" aria-controls="<?php echo esc_attr( $controls ); ?>" data-nostyle>
	<span class="em-checkout-summary-toggle-label">
		<span class="em-checkout-summary-toggle-show"><?php echo esc_html( $show_text ); ?></span>
		<span class="em-checkout-summary-toggle-hide"><?php echo esc_html( $hide_text ); ?></span>
		<span class="em-icon em-icon-chevron-down" aria-hidden="true"></span>
	</span>
	<span class="em-checkout-summary-toggle-amount"><?php echo esc_html( $amount ?? '' ); ?></span>
</button>
