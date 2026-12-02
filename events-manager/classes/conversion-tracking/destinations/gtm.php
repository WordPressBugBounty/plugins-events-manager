<?php
namespace EM\Conversion_Tracking\Destinations;

use EM\Conversion_Tracking\Destination;

/**
 * Google Tag Manager. Booking events are always pushed to the page's dataLayer, where a container's triggers pick them up, so this destination only adds a container to the site.
 */
class GTM extends Destination {

	public static $id = 'gtm';

	public static $group = 'tags';

	public static $consent = 'statistics';

	public static $detected = false;

	public static function get_name() {
		return __( 'Google Tag Manager', 'events-manager' );
	}

	public static function get_description() {
		return __( 'Booking events are always pushed to the page\'s dataLayer as GA4 ecommerce events, ready for the triggers of a Tag Manager container on the site. Turn this on to have Events Manager add your container.', 'events-manager' );
	}

	public static function get_tag_name() {
		return __( 'your Tag Manager container', 'events-manager' );
	}

	public static function get_fields() {
		return array(
			'container_id' => array(
				'label'       => __( 'Container ID', 'events-manager' ),
				'description' => __( 'Your Tag Manager container ID, such as GTM-ABC1234.', 'events-manager' ),
				'pattern'     => '/^GTM-[A-Z0-9]+$/',
				'case'        => 'upper',
				'placeholder' => 'GTM-ABC1234',
			),
		);
	}

	public static function get_tag() {
		$id = static::get_field( 'container_id' );
		return $id ? array( 'id' => $id ) : null;
	}
}
