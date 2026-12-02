<?php
namespace EM\Builders\Bricks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

include_once dirname( __DIR__ ) . '/unit-element.php';

class Locations_Element extends Unit_Element {

	public $name = 'events-manager-locations';

	protected $em_unit = 'locations';
}
