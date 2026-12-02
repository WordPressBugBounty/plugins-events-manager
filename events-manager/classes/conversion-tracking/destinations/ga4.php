<?php
namespace EM\Conversion_Tracking\Destinations;

use EM\Conversion_Tracking\Destination;

/**
 * Google Analytics 4, sent GA4's own ecommerce events through the Google tag (gtag.js).
 */
class GA4 extends Destination {

	public static $id = 'ga4';

	public static $group = 'analytics';

	public static $consent = 'statistics';

	public static function get_name() {
		return __( 'Google Analytics 4', 'events-manager' );
	}

	public static function get_description() {
		return __( 'Booking events are sent through the Google tag when the page has it, for example from Site Kit or your theme.', 'events-manager' );
	}

	public static function get_tag_name() {
		return __( 'the Google tag', 'events-manager' );
	}

	public static function get_fields() {
		return array(
			'measurement_id' => array(
				'label'       => __( 'Measurement ID', 'events-manager' ),
				'description' => __( 'Your GA4 measurement ID, such as G-ABC123XYZ. Only needed to add the Google tag to the site.', 'events-manager' ),
				'pattern'     => '/^G-[A-Z0-9]+$/',
				'case'        => 'upper',
				'placeholder' => 'G-ABC123XYZ',
			),
		);
	}

	public static function get_tag() {
		$id = static::get_field( 'measurement_id' );
		return $id ? array( 'id' => $id ) : null;
	}
}
