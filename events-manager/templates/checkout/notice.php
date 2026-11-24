<?php
/**
 * A checkout banner, such as why an event cannot be booked.
 *
 * @var string $type info, success, warning or error
 * @var string $title
 * @var string $message plain text
 * @var string $html trusted HTML, such as what a status action printed
 * @var bool $panel a larger banner that takes focus
 * @var array[] $actions links, each with 'label', 'url' and optionally 'class' (em-checkout-notice-action-primary for the main one) and 'target' (_self for a link that reloads the checkout where it is, inside an overlay too), and 'html' for its own markup printed in place of the link
 */
$type    = !empty( $type ) ? $type : 'info';
$panel   = !empty( $panel );
$actions = $actions ?? [];
$classes = [ 'em-checkout-notice', 'em-checkout-notice-' . $type ];
if ( $panel ) {
	$classes[] = 'em-checkout-notice-panel';
}
?>
<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" role="<?php echo $type === 'error' || $type === 'warning' ? 'alert' : 'status'; ?>"<?php echo $panel ? ' tabindex="-1"' : ''; ?>>
	<?php if ( !empty( $title ) ) : ?>
		<p class="em-checkout-notice-title"><?php echo esc_html( $title ); ?></p>
	<?php endif; ?>
	<?php if ( !empty( $message ) ) : ?>
		<p class="em-checkout-notice-message"><?php echo esc_html( $message ); ?></p>
	<?php endif; ?>
	<?php if ( !empty( $html ) ) : ?>
		<div class="em-checkout-notice-message"><?php echo $html; ?></div>
	<?php endif; ?>
	<?php if ( $actions ) : ?>
		<div class="em-checkout-notice-actions">
			<?php foreach ( $actions as $action ) : ?>
				<?php if ( !empty( $action['html'] ) ) : ?>
					<span class="<?php echo esc_attr( trim( 'em-checkout-notice-action-html ' . ( $action['class'] ?? '' ) ) ); ?>"><?php echo $action['html']; ?></span>
				<?php else : ?>
					<a class="<?php echo esc_attr( trim( 'em-checkout-notice-action ' . ( $action['class'] ?? '' ) ) ); ?>" href="<?php echo esc_url( $action['url'] ); ?>"<?php echo !empty( $action['target'] ) ? ' target="' . esc_attr( $action['target'] ) . '"' : ''; ?>><?php echo esc_html( $action['label'] ); ?></a>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
