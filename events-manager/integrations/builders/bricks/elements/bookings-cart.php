<?php
namespace EM\Builders\Bricks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

include_once dirname( __DIR__ ) . '/unit-element.php';

class Bookings_Cart_Element extends Unit_Element {

	public $name = 'events-manager-bookings-cart';

	protected $em_unit = 'bookings-cart';
}
