<?php
namespace EM\Conversion_Tracking\Destinations;

use EM\Conversion_Tracking\Destination;

/**
 * Fathom, sent each booking event, with a purchase's value in cents.
 */
class Fathom extends Destination {

	public static $id = 'fathom';

	public static $group = 'analytics';

	public static $consent = 'statistics';

	public static function get_name() {
		return 'Fathom';
	}

	public static function get_description() {
		return __( 'Booking events are sent to Fathom whenever the page loads its script, for example from the Fathom plugin. To have Events Manager load it, enter your site ID and add its tag.', 'events-manager' );
	}

	public static function get_tag_name() {
		return __( 'Fathom\'s script', 'events-manager' );
	}

	public static function get_fields() {
		return array(
			'site_id' => array(
				'label'       => __( 'Site ID', 'events-manager' ),
				'description' => __( 'Your site ID in Fathom, found in its embed code as data-site, such as ABCDEFGH.', 'events-manager' ),
				'pattern'     => '/^[A-Z0-9]+$/',
				'case'        => 'upper',
				'placeholder' => 'ABCDEFGH',
			),
		);
	}

	public static function get_tag() {
		$id = static::get_field( 'site_id' );
		return $id ? array( 'id' => $id ) : null;
	}
}
