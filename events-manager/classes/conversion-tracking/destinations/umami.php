<?php
namespace EM\Conversion_Tracking\Destinations;

use EM\Conversion_Tracking\Destination;

/**
 * Umami, sent each booking event with its value and currency, and a purchase's revenue for Umami's revenue report.
 */
class Umami extends Destination {

	public static $id = 'umami';

	public static $group = 'analytics';

	public static $consent = 'statistics';

	public static function get_name() {
		return 'Umami';
	}

	public static function get_description() {
		return __( 'Booking events are sent to Umami whenever the page loads its script, for example from an Umami plugin. To have Events Manager load it, enter your website ID and add its tag.', 'events-manager' );
	}

	public static function get_tag_name() {
		return __( 'Umami\'s script', 'events-manager' );
	}

	public static function get_fields() {
		return array(
			'website_id' => array(
				'label'       => __( 'Website ID', 'events-manager' ),
				'description' => __( 'Your website\'s ID in Umami, found in its tracking code as data-website-id.', 'events-manager' ),
				'pattern'     => '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
				'case'        => 'lower',
				'placeholder' => '00000000-0000-0000-0000-000000000000',
			),
			'script_url' => array(
				'label'       => __( 'Script URL', 'events-manager' ),
				'description' => __( 'Where your Umami script is loaded from. Leave it empty for Umami Cloud, or enter your own server\'s script URL.', 'events-manager' ),
				'type'        => 'url',
				'pattern'     => '#^https?://\S+$#i',
				'default'     => 'https://cloud.umami.is/script.js',
				'placeholder' => 'https://cloud.umami.is/script.js',
			),
		);
	}

	public static function get_tag() {
		$id = static::get_field( 'website_id' );
		return $id ? array( 'id' => $id, 'src' => static::get_field( 'script_url' ) ) : null;
	}
}
