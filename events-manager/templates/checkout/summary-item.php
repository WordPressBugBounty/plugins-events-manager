<?php
/**
 * One item in a checkout's summary rail: its image (or a calendar icon) with the number of places on it, its name and the lines under it, and for an item paid in parts, a line for each part. The booking checkout's rail and a placed booking's (checkout/booking-summary.php) print their items with it.
 *
 * @var string $name
 * @var string[] $meta lines of HTML under the name
 * @var string $image a URL, or empty for the icon
 * @var int $count the places on the image
 * @var string $count_label the places said in words, for the badge's accessible name
 * @var bool $badge whether the places show on the image, by default when there are any; the booking checkout's rail always prints it, hidden at none, for its script to fill as places are chosen
 * @var array[] $lines the parts of the price, each with 'name' (HTML), 'quantity' (0 to leave it out) and a formatted 'price'
 */
$meta        = $meta ?? [];
$image       = $image ?? '';
$count       = (int) ( $count ?? 0 );
$count_label = $count_label ?? '';
$badge       = $badge ?? $count > 0;
$lines       = $lines ?? [];
?>
<div class="em-checkout-item">
	<div class="em-checkout-item-head">
		<div class="em-checkout-thumb">
			<?php if ( $image ) : ?>
				<img src="<?php echo esc_url( $image ); ?>" alt="" width="64" height="64">
			<?php else : ?>
				<span class="em-icon em-icon-calendar-empty" aria-hidden="true"></span>
			<?php endif; ?>
			<?php if ( $badge ) : ?>
				<?php /* translators: %d is a number of places */ ?>
				<span class="em-checkout-thumb-badge" data-one="<?php echo esc_attr( _n( '%d place', '%d places', 1, 'events-manager' ) ); ?>" data-other="<?php echo esc_attr( _n( '%d place', '%d places', 2, 'events-manager' ) ); ?>" aria-label="<?php echo esc_attr( $count_label ); ?>"<?php echo $count > 0 ? '' : ' hidden'; ?>><?php echo esc_html( $count ); ?></span>
			<?php endif; ?>
		</div>
		<div class="em-checkout-item-info">
			<p class="em-checkout-item-name"><?php echo esc_html( $name ?? '' ); ?></p>
			<?php foreach ( $meta as $line ) : ?>
				<p class="em-checkout-item-meta"><?php echo wp_kses_post( $line ); ?></p>
			<?php endforeach; ?>
		</div>
	</div>
	<?php if ( $lines ) : ?>
		<ul class="em-checkout-tickets">
			<?php foreach ( $lines as $line ) : ?>
				<li class="em-checkout-ticket">
					<span class="em-checkout-ticket-name"><?php echo wp_kses_post( $line['name'] ); ?><?php if ( !empty( $line['quantity'] ) ) : ?> <span class="em-checkout-ticket-qty">&times; <?php echo esc_html( $line['quantity'] ); ?></span><?php endif; ?></span>
					<span class="em-checkout-ticket-price"><?php echo esc_html( $line['price'] ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
