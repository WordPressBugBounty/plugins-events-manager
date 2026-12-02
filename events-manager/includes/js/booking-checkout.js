/**
 * Events Manager booking checkout: the booking flow in the checkout shell (events-manager-checkout.js), and the booking card that opens it over the event page.
 * The checkout's form is the event's booking form (for an event booked by date and time, the chosen date's or time's, which the booking form script's picker loads), driven by the booking form script and anything hooked into it (gateways, attendee forms, coupons) as usual. On em_booking_form_init this adds the places left under the tickets, checks the details before they are sent, keeps the summary rail and the button in step with the booking intent, shows refusals and the confirmation in place, and tells the page it is framed in about a booking. A booking shown placed (back from paying offsite) is set up on the loader's em_booking_checkout_js_loaded, as are the booking cards on the event page.
 * Events: em_booking_checkout_booked (bubbles from the checkout root, detail.response) once a booking made in the page is shown; em_booking_checkout_gateway_selected (on the form, detail.gateway and detail.later) is listened for, so whatever arranges the payment methods can say whether the one chosen takes payment now.
 * Strings come from EM.bookingCheckout. No jQuery.
 */

// the event a booking was made for in the overlay open over this page, whose card is refreshed when it closes
var em_booking_checkout_booked_event = null;

// each booking card docked to the bottom of a phone screen: card => { bar, observer, update }
var em_booking_checkout_docks = new Map();

document.addEventListener('em_booking_checkout_js_loaded', function( e ){
	// on an event page the shell's script is loaded beside this one and can arrive after it
	if( typeof em_checkout_setup === 'function' ){
		em_booking_checkout_setup( e.detail.container );
	} else {
		document.addEventListener('em_checkout_js_loaded', () => em_booking_checkout_setup( e.detail.container ), { once : true });
	}
});

document.addEventListener('em_booking_form_init', function( e ){
	let checkout = e.target.closest('.em-booking-checkout');
	if( checkout ){
		em_booking_checkout_init( checkout, e.target );
	}
});

// the date and time picker's requests in the checkout ask for the checkout's markup, so the chosen date's or time's booking form arrives as the checkout's form
[ 'em_booking_recurrences_loading', 'em_booking_recurrence_form_loading' ].forEach( function( type ){
	document.addEventListener( type, function( e ){
		let checkout = e.target.closest('.em-booking-checkout');
		if( !checkout || !e.detail || !e.detail.data ) return;
		e.detail.data[ EM.bookingCheckout.queryVar ] = 1;
		if( checkout.classList.contains('mode-overlay') ){
			e.detail.data[ EM.checkout.overlayVar ] = 1;
		}
		if( type === 'em_booking_recurrence_form_loading' ){
			// the form leaving takes its summary rail with it, so the toggle goes back to the rail waiting for a date and time once the picker has cleared it
			window.setTimeout( () => em_booking_checkout_point_toggle( checkout ), 0 );
		}
	});
});

// another date chosen takes the time's form away, so the rail waiting for a date and time is back, as is the toggle's own
document.addEventListener('em_booking_recurrence_form_cleared', function( e ){
	let checkout = e.target.closest('.em-booking-checkout');
	if( checkout ){
		em_booking_checkout_point_toggle( checkout );
	}
});

// the picker's times are links to a date and time in the address, which the document's base target would open in the window under the overlay rather than in the checkout itself
document.addEventListener('click', function( e ){
	let link = e.target.closest ? e.target.closest('.em-booking-checkout .em-booking-recurring a[href^="#"]') : null;
	if( link ){
		link.target = '_self';
	}
}, true);

// the places a checkout's form holds go when the visitor leaves it without booking: closing the overlay (its close control, Escape, or anything else that takes the frame away) or leaving the checkout's page
window.addEventListener('pagehide', function(){
	if( typeof em_booking_form_abandon_intent !== 'function' ) return;
	document.querySelectorAll('.em-booking-checkout:not(.booked)').forEach( function( checkout ){
		em_booking_form_abandon_intent( em_booking_checkout_form( checkout ) );
	});
});

// a day with only one time loads it straight away rather than asking for a second click, unless the picker has chosen one itself (such as from the address); an event booked by date alone then shows a day's times only when there are several, or none that can be booked
document.addEventListener('booking_recurrences_loaded', function( e ){
	let checkout = e.target.closest ? e.target.closest('.em-booking-checkout') : null;
	if( !checkout ) return;
	let times = e.target.querySelectorAll('.em-booking-recurrence');
	e.target.classList.toggle('several', !( times.length === 1 && !times[0].hasAttribute('disabled') ));
	window.setTimeout( function(){
		let times = e.target.querySelectorAll('.em-booking-recurrence');
		if( times.length === 1 && !times[0].hasAttribute('disabled') && !e.target.querySelector('.em-booking-recurrence.selected') ){
			times[0].click();
		}
	}, 0 );
});

/**
 * Sets up what needs no booking form: a booking shown placed in the checkout, the first control focused in a framed checkout, and the booking cards on an event page.
 * @param {Document|HTMLElement} container
 */
var em_booking_checkout_setup = function( container ){
	let framed = em_checkout_is_framed();
	// an event page loaded into the overlay's frame, such as where a return the checkout cannot show lands, belongs in the whole window
	if( framed && !document.querySelector('.em-booking-checkout') && container.querySelector('.em-booking-card') ){
		try {
			if( window.frameElement && window.frameElement.classList.contains('em-checkout-overlay-frame') ){
				window.top.location.replace( window.location.href );
				return;
			}
		} catch( e ) {}
	}
	container.querySelectorAll('.em-booking-checkout').forEach( function( checkout ){
		if( 'placed' in checkout.dataset && !em_booking_checkout_setup_placed( checkout ) ) return;
		if( framed && em_checkout_is_document( checkout ) ){
			em_checkout_focus( checkout.querySelector('.em-checkout-notice-panel[tabindex]') || checkout.querySelector('.em-ticket-stepper-button:not([disabled]), .em-booking-form-details input:not([type="hidden"]), :scope > .em-checkout-header .em-checkout-close') );
			// the sign in form comes back to this document, so it signs in here rather than taking the page under the overlay there, as the document's base target would
			checkout.querySelectorAll('form.em-login-form').forEach( form => form.target = '_self' );
		}
	});
	if( !framed && !document.querySelector('.em-booking-checkout') ){
		container.querySelectorAll('.em-booking-card[data-state="open"]:not(.docked) form.em-booking-card-tickets').forEach( em_booking_checkout_setup_card_tickets );
		container.querySelectorAll('.em-booking-card[data-state="open"]:not(.docked)').forEach( em_booking_checkout_dock_card );
		// after the page's images, which would otherwise push the card down again
		if( document.readyState === 'complete' ){
			em_booking_checkout_show_card_notice();
		} else {
			window.addEventListener('load', em_booking_checkout_show_card_notice);
		}
	}
};

/**
 * Sets the checkout up for its booking form, once the booking form script starts on it.
 * @param {HTMLElement} checkout the checkout's root
 * @param {HTMLFormElement} booking_form
 */
var em_booking_checkout_init = function( checkout, booking_form ){
	em_booking_checkout_point_toggle( checkout );
	em_booking_checkout_init_places_left( booking_form );
	em_booking_checkout_init_intent( checkout, booking_form );
	em_booking_checkout_init_summary( checkout, booking_form );
	em_booking_checkout_init_submit( checkout, booking_form );
	// places chosen before the checkout opened are held, and the summary worked out, once the booking form script is ready; chosen on the event page's card, the checkout goes on to the details
	booking_form.addEventListener('em_booking_form_loaded', function(){
		if( ( parseInt( booking_form.getAttribute('data-spaces') ) || 0 ) > 0 ){
			booking_form.dispatchEvent( new CustomEvent('em_booking_form_updated') );
			if( /[?&]em_tickets(%5B|\[)/.test( window.location.search ) ){
				em_booking_checkout_go_to_details( booking_form );
			}
		}
	}, { once : true });
};

/**
 * Brings the details section into view and focuses its first field, as the checkout opens with tickets already chosen on the event page.
 * @param {HTMLFormElement} booking_form
 */
var em_booking_checkout_go_to_details = function( booking_form ){
	let details = booking_form.querySelector(':scope > .em-booking-form-section-details');
	if( !details ) return;
	details.scrollIntoView( { block : 'start', behavior : 'auto' } );
	let field = details.querySelector('input:not([type="hidden"]):not([type="checkbox"]), select, textarea');
	if( field ){
		em_checkout_focus( field );
	}
};

/* Tickets: the note under the steppers says how many places are left after those chosen */

var em_booking_checkout_init_places_left = function( booking_form ){
	let note = booking_form.querySelector('.em-booking-checkout-places-left');
	let available = note ? parseInt( note.dataset.available ) : 0;
	if( !note || available < 1 ) return;
	let sync = function(){
		let chosen = 0;
		booking_form.querySelectorAll('.em-ticket-select').forEach( select => chosen += parseInt( select.value ) || 0 );
		note.textContent = EM.bookingCheckout.placesLeft.replace('%1$d', Math.max( 0, available - chosen )).replace('%2$d', available);
	};
	booking_form.addEventListener('change', function( e ){
		if( e.target.matches && e.target.matches('.em-ticket-select') ){
			sync();
		}
	});
	sync();
};

/* Details: checked on the field before anything is sent */

var em_booking_checkout_field_wrap = function( booking_form, el ){
	let wrap = el.closest('.input-group, .input-user-field, .input-type, .em-checkout-field, p');
	if( !wrap ){
		// an uploader is a block printed inside its field's paragraph, which the browser closes before it, leaving the paragraph only the label
		let block = el.closest('div.em-input-upload');
		if( block && block.previousElementSibling && block.previousElementSibling.matches('p.input-group') ){
			wrap = block.previousElementSibling;
		}
	}
	return wrap && booking_form.contains( wrap ) ? wrap : el.parentElement;
};

var em_booking_checkout_clear_error = function( booking_form, el ){
	let wrap = em_booking_checkout_field_wrap( booking_form, el );
	if( !wrap || !wrap.classList.contains('invalid') ) return;
	wrap.classList.remove('invalid');
	wrap.querySelectorAll('.em-booking-checkout-field-error').forEach( error => error.remove() );
	wrap.querySelectorAll('[aria-invalid]').forEach( function( input ){
		input.removeAttribute('aria-invalid');
		input.removeAttribute('aria-describedby');
	});
	el.removeAttribute('aria-invalid');
	el.removeAttribute('aria-describedby');
};

var em_booking_checkout_mark_error = function( booking_form, el, message ){
	let wrap = em_booking_checkout_field_wrap( booking_form, el );
	if( !wrap ) return;
	em_booking_checkout_clear_error( booking_form, el );
	let error = document.createElement('span');
	error.className = 'em-booking-checkout-field-error';
	error.id = 'em-booking-checkout-error-' + ( el.name || el.id || Math.random().toString(36).slice(2) ).replace(/[^A-Za-z0-9_-]/g, '-');
	error.textContent = message;
	wrap.classList.add('invalid');
	wrap.appendChild( error );
	el.setAttribute('aria-invalid', 'true');
	el.setAttribute('aria-describedby', error.id);
};

var em_booking_checkout_is_required = function( booking_form, el ){
	if( el.required || el.getAttribute('aria-required') === 'true' ) return true;
	let wrap = em_booking_checkout_field_wrap( booking_form, el );
	let label = wrap ? wrap.querySelector('label') : null;
	if( label && label.querySelector('.em-form-required') ) return true;
	// the booking form's own guest fields, which the server always asks for
	return !!booking_form.querySelector('input[name="register_user"]') && ( el.name === 'user_name' || el.name === 'user_email' );
};

/**
 * Whether an upload field holds a file: one the uploader has sent or kept, or without the uploader one chosen in the input.
 * @param {HTMLInputElement} el the field's file input
 * @return {boolean}
 */
var em_booking_checkout_has_upload = function( el ){
	let pond = el.closest('.filepond--root');
	if( pond ){
		return Array.from( pond.querySelectorAll('.filepond--data input') ).some( input => input.value !== '' );
	}
	return el.files ? el.files.length > 0 : el.value !== '';
};

/**
 * Checks the details and attendee fields, marks each one in error on the field and focuses the first.
 * @param {HTMLFormElement} booking_form
 * @return {boolean} whether the form can be sent
 */
var em_booking_checkout_validate = function( booking_form ){
	let invalid = [];
	let seen = {};
	let strings = EM.bookingCheckout;
	booking_form.querySelectorAll('.invalid').forEach( function( wrap ){
		let input = wrap.querySelector('input, select, textarea');
		if( input ){
			em_booking_checkout_clear_error( booking_form, input );
		}
	});
	booking_form.querySelectorAll('.em-booking-form-details input, .em-booking-form-details select, .em-booking-form-details textarea, .em-booking-form-tickets .em-ticket-booking input, .em-booking-form-tickets .em-ticket-booking select, .em-booking-form-tickets .em-ticket-booking textarea').forEach( function( el ){
		if( el.disabled || el.type === 'hidden' || el.type === 'submit' || el.type === 'button' || el.offsetParent === null || ( el.name && seen[ el.name ] && el.type === 'radio' ) ) return;
		let message = '';
		let value = ( el.value || '' ).trim();
		if( el.type === 'checkbox' || el.type === 'radio' ){
			if( el.required || el.getAttribute('aria-required') === 'true' ){
				let group = el.name ? booking_form.querySelectorAll('input[name="' + CSS.escape( el.name ) + '"]') : [ el ];
				if( !Array.from( group ).some( box => box.checked ) ){
					message = el.type === 'checkbox' ? strings.consent : strings.required;
				}
			}
			seen[ el.name ] = true;
		} else if( el.type === 'file' ){
			if( em_booking_checkout_is_required( booking_form, el ) && !em_booking_checkout_has_upload( el ) ){
				message = strings.required;
			}
		} else if( value === '' && em_booking_checkout_is_required( booking_form, el ) ){
			message = el.name === 'user_name' ? strings.nameMissing : ( el.name === 'user_email' || el.type === 'email' ? strings.emailMissing : strings.required );
		} else if( value !== '' && ( el.type === 'email' || el.name === 'user_email' ) && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( value ) ){
			message = strings.emailBad;
		}
		if( message ){
			em_booking_checkout_mark_error( booking_form, el, message );
			invalid.push( el );
		}
	});
	if( invalid.length ){
		invalid[0].scrollIntoView( { block : 'center', behavior : em_checkout_reduced_motion() ? 'auto' : 'smooth' } );
		em_checkout_focus( invalid[0] );
	}
	return !invalid.length;
};

/* Booking intent: the button, the amount due, the places on the summary's image and the hold line follow it */

var em_booking_checkout_format_time = function( seconds ){
	let pad = n => String( n ).padStart( 2, '0' );
	let hours = Math.floor( seconds / 3600 );
	let minutes = Math.floor( ( seconds % 3600 ) / 60 );
	return hours > 0 ? hours + ':' + pad( minutes ) + ':' + pad( seconds % 60 ) : minutes + ':' + pad( seconds % 60 );
};

var em_booking_checkout_escape = function( text ){
	let div = document.createElement('div');
	div.textContent = text;
	return div.innerHTML;
};

/**
 * The root's own booking form: the event's, or for an event booked by date and time the one its picker has loaded for the chosen date or time, and never one of a shell printed inside it.
 * @param {HTMLElement} checkout
 * @return {HTMLFormElement|null}
 */
var em_booking_checkout_form = function( checkout ){
	return checkout.querySelector(':scope > .em-checkout-main > .em-checkout-main-inner > .em-event-booking-form > form.em-booking-form, :scope > .em-checkout-main > .em-checkout-main-inner > .em-booking-recurring > .em-booking-recurrence-form > .em-event-booking-form > form.em-booking-form');
};

/**
 * The root's own summary rail: its booking form's summary section, or a placed booking's aside, and never one of a shell printed inside it, such as an add-on's dialog after the tickets, which comes first in the page. Before an event booked by date and time has a date and time chosen there is none, and the rail waiting for them shows instead.
 * @param {HTMLElement} checkout
 * @return {HTMLElement|null}
 */
var em_booking_checkout_rail = function( checkout ){
	let booking_form = em_booking_checkout_form( checkout );
	let summary = booking_form ? booking_form.querySelector(':scope > .em-booking-form-section-summary') : null;
	return summary || checkout.querySelector(':scope > .em-checkout-aside:not(.em-booking-checkout-pending)');
};

/**
 * Has the summary toggle show and hide the rail on show, which for an event booked by date and time changes as its date and time's booking form comes and goes.
 * @param {HTMLElement} checkout
 */
var em_booking_checkout_point_toggle = function( checkout ){
	let toggle = checkout.querySelector(':scope > .em-checkout-summary-toggle');
	let pending = checkout.querySelector(':scope > .em-booking-checkout-pending');
	let rail = em_booking_checkout_rail( checkout ) || pending;
	if( !toggle || !rail || !rail.id || toggle.getAttribute('aria-controls') === rail.id ) return;
	// the waiting rail's toggle shows the event's price, which the toggle keeps for when a date's total goes
	let amount = toggle.querySelector('.em-checkout-summary-toggle-amount');
	if( amount && pending ){
		if( toggle.getAttribute('aria-controls') === pending.id ){
			toggle.dataset.pendingAmount = amount.textContent;
		} else if( rail === pending && 'pendingAmount' in toggle.dataset ){
			amount.textContent = toggle.dataset.pendingAmount;
		}
	}
	toggle.setAttribute('aria-controls', rail.id);
	if( typeof em_checkout_toggle_summary === 'function' && checkout.classList.contains('ready') ){
		em_checkout_toggle_summary( checkout, checkout.classList.contains('summary-open') );
	}
};

/**
 * A part of the root's own main column, such as its notices or the confirmation, rather than a shell's printed inside it.
 * @param {HTMLElement} checkout
 * @param {string} selector
 * @return {HTMLElement|null}
 */
var em_booking_checkout_main = function( checkout, selector ){
	return checkout.querySelector(':scope > .em-checkout-main > .em-checkout-main-inner > ' + selector);
};

var em_booking_checkout_init_intent = function( checkout, booking_form ){
	let rail = em_booking_checkout_rail( checkout );
	let button = booking_form.querySelector('input.em-booking-submit');
	let due = booking_form.querySelector(':scope > .em-booking-form-section-confirm .em-checkout-due');
	let badge = rail ? rail.querySelector(':scope > .em-checkout-items .em-checkout-thumb-badge') : null;
	let texts = EM.bookings && EM.bookings.submit_button ? EM.bookings.submit_button.text : {};
	let hold = rail ? rail.querySelector(':scope > .em-booking-checkout-hold') : null;
	let clock = '<span class="em-icon em-icon-clock" aria-hidden="true"></span>';
	let timer = null;
	let current = {};
	let later = false;

	let stop_hold = function(){
		if( timer ){
			window.clearInterval( timer );
			timer = null;
		}
		if( hold ){
			hold.hidden = true;
			hold.innerHTML = '';
		}
	};

	let start_hold = function( intent ){
		stop_hold();
		if( !hold || !intent || intent.dataset.held !== '1' || !( intent.dataset.remaining > 0 ) ) return;
		let ends = Date.now() + intent.dataset.remaining * 1000;
		let parts = EM.bookingCheckout.held.split('%s');
		hold.innerHTML = clock + '<span>' + em_booking_checkout_escape( parts[0] ) + '<b></b>' + em_booking_checkout_escape( parts[1] || '' ) + '</span>';
		hold.hidden = false;
		let time = hold.querySelector('b');
		let tick = function(){
			let remaining = Math.max( 0, Math.ceil( ( ends - Date.now() ) / 1000 ) );
			if( remaining > 0 ){
				time.textContent = em_booking_checkout_format_time( remaining );
				return;
			}
			window.clearInterval( timer );
			timer = null;
			hold.innerHTML = clock + '<span>' + em_booking_checkout_escape( EM.bookingCheckout.holdEnded ) + '</span>';
		};
		timer = window.setInterval( tick, 1000 );
		tick();
	};

	// the button is worded from the booking intent with its own texts, which a form in the checkout prints as the checkout's (a form of an add-on's, such as a cart's, keeps the site's); until places are chosen it asks for them, and a payment method that takes no payment now (paying later) gets the free wording
	let label = function(){
		if( !button || checkout.classList.contains('busy') ) return;
		let spaces = parseInt( current.spaces ) || 0;
		let amount = parseFloat( current.amount ) || 0;
		let payment = button.dataset.textPayment || texts.payment;
		if( spaces < 1 ){
			button.value = EM.bookingCheckout.choose;
		} else if( amount > 0 && payment && !later ){
			button.value = payment.replace('%s', current.amount_formatted);
		} else {
			button.value = button.dataset.textFree || texts['default'] || EM.bookingCheckout.complete;
		}
	};

	booking_form.addEventListener('em_booking_checkout_gateway_selected', function( e ){
		later = !!e.detail.later;
		label();
	});

	booking_form.addEventListener('em_booking_intent_updated', function( e ){
		let intent = e.detail && e.detail.intent ? e.detail.intent : {};
		let spaces = parseInt( intent.spaces ) || 0;
		let amount = parseFloat( intent.amount ) || 0;
		current = intent;
		label();
		if( badge ){
			badge.textContent = spaces;
			badge.hidden = spaces < 1;
			badge.setAttribute('aria-label', ( spaces === 1 ? badge.dataset.one : badge.dataset.other ).replace('%d', spaces));
		}
		if( due ){
			due.hidden = !( spaces > 0 && amount > 0 );
			let due_amount = due.querySelector('.em-checkout-due-amount');
			if( due_amount && intent.amount_formatted ){
				due_amount.textContent = intent.amount_formatted;
			}
			// an intent taking part of the price now, such as a deposit, carries the full price as amount_total
			let due_label = due.querySelector('.em-checkout-due-label');
			if( due_label && due_label.dataset.labelNow ){
				due_label.textContent = ( parseFloat( intent.amount_total ) || 0 ) > amount ? due_label.dataset.labelNow : due_label.dataset.labelTotal;
			}
		}
		start_hold( e.detail ? e.detail.booking_intent : null );
	});

	booking_form.addEventListener('em_booking_form_hide_success', stop_hold);
};

/* Summary rail: the booking form's own summary, which its script redraws; the toggle on a phone shows its total */

/**
 * Shows the summary's total on the root's summary toggle, or the free wording.
 * @param {HTMLElement} checkout
 */
var em_booking_checkout_show_total = function( checkout ){
	let rail = em_booking_checkout_rail( checkout );
	let summary = rail ? rail.querySelector('.em-booking-form-summary .em-booking-summary[data-amount-formatted]') : null;
	let amount = checkout.querySelector(':scope > .em-checkout-summary-toggle .em-checkout-summary-toggle-amount');
	let booking_form = em_booking_checkout_form( checkout );
	if( summary && amount ){
		let free = !( parseFloat( summary.dataset.amount ) > 0 ) && ( ( parseInt( summary.dataset.spaces ) || 0 ) > 0 || ( booking_form && booking_form.dataset.isFree === '1' ) );
		amount.textContent = free ? EM.bookingCheckout.free : summary.dataset.amountFormatted;
	}
};

var em_booking_checkout_init_summary = function( checkout, booking_form ){
	let rail = booking_form.querySelector(':scope > .em-booking-form-section-summary');
	// once the booking is made the rail shows the placed booking, so a later ticket change (such as an add-on resetting its selection) must not have the booking form script ask for a new summary, which would also start a new hold
	booking_form.addEventListener('em_booking_form_updated', function( e ){
		if( checkout.classList.contains('booked') ){
			e.stopImmediatePropagation();
		}
	}, true);
	booking_form.addEventListener('em_booking_form_updated', function(){
		if( rail ){
			rail.classList.add('loading');
		}
	});
	booking_form.addEventListener('em_booking_summary_ajax_complete', function(){
		if( rail ){
			rail.classList.remove('loading');
		}
	});
	booking_form.addEventListener('em_booking_summary_updated', function(){
		em_booking_checkout_show_total( checkout );
		// why spaces could not be held is read out where it appears, beside the button
		booking_form.querySelectorAll('.em-booking-intent-errors:not(.em-booking-intent-notice)').forEach( errors => errors.setAttribute('role', 'alert') );
	});
};

/**
 * Shows a placed booking in place of the form, as after a booking made in the page and as the page shows a booking the visitor is back from paying for.
 * @param {HTMLElement} checkout
 * @param {Object} data the placed view, see EM\Booking_Checkout::get_placed_view()
 */
var em_booking_checkout_render_placed = function( checkout, data ){
	let notices = em_booking_checkout_main( checkout, '.em-checkout-notices' );
	let confirmation = em_booking_checkout_main( checkout, '.em-booking-checkout-confirmation' );
	if( notices ){
		notices.innerHTML = '';
	}
	if( typeof em_unsetup_ui_elements === 'function' ){
		em_unsetup_ui_elements( confirmation );
	}
	confirmation.innerHTML = data.confirmation;
	confirmation.hidden = false;
	// the confirmation's own controls, such as the Add To Calendar button's dropdown
	if( typeof em_setup_ui_elements === 'function' ){
		em_setup_ui_elements( confirmation );
	}
	let rail = em_booking_checkout_rail( checkout );
	let summary = rail ? rail.querySelector('.em-booking-form-summary') : null;
	if( summary && typeof data.summary === 'string' ){
		summary.innerHTML = data.summary;
		em_booking_checkout_show_total( checkout );
	}
	let meta = checkout.querySelector(':scope > .em-checkout-header .em-checkout-meta');
	if( meta && data.reference ){
		meta.innerHTML = '<span class="em-checkout-reference">' + em_booking_checkout_escape( data.reference ) + '</span>' + ( data.status ? '<span class="em-checkout-pill em-checkout-pill-' + em_booking_checkout_escape( data.status.type ) + '">' + em_booking_checkout_escape( data.status.label ) + '</span>' : '' );
		meta.hidden = false;
	}
	checkout.classList.add('booked');
	em_checkout_toggle_summary( checkout, false );
};

/* Submitting: progress, refusals as a focused notice, and the confirmation in place */

var em_booking_checkout_init_submit = function( checkout, booking_form ){
	let button = booking_form.querySelector('input.em-booking-submit');
	let buttons = button ? button.closest('.em-booking-form-buttons') : null;
	let notices = em_booking_checkout_main( checkout, '.em-checkout-notices' );
	let confirmation = em_booking_checkout_main( checkout, '.em-booking-checkout-confirmation' );
	let redirecting = false;
	let refreshing = false;

	let busy = function( on ){
		checkout.classList.toggle('busy', on);
		if( buttons ){
			buttons.classList.toggle('loading', on);
		}
		if( button ){
			if( on ){
				button.setAttribute('aria-busy', 'true');
			} else {
				button.removeAttribute('aria-busy');
			}
		}
	};

	booking_form.addEventListener('input', function( e ){
		if( e.target.matches && e.target.matches('input, select, textarea') ){
			em_booking_checkout_clear_error( booking_form, e.target );
		}
	});
	booking_form.addEventListener('change', function( e ){
		if( e.target.matches && e.target.matches('input[type="checkbox"], input[type="radio"], select') ){
			em_booking_checkout_clear_error( booking_form, e.target );
		}
	});
	booking_form.addEventListener('FilePond:processfile', function( e ){
		let input = e.target.querySelector('input.filepond--browser');
		if( input ){
			em_booking_checkout_clear_error( booking_form, input );
		}
	});

	// capture phase, so nothing is sent while a field needs fixing and the state shows before a gateway script takes the submit over
	document.addEventListener('submit', function( e ){
		if( e.target !== booking_form ) return;
		if( checkout.classList.contains('busy') || !em_booking_checkout_validate( booking_form ) ){
			e.preventDefault();
			e.stopImmediatePropagation();
			return;
		}
		if( notices ){
			notices.innerHTML = '';
		}
		if( !( button && button.disabled ) ){
			busy( true );
		}
	}, true);

	// the booking form script adds its messages above the form, where the summary rail would separate them from the form on a phone, so they are moved to the top of the main column
	let place = function( node ){
		if( !notices || node.nodeType !== 1 || !node.classList.contains('em-booking-message') ) return;
		if( node.classList.contains('em-booking-message-success') ){
			node.hidden = true;
			notices.appendChild( node );
			return;
		}
		redirecting = false;
		busy( false );
		node.setAttribute('role', 'alert');
		node.setAttribute('tabindex', '-1');
		notices.appendChild( node );
		node.querySelectorAll('[data-field-id]').forEach( function( p ){
			let id = p.getAttribute('data-field-id');
			let field = id ? booking_form.querySelector('[name="' + CSS.escape( id ) + '"], #' + CSS.escape( id )) : null;
			if( field && field.type !== 'hidden' ){
				em_booking_checkout_mark_error( booking_form, field, p.textContent.trim() );
			}
		});
		node.scrollIntoView( { block : 'center', behavior : em_checkout_reduced_motion() ? 'auto' : 'smooth' } );
		em_checkout_focus( node );
	};
	if( booking_form.parentElement && window.MutationObserver ){
		new MutationObserver( function( mutations ){
			mutations.forEach( mutation => mutation.addedNodes.forEach( place ) );
		}).observe( booking_form.parentElement, { childList : true } );
	}

	// a booking hides the whole form when it has no summary heading, but here the form holds the summary rail, which shows the booking made
	booking_form.addEventListener('em_booking_form_hide_success', function(){
		em_booking_form_set_hidden( booking_form, false );
	});

	let show_confirmation = function( data, response ){
		em_booking_checkout_render_placed( checkout, data );
		busy( false );
		window.scrollTo( 0, 0 );
		em_checkout_focus( confirmation.querySelector('.em-checkout-notice-panel') );
		em_checkout_post( { type : 'booked', event : checkout.getAttribute('data-event'), booking : data.booking_id } );
		checkout.dispatchEvent( new CustomEvent('em_booking_checkout_booked', { bubbles : true, detail : { response : response } }) );
	};

	booking_form.addEventListener('em_booking_success', function( e ){
		let response = e.detail && e.detail.response;
		if( !response ) return;
		if( response.redirect ){
			redirecting = true;
			busy( true );
			// the booking form script redirects right after this event, so a redirect off the page must be taken out of the frame first, while the checkout's own address stays in the frame as the overlay
			if( em_checkout_is_framed() && !em_booking_checkout_is_checkout( response.redirect ) ){
				window.top.location.href = response.redirect;
				delete response.redirect;
			} else if( em_checkout_is_framed() ){
				response.redirect = em_checkout_with_overlay( response.redirect, true );
			}
			return;
		}
		if( !response.checkout || !confirmation ) return;
		if( response.checkout.refresh && window.fetch ){
			refreshing = true;
			busy( true );
			let body = new URLSearchParams( { action : response.checkout.refresh.action, nonce : response.checkout.refresh.nonce, booking_id : response.checkout.booking_id, message : response.checkout.refresh.message || '', signature : response.checkout.refresh.signature || '' } );
			if( document.documentElement.classList.contains('framed') ){
				body.set( EM.checkout.overlayVar, 1 );
			}
			window.fetch( EM.ajaxurl, { method : 'POST', credentials : 'same-origin', body : body } ).then( function( reply ){
				return reply.ok ? reply.json() : null;
			}).then( function( json ){
				return json && json.result && json.checkout ? json.checkout : response.checkout;
			}).catch( function(){
				return response.checkout;
			}).then( function( data ){
				refreshing = false;
				show_confirmation( data, response );
			});
			return;
		}
		show_confirmation( response.checkout, response );
	});

	booking_form.addEventListener('em_booking_error', function(){
		redirecting = false;
		busy( false );
	});
	booking_form.addEventListener('em_booking_complete', function(){
		if( !redirecting && !refreshing ){
			busy( false );
		}
	});
	booking_form.addEventListener('em_booking_ajax_error', function(){
		redirecting = false;
		busy( false );
	});
	window.addEventListener('pageshow', function( e ){
		// a page restored from the back-forward cache after a gateway redirect must not stay locked
		if( e.persisted ){
			redirecting = false;
			busy( false );
		}
	});
};

// the checkout document shares its event's address, so only a URL that asks for the checkout itself is one it can load in its own frame
var em_booking_checkout_is_checkout = function( url ){
	try {
		let target = new URL( url, window.location.href );
		return target.origin === window.location.origin && target.pathname === window.location.pathname && target.searchParams.has( EM.bookingCheckout.queryVar );
	} catch( e ) {
		return false;
	}
};

/* A booking the visitor is back from paying for, which the server shows placed */

/**
 * Sets up a booking shown placed: reloads it as overlay or page to match where it loaded, keeps a clean address, tells the page framing it, and while its payment is still being confirmed asks again until it is.
 * @param {HTMLElement} checkout
 * @return {boolean} false when the document is being reloaded
 */
var em_booking_checkout_setup_placed = function( checkout ){
	let placed = {};
	try {
		placed = JSON.parse( checkout.dataset.placed ) || {};
	} catch( e ) {}
	let framed = em_checkout_is_framed();
	// a gateway may send the visitor back in the overlay's frame or in the whole window, so the page is reloaded as what it turned out to be
	if( framed !== checkout.classList.contains('mode-overlay') && placed.url ){
		window.location.replace( em_checkout_with_overlay( placed.url, framed ) );
		return false;
	}
	// what the gateway added to the address (such as a payment's client secret) is dropped, while the booking and its proof stay for a reload
	if( placed.url && window.history && window.history.replaceState ){
		try {
			window.history.replaceState( window.history.state, '', placed.url );
		} catch( e ) {}
	}
	em_checkout_post( { type : 'booked', event : checkout.getAttribute('data-event'), booking : placed.booking_id } );
	if( !placed.awaiting || !placed.refresh || !window.fetch ) return true;
	let tries = 0;
	let tick = function(){
		tries++;
		let body = new URLSearchParams( { action : placed.refresh.action, nonce : placed.refresh.nonce, booking_id : placed.booking_id, message : placed.refresh.message || '', signature : placed.refresh.signature || '', returned : 1 } );
		if( document.documentElement.classList.contains('framed') ){
			body.set( EM.checkout.overlayVar, 1 );
		}
		window.fetch( EM.ajaxurl, { method : 'POST', credentials : 'same-origin', body : body } ).then( function( reply ){
			return reply.ok ? reply.json() : null;
		}).catch( function(){
			return null;
		}).then( function( json ){
			if( json && json.result && json.checkout && !json.checkout.awaiting ){
				em_booking_checkout_render_placed( checkout, json.checkout );
				em_checkout_focus( em_booking_checkout_main( checkout, '.em-booking-checkout-confirmation .em-checkout-notice-panel' ) );
			} else if( tries < 40 ){
				window.setTimeout( tick, 3000 );
			}
		});
	};
	window.setTimeout( tick, 3000 );
	return true;
};

/* The booking card on the event page, which opens the checkout in the shell's overlay */

document.addEventListener('click', function( e ){
	let link = e.target.closest ? e.target.closest('.em-booking-card[data-state="open"] a.em-booking-card-button') : null;
	if( !link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || document.querySelector('.em-booking-checkout') || typeof em_checkout_open_overlay !== 'function' ) return;
	e.preventDefault();
	let bar = link.closest('.em-booking-card.docked');
	let card = bar ? document.querySelector('.em-booking-card:not(.docked)[data-event="' + bar.dataset.event + '"]') : null;
	em_checkout_open_overlay( link.href, ( card && card.querySelector('a.em-booking-card-button') ) || link, EM.bookingCheckout.dialog );
});

document.addEventListener('em_checkout_overlay_opened', function(){
	em_booking_checkout_booked_event = null;
	em_booking_checkout_docks.forEach( dock => dock.bar.classList.remove('active') );
});

document.addEventListener('em_checkout_overlay_message', function( e ){
	if( e.detail.message.type === 'booked' ){
		em_booking_checkout_booked_event = e.detail.message.event;
	}
});

document.addEventListener('em_checkout_overlay_closed', function( e ){
	em_booking_checkout_docks.forEach( dock => window.setTimeout( dock.update, 0 ) );
	if( !em_booking_checkout_booked_event ) return;
	let event_id = em_booking_checkout_booked_event;
	let trigger = e.detail.trigger;
	em_booking_checkout_booked_event = null;
	em_booking_checkout_refresh_card( event_id ).then( function( card ){
		// the card the visitor came from has been replaced, so focus goes to its successor
		if( card && trigger && !document.body.contains( trigger ) ){
			let next = card.querySelector('a, button');
			if( !next ){
				card.setAttribute('tabindex', '-1');
				next = card;
			}
			em_checkout_focus( next );
		}
	});
});

/* The booking card listing its tickets (placeholders/bookingcard/tickets.php): the booking form script's steppers, a running total, and the checkout opened with the tickets chosen */

/**
 * An amount in the site's currency format, which the card carries: the format with its symbol, the decimal point and the thousands separator.
 * @param {number} amount
 * @param {Object} currency
 * @return {string}
 */
var em_booking_checkout_format_amount = function( amount, currency ){
	let parts = amount.toFixed( 2 ).split('.');
	parts[0] = parts[0].replace( /\B(?=(\d{3})+(?!\d))/g, 'thousands' in currency ? currency.thousands : ',' );
	return ( currency.format || '#' ).replace( '#', parts.join( 'decimal' in currency ? currency.decimal : '.' ) );
};

/**
 * Sets up a card's ticket list once the booking form script, whose steppers it uses, has loaded: the steppers, the total and the button follow the tickets chosen, as does the card's copy docked on a phone.
 * @param {HTMLFormElement} form
 */
var em_booking_checkout_setup_card_tickets = function( form ){
	if( form.classList.contains('ready') || typeof em_booking_form_init_steppers !== 'function' ) return;
	form.classList.add('ready');
	em_booking_form_init_steppers( form );
	let currency = {};
	try {
		currency = JSON.parse( form.dataset.currency ) || {};
	} catch( e ) {}
	let total = form.querySelector('.em-booking-card-total');
	let label = form.querySelector('.em-booking-card-total-label');
	let button = form.querySelector('.em-booking-card-button');
	let price = total.textContent;
	let sync = function(){
		let spaces = 0;
		let amount = 0;
		form.querySelectorAll('.em-ticket').forEach( function( ticket ){
			let select = ticket.querySelector('.em-ticket-select');
			let chosen = select ? parseInt( select.value ) || 0 : 0;
			spaces += chosen;
			amount += chosen * ( parseFloat( ticket.dataset.price ) || 0 );
		});
		// until tickets are chosen the card shows the event's price, as a card without its tickets does
		total.textContent = spaces < 1 ? price : ( amount > 0 ? em_booking_checkout_format_amount( amount, currency ) : total.dataset.free );
		label.hidden = spaces < 1;
		form.classList.toggle('chosen', spaces > 0);
		let dock = em_booking_checkout_docks.get( form.closest('.em-booking-card') );
		if( dock ){
			dock.bar.querySelector('.em-booking-card-total').textContent = total.textContent;
			dock.bar.querySelector('.em-booking-card-total-label').hidden = label.hidden;
		}
	};
	form.addEventListener('change', function( e ){
		if( e.target.matches && e.target.matches('.em-ticket-select') ){
			sync();
		}
	});
	sync();
};

// the booking form script can arrive after this one, so a card listing its tickets is set up once it has
document.addEventListener('em_booking_form_js_loaded', function(){
	if( typeof em_booking_checkout_setup_card_tickets === 'function' && !document.querySelector('.em-booking-checkout') ){
		document.querySelectorAll('.em-booking-card[data-state="open"]:not(.docked) form.em-booking-card-tickets').forEach( em_booking_checkout_setup_card_tickets );
	}
});

// with tickets chosen the card's form opens the checkout with them in the overlay (it asks for the same address as its own page without JavaScript), and without any it asks for them
document.addEventListener('submit', function( e ){
	let form = e.target.matches && e.target.matches('.em-booking-card[data-state="open"]:not(.docked) form.em-booking-card-tickets') ? e.target : null;
	if( !form || e.defaultPrevented ) return;
	if( !form.classList.contains('chosen') && form.classList.contains('ready') ){
		e.preventDefault();
		em_checkout_focus( form.querySelector('.em-ticket-stepper-button[data-step="1"]:not([disabled])') );
		return;
	}
	if( typeof em_checkout_open_overlay !== 'function' || document.querySelector('.em-booking-checkout') ) return;
	e.preventDefault();
	let params = new URLSearchParams();
	new FormData( form ).forEach( function( value, name ){
		// tickets left at none add nothing to the address
		if( !( /^em_tickets\[/.test( name ) && ( parseInt( value ) || 0 ) < 1 ) ){
			params.append( name, value );
		}
	});
	em_checkout_open_overlay( form.action + ( form.action.indexOf('?') === -1 ? '?' : '&' ) + params.toString(), form.querySelector('.em-booking-card-button'), EM.bookingCheckout.dialog );
});

// the card's copy docked on a phone has no form of its own, so its button submits the card's, which asks for tickets first when none are chosen
document.addEventListener('click', function( e ){
	let button = e.target.closest ? e.target.closest('.em-booking-card.docked button.em-booking-card-button') : null;
	if( !button ) return;
	let card = document.querySelector('.em-booking-card:not(.docked)[data-event="' + button.closest('.em-booking-card').dataset.event + '"]');
	let form = card ? card.querySelector('form.em-booking-card-tickets') : null;
	if( !form ) return;
	e.preventDefault();
	if( form.classList.contains('chosen') ){
		form.requestSubmit();
	} else {
		card.scrollIntoView( { block : 'center', behavior : em_checkout_reduced_motion() ? 'auto' : 'smooth' } );
		em_checkout_focus( form.querySelector('.em-ticket-stepper-button[data-step="1"]:not([disabled])') );
	}
});

/**
 * Replaces an event's booking card with a fresh one after a booking, or reloads the page when the event no longer gets a card (such as a sold-out event offering its waiting list, which only the page itself can show).
 * @param {string|number} event_id
 * @return {Promise<HTMLElement|null>} the card now on the page
 */
var em_booking_checkout_refresh_card = function( event_id ){
	let card = document.querySelector('.em-booking-card:not(.docked)[data-event="' + event_id + '"]');
	if( !card || !window.fetch ) return Promise.resolve( card );
	let url = EM.ajaxurl + ( EM.ajaxurl.indexOf('?') === -1 ? '?' : '&' ) + new URLSearchParams( { action : EM.bookingCheckout.cardAction, event_id : event_id } ).toString();
	let answered = false;
	return window.fetch( url, { credentials : 'same-origin' } ).then( function( response ){
		answered = response.ok;
		return response.ok ? response.text() : '';
	}).then( function( html ){
		let holder = document.createElement('div');
		holder.innerHTML = html.trim();
		let fresh = holder.querySelector('.em-booking-card');
		if( fresh && card.parentNode ){
			em_booking_checkout_undock_card( card );
			card.parentNode.replaceChild( fresh, card );
			fresh.querySelectorAll('form.em-booking-card-tickets').forEach( em_booking_checkout_setup_card_tickets );
			em_booking_checkout_dock_card( fresh );
			return fresh;
		}
		if( answered && html.trim() === '' ){
			window.location.reload();
		}
		return card;
	}).catch( () => card );
};

/**
 * On a phone, docks a copy of an open card's price and button to the bottom of the screen until the visitor scrolls down to the card itself.
 * @param {HTMLElement} card
 */
var em_booking_checkout_dock_card = function( card ){
	if( !card || em_booking_checkout_docks.has( card ) || card.dataset.state !== 'open' || !window.IntersectionObserver || !window.matchMedia ) return;
	let narrow = window.matchMedia('(max-width: 640px)');
	let bar = document.createElement('div');
	bar.className = card.className + ' docked';
	bar.dataset.event = card.dataset.event;
	bar.dataset.state = card.dataset.state;
	bar.setAttribute('aria-hidden', 'true');
	bar.appendChild( card.querySelector('.em-booking-card-row').cloneNode( true ) );
	bar.querySelectorAll('a, button').forEach( el => el.setAttribute('tabindex', '-1') );
	document.body.appendChild( bar );
	let below = false;
	let update = function(){
		bar.classList.toggle('active', below && narrow.matches && !document.documentElement.classList.contains('em-checkout-overlay-open') && document.body.contains( card ));
	};
	let observer = new IntersectionObserver( function( entries ){
		entries.forEach( entry => below = !entry.isIntersecting && entry.boundingClientRect.top > 0 );
		update();
	});
	observer.observe( card );
	narrow.addEventListener('change', update);
	em_booking_checkout_docks.set( card, { bar : bar, observer : observer, update : update } );
};

var em_booking_checkout_undock_card = function( card ){
	let dock = em_booking_checkout_docks.get( card );
	if( !dock ) return;
	dock.observer.disconnect();
	dock.bar.remove();
	em_booking_checkout_docks.delete( card );
};

// a card's notice, such as a gateway's thank you after paying offsite, is brought into view once, since the card can sit far down the event page
var em_booking_checkout_card_notice_shown = false;
var em_booking_checkout_show_card_notice = function(){
	let notice = em_booking_checkout_card_notice_shown ? null : document.querySelector('.em-booking-card:not(.docked) .em-booking-card-notice');
	if( !notice ) return;
	em_booking_checkout_card_notice_shown = true;
	notice.scrollIntoView( { block : 'center', behavior : 'auto' } );
	em_checkout_focus( notice );
};
