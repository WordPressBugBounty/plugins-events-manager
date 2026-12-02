<?php
namespace EM\Builders\Bricks;

use EM\Builders\Units;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers one Bricks element per Events Manager builder unit. Bricks is a theme, so nothing is checked until init and only the hooks below run unless Bricks is the active or parent theme.
 */
class Loader {

	const CATEGORY = 'eventsmanager';

	const PREFIX = 'events-manager-';

	public static function init() {
		add_action( 'init', array( static::class, 'register_elements' ), 11 );
		add_filter( 'bricks/builder/i18n', array( static::class, 'i18n' ) );
		add_action( 'wp_enqueue_scripts', array( static::class, 'enqueue_builder' ), 20 );
	}

	/**
	 * @return bool
	 */
	public static function is_active() {
		return class_exists( '\Bricks\Elements' ) && class_exists( '\Bricks\Element' ) && get_template() === 'bricks';
	}

	/**
	 * True on the builder canvas and on the REST or AJAX calls that render a single element, where bricks_is_builder() alone is false because the URL carries no builder parameter.
	 *
	 * @return bool
	 */
	public static function is_builder() {
		return ( function_exists( 'bricks_is_builder' ) && bricks_is_builder() ) || ( function_exists( 'bricks_is_builder_call' ) && bricks_is_builder_call() );
	}

	/**
	 * @return bool
	 */
	public static function is_builder_canvas() {
		return function_exists( 'bricks_is_builder_iframe' ) && bricks_is_builder_iframe();
	}

	/**
	 * Element files by unit id. A unit with no file here gets no Bricks element, so add-ons that register their own unit can supply one through the filter.
	 *
	 * @return array Unit id => array( 'file' => path, 'class' => fully qualified class name ).
	 */
	public static function elements() {
		$elements = array();
		foreach ( array_keys( Units::get_all() ) as $id ) {
			$file = __DIR__ . '/elements/' . sanitize_file_name( $id ) . '.php';
			if ( file_exists( $file ) ) {
				$elements[ $id ] = array(
					'file'  => $file,
					'class' => __NAMESPACE__ . '\\' . str_replace( ' ', '_', ucwords( str_replace( '-', ' ', $id ) ) ) . '_Element',
				);
			}
		}
		return apply_filters( 'em_builders_bricks_elements', $elements );
	}

	public static function register_elements() {
		if ( ! static::is_active() ) {
			return;
		}
		foreach ( static::elements() as $id => $element ) {
			\Bricks\Elements::register_element( $element['file'], static::element_name( $id ), $element['class'] );
		}
	}

	/**
	 * @param string $id Unit id.
	 * @return string
	 */
	public static function element_name( $id ) {
		return static::PREFIX . $id;
	}

	/**
	 * Bricks shows a custom category's label only if it is supplied through this filter.
	 *
	 * @param array $i18n
	 * @return array
	 */
	public static function i18n( $i18n ) {
		$i18n[ static::CATEGORY ] = __( 'Events Manager', 'events-manager' );
		return $i18n;
	}

	/**
	 * EM's own enqueue can skip a page when the "limit JS/CSS" settings are on, which would leave an element unstyled on any page EM doesn't know about.
	 */
	public static function enqueue_assets() {
		if ( ! wp_script_is( 'events-manager', 'registered' ) ) {
			\EM\Scripts_and_Styles::enqueue_scripts( array( 'jquery' => 'jquery' ) );
		}
		if ( ! wp_style_is( 'events-manager', 'registered' ) ) {
			\EM\Scripts_and_Styles::enqueue_public_styles();
		}
	}

	/**
	 * Elements added in the builder after the canvas loaded can't enqueue anything themselves, so the canvas always carries EM's assets plus the script that sets up re-rendered elements.
	 */
	public static function enqueue_builder() {
		if ( ! static::is_active() || ! static::is_builder_canvas() ) {
			return;
		}
		static::enqueue_assets();
		wp_enqueue_script( 'em-builders-bricks', plugins_url( 'builder.js', __FILE__ ), array( 'jquery', 'events-manager' ), EM_VERSION, true );
	}
}
Loader::init();
