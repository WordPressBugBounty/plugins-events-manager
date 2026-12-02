<?php
namespace EM\Builders\Bricks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

include_once dirname( __DIR__ ) . '/unit-element.php';

class Events_Element extends Unit_Element {

	public $name = 'events-manager-events';

	protected $em_unit = 'events';
}
