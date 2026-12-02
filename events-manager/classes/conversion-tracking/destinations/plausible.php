<?php
namespace EM\Conversion_Tracking\Destinations;

use EM\Conversion_Tracking\Destination;

/**
 * Plausible, sent each booking event as a custom event with its details as properties, and a purchase's revenue.
 */
class Plausible extends Destination {

	public static $id = 'plausible';

	public static $group = 'analytics';

	public static $consent = 'statistics';

	public static function get_name() {
		return 'Plausible';
	}

	public static function get_description() {
		return __( 'Booking events are sent to Plausible whenever the page loads its script, for example from the Plausible plugin. To have Events Manager load it, enter your script URL and add its tag. Create a goal in Plausible for each event you want reported, such as purchase.', 'events-manager' );
	}

	public static function get_tag_name() {
		return __( 'Plausible\'s script', 'events-manager' );
	}

	public static function get_fields() {
		return array(
			'script_url' => array(
				'label'       => __( 'Script URL', 'events-manager' ),
				'description' => __( 'The script address in your site\'s installation instructions in Plausible, such as https://plausible.io/js/pa-AbC123.js.', 'events-manager' ),
				'type'        => 'url',
				'pattern'     => '#^https?://\S+\.js(\?\S*)?$#i',
				'placeholder' => 'https://plausible.io/js/pa-AbC123.js',
			),
		);
	}

	public static function get_tag() {
		$src = static::get_field( 'script_url' );
		return $src ? array( 'src' => $src ) : null;
	}
}
