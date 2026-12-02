<?php
namespace EM\Conversion_Tracking;

/**
 * A place bookings are reported to, such as an analytics or advertising platform: its row in the Conversion Tracking settings, its saved settings in dbem_conversion_tracking_destinations under its id, and what the tracking script gets to send it events and add its tag, through the adapter of the same id in includes/js/conversion-tracking.js.
 *
 * Destinations are registered by id with the em_conversion_tracking_destinations filter, see \EM\Conversion_Tracking::get_destinations().
 */
abstract class Destination {

	/**
	 * Its id: the key of its settings and of its adapter in the tracking script.
	 * @var string
	 */
	public static $id = '';

	/**
	 * The group it is listed under in the settings: tags, analytics or ads.
	 * @var string
	 */
	public static $group = 'analytics';

	/**
	 * The consent category its tag waits for with a WP Consent API plugin: statistics or marketing.
	 * @var string
	 */
	public static $consent = 'statistics';

	/**
	 * Whether it is sent events through a tag the page already has, such as one Site Kit, a Pixel plugin or the theme adds. Such a destination is on until it is turned off, since it sends nothing on a page without its tag.
	 * @var bool
	 */
	public static $detected = true;

	/**
	 * Its name as the settings show it.
	 * @return string
	 */
	abstract public static function get_name();

	/**
	 * What it is sent and how, under its name in the settings.
	 * @return string
	 */
	public static function get_description() {
		return '';
	}

	/**
	 * What its tag is called in the settings, such as "the Google tag".
	 * @return string
	 */
	public static function get_tag_name() {
		return static::get_name();
	}

	/**
	 * Its settings fields, by key, each with 'label' and 'description', and optionally 'pattern' (a regular expression a value must match to be used), 'case' (upper or lower), 'type' (text or url), 'placeholder' and 'default' (used while the field is empty). The keys enabled and add_tag are taken.
	 * @return array[]
	 */
	public static function get_fields() {
		return array();
	}

	/**
	 * Whether Events Manager can add its tag to the site.
	 * @return bool
	 */
	public static function can_add_tag() {
		return true;
	}

	/**
	 * What its tag needs from its fields to be added by the tracking script's adapter, or null while they do not allow it.
	 * @return array|null
	 */
	public static function get_tag() {
		return null;
	}

	/**
	 * Its saved settings: enabled, add_tag and its fields.
	 * @return array
	 */
	public static function get_settings() {
		$settings = em_get_option( 'dbem_conversion_tracking_destinations' );
		return is_array( $settings ) && isset( $settings[ static::$id ] ) && is_array( $settings[ static::$id ] ) ? $settings[ static::$id ] : array();
	}

	/**
	 * Whether bookings are reported to it: as saved, or until its settings are saved, whether it is sent events through a tag the page already has (see $detected).
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = static::get_settings();
		return isset( $settings['enabled'] ) ? ! empty( $settings['enabled'] ) : static::$detected;
	}

	/**
	 * A field's saved value, or its default, when it is valid, otherwise an empty string.
	 * @param string $key
	 * @return string
	 */
	public static function get_field( $key ) {
		$fields = static::get_fields();
		if ( empty( $fields[ $key ] ) ) {
			return '';
		}
		$settings = static::get_settings();
		$value    = isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? static::clean_value( $settings[ $key ], $fields[ $key ] ) : '';
		if ( $value === '' && ! empty( $fields[ $key ]['default'] ) ) {
			$value = $fields[ $key ]['default'];
		}
		return static::is_valid( $value, $fields[ $key ] ) ? $value : '';
	}

	/**
	 * Whether its tag is to be added to the site: asked for, and its fields allow it.
	 * @return bool
	 */
	public static function adds_tag() {
		$settings = static::get_settings();
		return static::can_add_tag() && ! empty( $settings['add_tag'] ) && static::get_tag() !== null;
	}

	/**
	 * What the tracking script gets for it while it is enabled, as EM_Conversion_Tracking.destinations[id]: the consent category its tag waits for, and the tag to add when it is to be added.
	 * @return array
	 */
	public static function get_script_vars() {
		$vars = array( 'consent' => static::$consent );
		if ( static::adds_tag() ) {
			$vars['tag'] = static::get_tag();
		}
		return $vars;
	}

	/**
	 * Its settings as saved from the settings form: enabled and add_tag as 0 or 1, and each of its fields trimmed, in the case it asks for. Anything else is dropped.
	 * @param array $raw
	 * @return array
	 */
	public static function sanitize( $raw ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$clean = array(
			'enabled' => empty( $raw['enabled'] ) ? 0 : 1,
			'add_tag' => empty( $raw['add_tag'] ) || ! static::can_add_tag() ? 0 : 1,
		);
		foreach ( static::get_fields() as $key => $field ) {
			$clean[ $key ] = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? static::clean_value( sanitize_text_field( (string) $raw[ $key ] ), $field ) : '';
		}
		return $clean;
	}

	protected static function clean_value( $value, $field ) {
		$value = trim( (string) $value );
		if ( ! empty( $field['case'] ) ) {
			$value = $field['case'] === 'upper' ? strtoupper( $value ) : strtolower( $value );
		}
		if ( ! empty( $field['type'] ) && $field['type'] === 'url' && $value !== '' ) {
			$value = esc_url_raw( $value, array( 'https', 'http' ) );
		}
		return $value;
	}

	protected static function is_valid( $value, $field ) {
		return $value !== '' && ( empty( $field['pattern'] ) || preg_match( $field['pattern'], $value ) );
	}

	/**
	 * Prints its rows in the Conversion Tracking settings: a switch that turns it on and shows its fields, then its fields, whether to add its tag, and the rows add-ons print for it on em_conversion_tracking_destination_fields.
	 */
	public static function output_settings() {
		$id       = static::$id;
		$settings = static::get_settings();
		$enabled  = static::is_enabled();
		$name     = 'dbem_conversion_tracking_destinations[' . $id . ']';
		$rows     = 'em-conversion-tracking-' . $id . '-options';
		$class    = $rows . ( $enabled ? '' : ' hidden' );
		?>
		<tr valign="top" class="em-conversion-tracking-destination" id="em-conversion-tracking-<?php echo esc_attr( $id ); ?>" data-group="<?php echo esc_attr( static::$group ); ?>">
			<th scope="row"><?php echo esc_html( static::get_name() ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" class="em-trigger" data-trigger=".<?php echo esc_attr( $rows ); ?>" <?php checked( $enabled ); ?>>
					<?php echo esc_html( sprintf( __( 'Send booking events to %s', 'events-manager' ), static::get_name() ) ); ?>
				</label>
				<?php if ( static::get_description() ) : ?>
					<br><em><?php echo esc_html( static::get_description() ); ?></em>
				<?php endif; ?>
			</td>
		</tr>
		<?php foreach ( static::get_fields() as $key => $field ) : ?>
			<?php
			$value    = isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
			$field_id = 'em-conversion-tracking-' . $id . '-' . $key;
			?>
			<tr valign="top" class="<?php echo esc_attr( $class ); ?>">
				<th scope="row"><label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
				<td>
					<input type="text" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $value ); ?>" size="45" <?php if ( ! empty( $field['placeholder'] ) ) echo 'placeholder="' . esc_attr( $field['placeholder'] ) . '"'; ?>>
					<?php if ( ! empty( $field['description'] ) ) : ?>
						<br><em><?php echo esc_html( $field['description'] ); ?></em>
					<?php endif; ?>
					<?php if ( trim( $value ) !== '' && static::get_field( $key ) === '' ) : ?>
						<br><strong class="em-conversion-tracking-invalid"><?php esc_html_e( 'This is not in the format shown, so it is not used.', 'events-manager' ); ?></strong>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		<?php if ( static::can_add_tag() ) : ?>
			<?php $add_tag = ! empty( $settings['add_tag'] ); ?>
			<tr valign="top" class="<?php echo esc_attr( $class ); ?>">
				<th scope="row"><?php esc_html_e( 'Add its tag to the site?', 'events-manager' ); ?></th>
				<td>
					<?php esc_html_e( 'Yes', 'events-manager' ); ?> <input name="<?php echo esc_attr( $name ); ?>[add_tag]" type="radio" value="1" <?php checked( $add_tag ); ?>>&nbsp;&nbsp;&nbsp;
					<?php esc_html_e( 'No', 'events-manager' ); ?> <input name="<?php echo esc_attr( $name ); ?>[add_tag]" type="radio" value="0" <?php checked( ! $add_tag ); ?>>
					<br><em><?php echo esc_html( sprintf( __( 'If enabled, %1$s is added to every page for the details above, unless the page already has it. Leave this off if a plugin or your theme already adds it, or visits are counted twice. With a consent plugin that supports the WP Consent API, it waits for consent to %2$s.', 'events-manager' ), static::get_tag_name(), static::$consent === 'marketing' ? __( 'marketing', 'events-manager' ) : __( 'statistics', 'events-manager' ) ) ); ?></em>
				</td>
			</tr>
		<?php endif; ?>
		<?php
		/**
		 * Prints further rows for a destination in the Conversion Tracking settings, after its own, such as the Conversion Tracking add-on's server fields. Give each row the class passed so it shows only while the destination is on.
		 * @param string $id the destination's id
		 * @param string $class the destination's class
		 * @param string $row_class the class its rows have
		 */
		do_action( 'em_conversion_tracking_destination_fields', $id, static::class, $class );
	}
}
