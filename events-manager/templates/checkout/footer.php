<?php
/**
 * The checkout footer: links to the site's privacy policy and booking withdrawal page where they are set, see EM\Checkout::get_footer_links().
 *
 * @var EM_Event|null $EM_Event the event the checkout is for, if any
 * @var EM_Booking|null $EM_Booking the booking or booking intent the checkout is for, if any
 */
$EM_Event   = $EM_Event ?? null;
$EM_Booking = $EM_Booking ?? null;
$links      = \EM\Checkout::get_footer_links();
?>
<footer class="em-checkout-footer">
	<?php if ( $links ) : ?>
		<ul class="em-checkout-footer-links">
			<?php foreach ( $links as $link ) : ?>
				<li><a href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $link['label'] ); ?></a></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php do_action( 'em_checkout_footer_bottom', $EM_Event, $EM_Booking ); // do not delete ?>
</footer>
