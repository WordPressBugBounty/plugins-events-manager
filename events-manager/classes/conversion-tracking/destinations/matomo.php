<?php
namespace EM\Conversion_Tracking\Destinations;

use EM\Conversion_Tracking\Destination;

/**
 * Matomo, sent a purchase as an ecommerce order, which Matomo counts once per order ID, and the other booking events as events in a Bookings category.
 */
class Matomo extends Destination {

	public static $id = 'matomo';

	public static $group = 'analytics';

	public static $consent = 'statistics';

	public static function get_name() {
		return 'Matomo';
	}

	public static function get_description() {
		return __( 'Booking events are sent to Matomo whenever the page loads its tracking code, for example from a Matomo plugin. Purchases are ecommerce orders, so turn on ecommerce for the site in Matomo. To have Events Manager load it, enter your Matomo address and site ID and add its tag.', 'events-manager' );
	}

	public static function get_tag_name() {
		return __( 'Matomo\'s tracking code', 'events-manager' );
	}

	public static function get_fields() {
		return array(
			'url'     => array(
				'label'       => __( 'Matomo URL', 'events-manager' ),
				'description' => __( 'The address of your Matomo, such as https://example.matomo.cloud/ or your own server\'s.', 'events-manager' ),
				'type'        => 'url',
				'pattern'     => '#^https?://\S+$#i',
				'placeholder' => 'https://example.matomo.cloud/',
			),
			'site_id' => array(
				'label'       => __( 'Site ID', 'events-manager' ),
				'description' => __( 'The ID Matomo gives this website, which is a number.', 'events-manager' ),
				'pattern'     => '/^[0-9]+$/',
				'placeholder' => '1',
			),
		);
	}

	public static function get_tag() {
		$url     = static::get_field( 'url' );
		$site_id = static::get_field( 'site_id' );
		return $url && $site_id ? array( 'url' => trailingslashit( $url ), 'site_id' => $site_id ) : null;
	}
}
