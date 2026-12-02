<?php
namespace EM\Conversion_Tracking\Destinations;

use EM\Conversion_Tracking\Destination;

/**
 * The Meta Pixel, which counts for Facebook and Instagram ads, sent Meta's standard events with the event ID a server copy of the same event shares.
 */
class Meta_Pixel extends Destination {

	public static $id = 'meta';

	public static $group = 'ads';

	public static $consent = 'marketing';

	public static function get_name() {
		return __( 'Meta Pixel', 'events-manager' );
	}

	public static function get_description() {
		return __( 'Booking events are sent to the Meta Pixel as Meta\'s standard events (ViewContent, InitiateCheckout, AddPaymentInfo, Purchase and Lead) when the page has it, for example from a Pixel plugin. Counts for Facebook and Instagram ads.', 'events-manager' );
	}

	public static function get_tag_name() {
		return __( 'the Meta Pixel', 'events-manager' );
	}

	public static function get_fields() {
		return array(
			'pixel_id' => array(
				'label'       => __( 'Pixel ID', 'events-manager' ),
				'description' => __( 'Your Meta Pixel ID, which is a number. Only needed to add the Pixel to the site.', 'events-manager' ),
				'pattern'     => '/^[0-9]+$/',
				'placeholder' => '1234567890',
			),
		);
	}

	public static function get_tag() {
		$id = static::get_field( 'pixel_id' );
		return $id ? array( 'id' => $id ) : null;
	}
}
