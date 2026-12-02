/**
 * Bricks swaps an element's HTML into the canvas after Events Manager's page-load setup has run, so each re-rendered unit is set up again here. The render token on the element root changes on every builder render, which also catches a re-render that keeps the same DOM node.
 */
( function ( $ ) {
	let loaded = false;
	let queued = false;

	const token = function ( unit ) {
		const root = unit.closest( '[data-em-render]' );
		return root ? root.getAttribute( 'data-em-render' ) : '1';
	};

	const scan = function ( run ) {
		document.querySelectorAll( '.em-builder-unit' ).forEach( function ( unit ) {
			const current = token( unit );
			if ( unit.dataset.emBuilderReady === current ) {
				return;
			}
			unit.dataset.emBuilderReady = current;
			if ( ! run ) {
				return;
			}
			if ( typeof window.em_setup_ui_elements === 'function' ) {
				window.em_setup_ui_elements( unit );
			}
			$( unit ).find( '.em-calendar' ).trigger( 'em_calendar_load' );
			$( document ).triggerHandler( 'em_page_loaded', [ $( unit ) ] );
		} );
	};

	// Units in the first server-rendered canvas are set up by EM at DOM ready, so they are only marked here.
	scan( false );
	$( document ).on( 'em_javascript_loaded', function () {
		loaded = true;
		scan( false );
	} );

	new MutationObserver( function () {
		if ( queued ) {
			return;
		}
		queued = true;
		window.setTimeout( function () {
			queued = false;
			scan( loaded );
		}, 30 );
	} ).observe( document.body, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'data-em-render' ] } );
} )( jQuery );
