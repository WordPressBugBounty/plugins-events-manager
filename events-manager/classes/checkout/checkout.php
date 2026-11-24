<?php
namespace EM;

/**
 * The checkout shell: a standalone document (its own page, or framed in an overlay over the page it came from) holding a header with the way back or a close button, a main column beside a summary rail (behind a toggle on a phone), notices and a footer, with one stylesheet and one script. Flows put their content in it through templates and hooks; the booking checkout (Booking_Checkout) is one such flow.
 *
 * The shell's parts are templates in templates/checkout/ and its document is templates/templates/checkout.php. A flow serves the document with send_headers() and output_document() from template_redirect, or prints the parts itself anywhere else, such as in a dialog on a page.
 */
class Checkout {

	/**
	 * The document's title while output_document() serves it, see get_document_title().
	 * @var string
	 */
	protected static $title = '';

	/**
	 * Query argument on a document the shell serves that says it is framed in an overlay over the page it came from, for every flow, see is_overlay().
	 * @var string
	 */
	public static $overlay_var = 'em_checkout_overlay';

	public static function init() {
		add_action( 'wp_enqueue_scripts', [ static::class, 'register_assets' ], 5 );
		add_filter( 'em_enqueue_assets', [ static::class, 'em_enqueue_assets' ] );
		add_filter( 'em_wp_localize_script', [ static::class, 'em_wp_localize_script' ] );
	}

	/**
	 * Adds the shell's stylesheet and script to EM's lazy asset loader (EM.assets), so they load on any front-end page where a shell root or anything in get_asset_selectors() is printed. The script is set up from the loader's em_checkout_js_loaded event.
	 * @param array $assets
	 * @return array
	 */
	public static function em_enqueue_assets( $assets ) {
		$assets[ implode( ', ', static::get_asset_selectors() ) ] = [
			'js'  => [
				'events-manager-checkout' => [
					'url'   => EM_DIR_URI . 'includes/js/events-manager-checkout' . \EM_Scripts_and_Styles::get_minified_extension_js() . '.js?v=' . EM_VERSION,
					'event' => 'em_checkout_js_loaded',
				],
			],
			'css' => [
				'events-manager-checkout' => EM_DIR_URI . 'includes/css/events-manager-checkout' . \EM_Scripts_and_Styles::get_minified_extension_css() . '.css?v=' . EM_VERSION,
			],
		];
		return $assets;
	}

	/**
	 * The selectors that load the shell's stylesheet and script on a page: a shell root, and whatever a flow adds, such as a button that opens the shell in its overlay.
	 * @return string[]
	 */
	public static function get_asset_selectors() {
		return apply_filters( 'em_checkout_get_asset_selectors', [ '.em-checkout' ] );
	}

	/**
	 * The shell script's strings and settings, as EM.checkout.
	 * @param array $em_localized_js
	 * @return array
	 */
	public static function em_wp_localize_script( $em_localized_js ) {
		$em_localized_js['checkout'] = [
			'overlayVar' => static::$overlay_var,
			'close'      => __( 'Close', 'events-manager' ),
			'loading'    => __( 'Loading', 'events-manager' ),
		];
		return $em_localized_js;
	}

	/**
	 * Registers the shell's stylesheet and script, minified unless EM serves unminified files, so the standalone document can enqueue them by handle.
	 */
	public static function register_assets() {
		$js_min  = \EM_Scripts_and_Styles::get_minified_extension_js();
		$css_min = \EM_Scripts_and_Styles::get_minified_extension_css();
		wp_register_style( 'events-manager-checkout', plugins_url( 'includes/css/events-manager-checkout' . $css_min . '.css', EM_FILE ), [], EM_VERSION );
		wp_register_script( 'events-manager-checkout', plugins_url( 'includes/js/events-manager-checkout' . $js_min . '.js', EM_FILE ), [], EM_VERSION, true );
	}

	/**
	 * Enqueues the shell's stylesheet and script, for the standalone document, where they load with it rather than through the lazy loader.
	 */
	public static function enqueue_assets() {
		if ( !wp_style_is( 'events-manager-checkout', 'registered' ) ) {
			static::register_assets();
		}
		wp_enqueue_style( 'events-manager-checkout' );
		wp_enqueue_script( 'events-manager-checkout' );
		static::add_loaded_event( 'events-manager-checkout', 'em_checkout_js_loaded' );
	}

	/**
	 * Fires a script's loaded event right after an enqueued script, as the lazy loader fires it for a script it loads, which skips one already on the page.
	 * @param string $handle
	 * @param string $event
	 */
	public static function add_loaded_event( $handle, $event ) {
		$after = (array) wp_scripts()->get_data( $handle, 'after' );
		$code  = "document.dispatchEvent( new CustomEvent( '" . esc_js( $event ) . "', { detail: { container: document } } ) );";
		if ( !in_array( $code, $after, true ) ) {
			wp_add_inline_script( $handle, $code );
		}
	}

	/**
	 * Whether the document requested is framed in an overlay over the page it came from, see $overlay_var.
	 * @return bool
	 */
	public static function is_overlay() {
		return !empty( $_GET[ static::$overlay_var ] );
	}

	/**
	 * Keeps the admin bar off a document the shell serves. WordPress sets the bar up at template_redirect priority 0, before the document renders, so a flow calls this on the wp action once it knows the request is its own.
	 */
	public static function hide_admin_bar() {
		add_filter( 'show_admin_bar', '__return_false' );
	}

	/**
	 * The headers a document the shell serves is sent with besides WordPress's no-cache headers: no indexing, and framed only by the site itself (an overlay on one of its pages).
	 * @param string[] $headers headers the flow adds, such as a referrer policy
	 * @return string[]
	 */
	public static function get_document_headers( $headers = [] ) {
		$headers = array_merge( [
			'X-Robots-Tag: noindex, nofollow',
			'X-Frame-Options: SAMEORIGIN',
			"Content-Security-Policy: frame-ancestors 'self'",
		], $headers );
		return apply_filters( 'em_checkout_get_document_headers', $headers );
	}

	/**
	 * Sends the document's headers and keeps page caches from storing it.
	 * @param string[] $headers see get_document_headers()
	 */
	public static function send_headers( $headers ) {
		nocache_headers();
		foreach ( $headers as $header ) {
			header( $header );
		}
		if ( !defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	}

	/**
	 * Prints the standalone document (templates/templates/checkout.php) with a flow's template in its body.
	 * @param array $args 'title' of the document, 'overlay' when framed over the page it came from, 'template' the flow's template and 'template_args' the variables it receives
	 */
	public static function output_document( $args ) {
		$args = array_merge( [
			'title'         => '',
			'overlay'       => false,
			'template'      => '',
			'template_args' => [],
		], $args );
		static::prepare_document( $args['title'] );
		em_locate_template( 'templates/checkout.php', true, $args );
	}

	/**
	 * Sets the document up: EM's styles and scripts and the shell's, no theme styles, no admin bar, a title and no indexing.
	 * @param string $title
	 */
	public static function prepare_document( $title = '' ) {
		static::$title = $title;
		static::hide_admin_bar();
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		add_filter( 'pre_get_document_title', [ static::class, 'get_document_title' ] );
		add_action( 'wp_print_styles', [ static::class, 'dequeue_theme_styles' ], 1 );
		add_action( 'wp_enqueue_scripts', [ static::class, 'enqueue_document_assets' ], 100 );
		do_action( 'em_checkout_prepare_document', $title );
	}

	/**
	 * The document's title followed by the site's name, on pre_get_document_title.
	 * @param string $title
	 * @return string
	 */
	public static function get_document_title( $title = '' ) {
		if ( static::$title !== '' ) {
			$title = static::$title . ' - ' . get_bloginfo( 'name' );
		}
		return $title;
	}

	/**
	 * EM's public styles and scripts and the shell's own, which the document needs whatever the page around it would have loaded.
	 */
	public static function enqueue_document_assets() {
		\EM_Scripts_and_Styles::enqueue_public_styles();
		\EM_Scripts_and_Styles::enqueue_scripts( [ 'jquery' ] );
		static::enqueue_assets();
	}

	/**
	 * Removes the theme's stylesheets from the document, so the theme cannot restyle it. Filter em_checkout_dequeue_theme_styles to keep them.
	 */
	public static function dequeue_theme_styles() {
		if ( !apply_filters( 'em_checkout_dequeue_theme_styles', true ) ) {
			return;
		}
		$wp_styles = wp_styles();
		$roots     = array_unique( [ get_theme_root_uri(), get_stylesheet_directory_uri(), get_template_directory_uri() ] );
		foreach ( $wp_styles->queue as $handle ) {
			$src = isset( $wp_styles->registered[ $handle ] ) ? (string) $wp_styles->registered[ $handle ]->src : '';
			foreach ( $roots as $root ) {
				if ( $root && $src && strpos( set_url_scheme( $src ), set_url_scheme( $root ) ) === 0 ) {
					wp_dequeue_style( $handle );
					break;
				}
			}
		}
	}

	/* ------------------------------------------------------------------------------------------------------------------
	* A placed booking, as every flow that shows one shows it
	* ------------------------------------------------------------------------------------------------------------------ */

	/**
	 * The reference of a placed booking in the header.
	 * @param EM_Booking $EM_Booking
	 * @return string
	 */
	public static function get_booking_reference( $EM_Booking ) {
		/* translators: %d is a booking number */
		return apply_filters( 'em_checkout_get_booking_reference', sprintf( __( 'Booking #%d', 'events-manager' ), $EM_Booking->booking_id ), $EM_Booking );
	}

	/**
	 * The status pill of a placed booking in the header: confirmed, cancelled or rejected, paid, partly paid or awaiting payment, or otherwise its status.
	 * @param EM_Booking $EM_Booking
	 * @return array 'label' and 'type' (paid, pending or cancelled)
	 */
	public static function get_booking_status( $EM_Booking ) {
		$status = (int) $EM_Booking->booking_status;
		$price  = (float) $EM_Booking->get_price();
		$paid   = (float) $EM_Booking->get_total_paid();
		if ( $status === 1 ) {
			$pill = [ 'label' => __( 'Confirmed', 'events-manager' ), 'type' => 'paid' ];
		} elseif ( in_array( $status, [ 2, 3 ], true ) ) {
			$pill = [ 'label' => $EM_Booking->get_status(), 'type' => 'cancelled' ];
		} elseif ( $price > 0 && $paid >= $price ) {
			$pill = [ 'label' => __( 'Paid', 'events-manager' ), 'type' => 'paid' ];
		} elseif ( $price > 0 && $paid > 0 ) {
			$pill = [ 'label' => __( 'Partially paid', 'events-manager' ), 'type' => 'pending' ];
		} elseif ( $price > 0 && in_array( $status, [ 4, 5 ], true ) ) {
			$pill = [ 'label' => __( 'Awaiting payment', 'events-manager' ), 'type' => 'pending' ];
		} else {
			$pill = [ 'label' => $EM_Booking->get_status(), 'type' => 'pending' ];
		}
		return apply_filters( 'em_checkout_get_booking_status', $pill, $EM_Booking );
	}

	/**
	 * The booking form's summary (forms/bookingform/summary.php) of a placed booking with what it has paid and what is still due, for a summary rail, see templates/checkout/booking-summary.php. A booking without places, such as a posting order, has no booking form summary, so this is empty.
	 * @param EM_Booking $EM_Booking
	 * @return string
	 */
	public static function get_booking_summary_html( $EM_Booking ) {
		if ( $EM_Booking->get_spaces() < 1 ) {
			return '';
		}
		$balance = !has_action( 'em_booking_form_summary_after_total', [ static::class, 'summary_balance' ] );
		if ( $balance ) {
			add_action( 'em_booking_form_summary_after_total', [ static::class, 'summary_balance' ], 10, 1 );
		}
		ob_start();
		em_locate_template( 'forms/bookingform/summary.php', true, [ 'EM_Event' => $EM_Booking->get_event(), 'EM_Booking' => $EM_Booking ] );
		$html = ob_get_clean();
		if ( $balance ) {
			remove_action( 'em_booking_form_summary_after_total', [ static::class, 'summary_balance' ], 10 );
		}
		return $html;
	}

	/**
	 * What a placed booking has paid and what is still due, under its summary's total on em_booking_form_summary_after_total, see templates/checkout/summary-balance.php.
	 * @param EM_Booking $EM_Booking
	 */
	public static function summary_balance( $EM_Booking ) {
		if ( $EM_Booking instanceof \EM_Booking && !empty( $EM_Booking->booking_id ) && (int) $EM_Booking->booking_status !== \EM_Booking_Intents::STATUS && $EM_Booking->get_price() > 0 ) {
			em_locate_template( 'checkout/summary-balance.php', true, [ 'EM_Booking' => $EM_Booking ] );
		}
	}

	/**
	 * Links in the footer: the privacy policy and the booking withdrawal page where they are set.
	 * @return array[] each with 'label' and 'url'
	 */
	public static function get_footer_links() {
		$links   = [];
		$privacy = get_privacy_policy_url();
		if ( $privacy ) {
			$links[] = [
				'label' => __( 'Privacy policy', 'events-manager' ),
				'url'   => $privacy,
			];
		}
		$withdrawal = (int) em_get_option( 'dbem_eu_withdrawal_page' );
		if ( $withdrawal && get_post_status( $withdrawal ) === 'publish' ) {
			$links[] = [
				'label' => __( 'Cancellations and withdrawal', 'events-manager' ),
				'url'   => get_permalink( $withdrawal ),
			];
		}
		return apply_filters( 'em_checkout_get_footer_links', $links );
	}
}
Checkout::init();
