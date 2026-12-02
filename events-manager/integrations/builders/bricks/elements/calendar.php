<?php
namespace EM\Builders\Bricks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

include_once dirname( __DIR__ ) . '/unit-element.php';

class Calendar_Element extends Unit_Element {

	public $name = 'events-manager-calendar';

	protected $em_unit = 'calendar';
}
