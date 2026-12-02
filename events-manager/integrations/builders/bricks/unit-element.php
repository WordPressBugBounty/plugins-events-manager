<?php
namespace EM\Builders\Bricks;

use EM\Builders\Units;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base for the per-unit element classes. Bricks builds an element from its class alone, so each unit needs its own small subclass that names the unit and Bricks element.
 */
abstract class Unit_Element extends \Bricks\Element {

	public $category = Loader::CATEGORY;

	public $name = '';

	public $icon = 'ti-calendar';

	public $css_selector = '';

	public $nestable = false;

	/**
	 * @var string Unit id, set by each subclass.
	 */
	protected $em_unit = '';

	/**
	 * Themify icon classes, which ship with Bricks.
	 *
	 * @var array
	 */
	public static $icons = array(
		'list'     => 'ti-list',
		'calendar' => 'ti-calendar',
		'location' => 'ti-location-pin',
		'cart'     => 'ti-shopping-cart',
	);

	public function __construct( $element = null ) {
		$unit = Units::get( $this->em_unit );
		if ( $unit && isset( static::$icons[ $unit['icon'] ] ) ) {
			$this->icon = static::$icons[ $unit['icon'] ];
		}
		parent::__construct( $element );
	}

	/**
	 * @return array
	 */
	protected function get_unit() {
		$unit = Units::get( $this->em_unit );
		return $unit ? $unit : array(
			'title'    => $this->em_unit,
			'keywords' => array(),
			'fields'   => array(),
		);
	}

	public function get_label() {
		return $this->get_unit()['title'];
	}

	public function get_keywords() {
		return array_merge( array( 'events manager' ), $this->get_unit()['keywords'] );
	}

	/**
	 * Settings are stored under prefixed keys so a field called 'title' or 'order' can't collide with one of Bricks' own settings.
	 *
	 * @param string $key Unit field key.
	 * @return string
	 */
	public static function control_key( $key ) {
		return 'em_' . $key;
	}

	public function set_control_groups() {
		$fields = $this->get_unit()['fields'];
		foreach ( Units::groups() as $group => $label ) {
			if ( wp_list_filter( $fields, array( 'group' => $group ) ) ) {
				$this->control_groups[ 'em_' . $group ] = array(
					'title' => $label,
					'tab'   => 'content',
				);
			}
		}
	}

	public function set_controls() {
		$fields = $this->get_unit()['fields'];
		foreach ( $fields as $key => $field ) {
			$this->controls[ static::control_key( $key ) ] = static::control_args( $field, $fields );
		}
	}

	/**
	 * Map a unit field to Bricks control args.
	 *
	 * @param array $field
	 * @param array $fields All fields of the unit, to resolve condition values.
	 * @return array
	 */
	public static function control_args( $field, $fields ) {
		$args = array(
			'tab'         => 'content',
			'group'       => 'em_' . $field['group'],
			'label'       => $field['label'],
			'pasteStyles' => false,
		);
		if ( $field['description'] !== '' ) {
			$args['description'] = $field['description'];
		}
		switch ( $field['type'] ) {
			case 'toggle':
				$args['type']    = 'checkbox';
				$args['default'] = Units::to_bool( $field['default'] );
				break;
			case 'number':
				$args['type']    = 'number';
				$args['step']    = 1;
				$args['default'] = $field['default'];
				foreach ( array( 'min', 'max' ) as $limit ) {
					if ( isset( $field[ $limit ] ) ) {
						$args[ $limit ] = $field[ $limit ];
					}
				}
				break;
			case 'select':
				$args['type']      = 'select';
				$args['options']   = isset( $field['options'] ) ? $field['options'] : array();
				$args['default']   = $field['default'];
				$args['clearable'] = false;
				break;
			case 'html':
				// Not the code control: it is limited to users with Bricks code execution rights and lints list header and footer formats, which open and close a wrapper across two fields, as errors.
				$args['type']       = 'textarea';
				$args['rows']       = 6;
				$args['spellcheck'] = false;
				$args['default']    = $field['default'];
				break;
			default:
				$args['type']    = 'text';
				$args['default'] = $field['default'];
		}
		if ( ! empty( $field['condition'] ) ) {
			$required = array();
			foreach ( $field['condition'] as $key => $value ) {
				$is_toggle = isset( $fields[ $key ] ) && $fields[ $key ]['type'] === 'toggle';
				if ( $is_toggle ) {
					$required[] = array( static::control_key( $key ), Units::to_bool( $value ) ? '!=' : '=', '' );
				} else {
					$required[] = array( static::control_key( $key ), '=', $value );
				}
			}
			$args['required'] = count( $required ) === 1 ? $required[0] : $required;
		}
		return $args;
	}

	/**
	 * Translate the prefixed Bricks settings back into unit settings. An unchecked checkbox is stored as an absent key, so toggles are always sent.
	 *
	 * @return array
	 */
	protected function get_unit_settings() {
		$settings = array();
		foreach ( $this->get_unit()['fields'] as $key => $field ) {
			$setting = static::control_key( $key );
			if ( $field['type'] === 'toggle' ) {
				$settings[ $key ] = ! empty( $this->settings[ $setting ] );
			} elseif ( isset( $this->settings[ $setting ] ) ) {
				$settings[ $key ] = $this->settings[ $setting ];
			}
		}
		return $settings;
	}

	public function enqueue_scripts() {
		Loader::enqueue_assets();
	}

	public function render() {
		// Lets builder.js tell a re-render from the markup already set up, even when Bricks keeps the same DOM node.
		if ( Loader::is_builder() ) {
			$this->set_attribute( '_root', 'data-em-render', wp_generate_password( 8, false ) );
		}
		echo "<div {$this->render_attributes( '_root' )}>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo Units::render( $this->em_unit, $this->get_unit_settings() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';
		Loader::enqueue_assets();
	}
}
