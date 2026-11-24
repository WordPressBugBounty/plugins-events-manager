<?php
/**
 * The checkout header: the site's logo, icon or name, and the way back (a link), or a close control when the checkout is open over the page it came from. Below them, once there is a booking, its reference and status; the line is printed empty and hidden otherwise, for the checkout script to fill once a booking is made in the page.
 *
 * @var bool $overlay whether the checkout is open over the page it came from, which shows the close control instead of the way back
 * @var string $back_url where the way back and the close link go
 * @var string $back_text the way back's text, such as "Back to the event"
 * @var string $close 'link' to close by going to $back_url (an overlay framed by the page, which its script closes), or 'button' to close a dialog in the page, which the shell script announces with the em_checkout_close_requested event for the dialog's own script
 * @var string $reference the booking's reference, or empty
 * @var array $status the booking's status pill, 'label' and 'type' (paid, pending or cancelled), or empty
 */
$overlay   = !empty( $overlay );
$back_url  = $back_url ?? home_url( '/' );
$back_text = $back_text ?? '';
$close     = $close ?? 'link';
$reference = $reference ?? '';
$status    = $status ?? [];
$site_name = get_bloginfo( 'name' );
$logo_id   = (int) get_theme_mod( 'custom_logo' );
$logo_atts = [
	'class' => 'em-checkout-logo',
	'alt'   => $site_name,
];
?>
<header class="em-checkout-header">
	<div class="em-checkout-header-bar">
		<a class="em-checkout-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">
			<?php if ( $logo_id && wp_attachment_is_image( $logo_id ) ) : ?>
				<?php echo wp_get_attachment_image( $logo_id, 'medium', false, $logo_atts ); ?>
			<?php else : ?>
				<?php if ( get_site_icon_url() ) : ?>
					<img class="em-checkout-site-icon" src="<?php echo esc_url( get_site_icon_url( 64 ) ); ?>" alt="" width="32" height="32">
				<?php endif; ?>
				<span class="em-checkout-site-name"><?php echo esc_html( $site_name ); ?></span>
			<?php endif; ?>
		</a>
		<?php if ( $close === 'button' ) : ?>
			<button type="button" class="em-checkout-close" aria-label="<?php esc_attr_e( 'Close', 'events-manager' ); ?>" data-nostyle><span class="em-icon em-icon-close" aria-hidden="true"></span></button>
		<?php elseif ( $overlay ) : ?>
			<a class="em-checkout-close" href="<?php echo esc_url( $back_url ); ?>" aria-label="<?php esc_attr_e( 'Close', 'events-manager' ); ?>"><span class="em-icon em-icon-close" aria-hidden="true"></span></a>
		<?php elseif ( $back_text !== '' ) : ?>
			<a class="em-checkout-header-link" href="<?php echo esc_url( $back_url ); ?>"><?php echo esc_html( $back_text ); ?></a>
		<?php endif; ?>
	</div>
	<?php if ( $reference !== '' ) : ?>
		<p class="em-checkout-meta"><span class="em-checkout-reference"><?php echo esc_html( $reference ); ?></span><?php if ( !empty( $status['label'] ) ) : ?><span class="em-checkout-pill em-checkout-pill-<?php echo esc_attr( $status['type'] ); ?>"><?php echo esc_html( $status['label'] ); ?></span><?php endif; ?></p>
	<?php else : ?>
		<p class="em-checkout-meta" hidden></p>
	<?php endif; ?>
</header>
