/**
 * Events Manager conversion tracking: reports bookings to the site's analytics and advertising tools as GA4 ecommerce events, always pushed to the dataLayer for Google Tag Manager, and sent to each destination the settings turn on through its adapter in em_conversion_tracking_destinations (classes/em-conversion-tracking.php).
 * - view_item for each event whose booking form or booking card the page shows, begin_checkout when its first places are chosen or its checkout opens, then with the booking_add reply add_payment_info for the payment method it was sent with, and purchase or generate_lead.
 * - A booking still waiting for an online payment is kept in localStorage and claimed from the server on later pages until it is paid, so a return from paying offsite counts it once.
 * - In the checkout's overlay frame, events go to the page framing it, where the site's tags are, which sends each one once.
 * - A destination the settings give a relay is sent the events it names through the site instead of its tag, see em_conversion_tracking_relay().
 * - em_conversion_tracking_send( events ) sends an add-on's own events the same way, and em_conversion_tracking_sent (detail.event) fires on the document for each one sent.
 * Settings come from EM_Conversion_Tracking. No jQuery.
 */

// the events sent from this page, by key, so the overlay's frame and the page framing it send each one once
var em_conversion_tracking_sent = {};
var em_conversion_tracking_storage = 'em_conversion_tracking_pending';
// a booking waiting for its payment is claimed again after these many seconds while the visitor stays on the page, and on every later page for a day
var em_conversion_tracking_retries = [ 4, 10, 30, 60 ];

/**
 * Whether this document is the checkout served framed in the overlay (see events-manager-checkout.js), whose events belong to the page framing it.
 * @return {boolean}
 */
var em_conversion_tracking_is_framed = function(){
	let framed;
	try {
		framed = window.self !== window.top;
	} catch( e ) {
		framed = true;
	}
	return framed && document.documentElement.classList.contains('framed') && document.body !== null && document.body.classList.contains('em-checkout-page');
};

/**
 * Sends events to the site's tags, or to the page framing the checkout. Each goes once per page, keyed by its id, or by its name and the key it names (such as its event).
 * @param {Object[]} events each with 'event' (the GA4 name), 'params', and 'id' or 'key'
 */
var em_conversion_tracking_send = function( events ){
	if( !Array.isArray( events ) || !events.length ) return;
	if( em_conversion_tracking_is_framed() ){
		let message = { type : 'em_conversion_tracking', events : events };
		if( typeof em_checkout_post === 'function' ){
			em_checkout_post( message );
		} else {
			try {
				window.parent.postMessage( Object.assign( { source : 'em-checkout' }, message ), window.location.origin );
			} catch( e ) {}
		}
		return;
	}
	events.forEach( function( event ){
		if( !event || !event.event ) return;
		let key = event.id ? event.id : event.event + ':' + ( event.key || '' );
		if( em_conversion_tracking_sent[ key ] ) return;
		em_conversion_tracking_sent[ key ] = true;
		em_conversion_tracking_push( event );
	});
};

/**
 * Hands one event to the dataLayer, then to each enabled destination: through the site for one that relays it, to its tag when the page has it, or kept for a destination whose tag is still to be added.
 * @param {Object} event
 */
var em_conversion_tracking_push = function( event ){
	let params = event.params || {};
	window.dataLayer = window.dataLayer || [];
	// clears the previous event's ecommerce object, as Google asks for ecommerce events pushed one after another
	window.dataLayer.push( { ecommerce : null } );
	let layer = { event : event.event, ecommerce : params };
	if( event.id ) layer.event_id = event.id;
	window.dataLayer.push( layer );
	let destinations = em_conversion_tracking_settings();
	let relays = {};
	Object.keys( destinations ).forEach( function( id ){
		let relay = destinations[ id ] ? destinations[ id ].relay : null;
		if( relay && relay.url && Array.isArray( relay.events ) && relay.events.indexOf( event.event ) !== -1 ){
			relays[ relay.url ] = ( relays[ relay.url ] || [] ).concat( id );
		} else if( em_conversion_tracking_waiting[ id ] ){
			em_conversion_tracking_waiting[ id ].push( event );
		} else if( em_conversion_tracking_destinations[ id ] && destinations[ id ] ){
			em_conversion_tracking_deliver( em_conversion_tracking_destinations[ id ], destinations[ id ], event );
		}
	});
	Object.keys( relays ).forEach( url => em_conversion_tracking_relay( url, relays[ url ], event ) );
	document.dispatchEvent( new CustomEvent( 'em_conversion_tracking_sent', { detail : { event : event } } ) );
};

/* ------------------------------------------------------------------------------------------------------------------
* Destinations
* ------------------------------------------------------------------------------------------------------------------ */

/**
 * Adapters for the places events go besides the dataLayer, by the id of a destination in the settings (classes/conversion-tracking/destination.php). Only those the settings enable, as EM_Conversion_Tracking.destinations, are used, each with its consent category, the tag to add, the GA4 names of the events its server sends it itself (server), which the browser then leaves out, and the relay that takes some of its events instead of its tag (relay: url and the GA4 names of its events). Each adapter has:
 * - ready( settings ): whether the page has the destination's tag, so it can be sent events now and its tag is not added again
 * - send( name, params, event, settings ): sends one event, named as GA4 names it, with its GA4 parameters; event.id is the ID a server copy of the same event shares
 * - load( tag, settings ): adds the destination's tag for the details its settings give, returning the script element it adds
 * Add-ons add their own before the document's DOMContentLoaded.
 */
var em_conversion_tracking_destinations = {};

/**
 * The destinations the settings enable, by id, each with its consent category and the tag to add when it is to be added.
 * @return {Object}
 */
var em_conversion_tracking_settings = function(){
	return typeof EM_Conversion_Tracking !== 'undefined' && EM_Conversion_Tracking.destinations ? EM_Conversion_Tracking.destinations : {};
};

// events for each destination whose tag is to be added, from the moment this script runs, since a booking form can send view_item before the tags are added; sent once the tag is ready, see em_conversion_tracking_load()
var em_conversion_tracking_waiting = {};
Object.keys( em_conversion_tracking_settings() ).forEach( function( id ){
	if( em_conversion_tracking_settings()[ id ] && em_conversion_tracking_settings()[ id ].tag ){
		em_conversion_tracking_waiting[ id ] = [];
	}
});

/**
 * Sends one event to a destination when its tag is ready, so a broken tag stops nothing else. An event the server sends the destination itself is left out, since a destination that can't match the two copies would count it twice.
 * @param {Object} adapter
 * @param {Object} settings
 * @param {Object} event
 */
var em_conversion_tracking_deliver = function( adapter, settings, event ){
	if( Array.isArray( settings.server ) && settings.server.indexOf( event.event ) !== -1 ) return;
	try {
		if( typeof adapter.send === 'function' && adapter.ready( settings ) ){
			adapter.send( event.event, Object.assign( {}, event.params || {} ), event, settings );
		}
	} catch( e ) {}
};

/**
 * Sends one event to the site for the destinations that relay it there, as the Conversion Tracking add-on has it, which sends it on to each from the server, since blockers stop requests to the platforms but not to the site, and the request carries the visitor's own cookies, IP and browser. Sent as a beacon, which outlives the page, or a fetch kept alive past it, as raw JSON the site reads from the request body.
 * @param {string} url the relay's address
 * @param {string[]} destinations the ids of the destinations it sends the event to
 * @param {Object} event with the booking and token its claim names (claim), for a converted booking's event
 */
var em_conversion_tracking_relay = function( url, destinations, event ){
	let data = {
		event : event.event,
		params : event.params || {},
		destinations : destinations,
		url : window.location.href,
		referrer : document.referrer,
	};
	if( event.id ) data.id = event.id;
	if( event.claim && event.claim.booking_id && event.claim.token ){
		data.booking_id = event.claim.booking_id;
		data.token = event.claim.token;
	}
	let body = JSON.stringify( data );
	try {
		if( typeof navigator.sendBeacon === 'function' && navigator.sendBeacon( url, body ) ) return;
	} catch( e ) {}
	if( typeof window.fetch === 'function' ){
		window.fetch( url, { method : 'POST', body : body, credentials : 'same-origin', keepalive : true } ).catch( function(){} );
	}
};

/**
 * Adds the tag of each enabled destination the settings ask for, once the visitor consents to its category, unless the page already has it, then sends it the events kept for it: at once when its tag queues calls until its script loads, otherwise once the script has loaded.
 */
var em_conversion_tracking_load = function(){
	let destinations = em_conversion_tracking_settings();
	Object.keys( destinations ).forEach( function( id ){
		let settings = destinations[ id ];
		let adapter = em_conversion_tracking_destinations[ id ];
		if( !settings || !settings.tag ) return;
		let flush = function(){
			let waiting = em_conversion_tracking_waiting[ id ] || [];
			delete em_conversion_tracking_waiting[ id ];
			if( adapter ) waiting.forEach( event => em_conversion_tracking_deliver( adapter, settings, event ) );
		};
		if( !adapter || typeof adapter.load !== 'function' || adapter.ready( settings ) ){
			flush();
			return;
		}
		em_conversion_tracking_consent( settings.consent || 'marketing', function(){
			let script = null;
			if( !adapter.ready( settings ) ){
				try {
					script = adapter.load( settings.tag, settings );
				} catch( e ) {}
			}
			if( script && !adapter.ready( settings ) ){
				script.addEventListener( 'load', flush );
				script.addEventListener( 'error', flush );
			} else {
				flush();
			}
		});
	});
};

/**
 * Adds a script to the page.
 * @param {string} src
 * @param {Object} data its data attributes, by their dataset name
 * @return {HTMLScriptElement}
 */
var em_conversion_tracking_script = function( src, data = {} ){
	let script = document.createElement('script');
	script.async = true;
	script.src = src;
	Object.keys( data ).forEach( key => { script.dataset[ key ] = data[ key ]; } );
	document.head.appendChild( script );
	return script;
};

/**
 * An event's parameters flattened for analytics that take plain properties: its value and currency, transaction, payment method, places and event name.
 * @param {Object} params
 * @return {Object}
 */
var em_conversion_tracking_properties = function( params ){
	let items = Array.isArray( params.items ) ? params.items : [];
	let props = {};
	if( 'value' in params ) props.value = Number( params.value ) || 0;
	if( params.currency ) props.currency = params.currency;
	if( params.transaction_id ) props.transaction_id = String( params.transaction_id );
	if( params.payment_type ) props.payment_type = params.payment_type;
	if( items.length ){
		props.places = items.reduce( ( total, item ) => total + ( item.quantity || 1 ), 0 );
		props.event = items[0].item_name;
	}
	return props;
};

// Tag Manager gets every event from the dataLayer, so its adapter only adds the container
em_conversion_tracking_destinations.gtm = {
	ready : function( settings ){
		let id = settings && settings.tag ? settings.tag.id : '';
		return !!( window.google_tag_manager && ( !id || window.google_tag_manager[ id ] ) ) || !!document.querySelector( 'script[src*="googletagmanager.com/gtm.js?id=' + id + '"]' );
	},
	load : function( tag ){
		window.dataLayer = window.dataLayer || [];
		window.dataLayer.push( { 'gtm.start' : new Date().getTime(), event : 'gtm.js' } );
		return em_conversion_tracking_script( 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent( tag.id ) );
	},
};

em_conversion_tracking_destinations.ga4 = {
	ready : () => typeof window.gtag === 'function',
	send : function( name, params ){
		window.gtag( 'event', name, params );
	},
	// the Google tag's own snippet
	load : function( tag ){
		window.dataLayer = window.dataLayer || [];
		window.gtag = function(){ window.dataLayer.push( arguments ); };
		window.gtag( 'js', new Date() );
		window.gtag( 'config', tag.id );
		return em_conversion_tracking_script( 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent( tag.id ) );
	},
};

em_conversion_tracking_destinations.meta = {
	events : {
		view_item : 'ViewContent',
		add_to_cart : 'AddToCart',
		begin_checkout : 'InitiateCheckout',
		add_payment_info : 'AddPaymentInfo',
		purchase : 'Purchase',
		generate_lead : 'Lead',
	},
	ready : () => typeof window.fbq === 'function',
	// with the event's ID, so Meta counts the copy the server sends once
	send : function( name, params, event ){
		let meta_event = em_conversion_tracking_destinations.meta.events[ name ];
		if( !meta_event ) return;
		let data = em_conversion_tracking_meta_data( params );
		if( event.id ){
			window.fbq( 'track', meta_event, data, { eventID : event.id } );
		} else {
			window.fbq( 'track', meta_event, data );
		}
	},
	// Meta's base code, which queues calls until fbevents.js loads
	load : function( tag ){
		let fbq = window.fbq = function(){
			fbq.callMethod ? fbq.callMethod.apply( fbq, arguments ) : fbq.queue.push( arguments );
		};
		if( !window._fbq ) window._fbq = fbq;
		fbq.push = fbq;
		fbq.loaded = true;
		fbq.version = '2.0';
		fbq.queue = [];
		let script = em_conversion_tracking_script( 'https://connect.facebook.net/en_US/fbevents.js' );
		fbq( 'init', tag.id );
		fbq( 'track', 'PageView' );
		return script;
	},
};

// Umami's revenue report reads the revenue and currency properties
em_conversion_tracking_destinations.umami = {
	ready : () => !!window.umami && typeof window.umami.track === 'function',
	send : function( name, params ){
		let props = em_conversion_tracking_properties( params );
		if( name === 'purchase' ) props.revenue = props.value || 0;
		window.umami.track( name, props );
	},
	load : function( tag ){
		return em_conversion_tracking_script( tag.src, { websiteId : tag.id } );
	},
};

em_conversion_tracking_destinations.plausible = {
	ready : () => typeof window.plausible === 'function',
	send : function( name, params ){
		let props = em_conversion_tracking_properties( params );
		let options = { props : props };
		if( name === 'purchase' && props.value > 0 && props.currency ){
			options.revenue = { amount : props.value, currency : props.currency };
		}
		window.plausible( name, options );
	},
	// Plausible's snippet, which queues calls until its script loads; the domain is only read by its older script.js
	load : function( tag ){
		window.plausible = window.plausible || function(){ ( window.plausible.q = window.plausible.q || [] ).push( arguments ); };
		window.plausible.init = window.plausible.init || function( options ){ window.plausible.o = options || {}; };
		window.plausible.init();
		return em_conversion_tracking_script( tag.src, { domain : window.location.hostname } );
	},
};

// a purchase is a Matomo ecommerce order (Matomo counts an order ID once), anything else an event in the Bookings category
em_conversion_tracking_destinations.matomo = {
	ready : () => !!window._paq && typeof window._paq.push === 'function',
	send : function( name, params ){
		let props = em_conversion_tracking_properties( params );
		if( name === 'purchase' && props.transaction_id ){
			( Array.isArray( params.items ) ? params.items : [] ).forEach( function( item ){
				window._paq.push( [ 'addEcommerceItem', String( item.item_id ), item.item_name + ( item.item_variant ? ' - ' + item.item_variant : '' ), item.item_category || '', Number( item.price ) || 0, item.quantity || 1 ] );
			});
			window._paq.push( [ 'trackEcommerceOrder', props.transaction_id, props.value || 0, ( props.value || 0 ) - ( Number( params.tax ) || 0 ), Number( params.tax ) || 0 ] );
		} else {
			window._paq.push( [ 'trackEvent', 'Bookings', name, props.event || '', props.value || 0 ] );
		}
	},
	// Matomo's tracking code, whose _paq queue its script reads once loaded
	load : function( tag ){
		let paq = window._paq = window._paq || [];
		paq.push( [ 'trackPageView' ] );
		paq.push( [ 'enableLinkTracking' ] );
		paq.push( [ 'setTrackerUrl', tag.url + 'matomo.php' ] );
		paq.push( [ 'setSiteId', String( tag.site_id ) ] );
		return em_conversion_tracking_script( tag.url + 'matomo.js' );
	},
};

// Fathom takes a value in cents
em_conversion_tracking_destinations.fathom = {
	ready : () => !!window.fathom && typeof window.fathom.trackEvent === 'function',
	send : function( name, params ){
		let props = em_conversion_tracking_properties( params );
		window.fathom.trackEvent( name, name === 'purchase' && props.value > 0 ? { _value : Math.round( props.value * 100 ) } : {} );
	},
	load : function( tag ){
		return em_conversion_tracking_script( 'https://cdn.usefathom.com/script.js', { site : tag.id } );
	},
};

/**
 * An event's GA4 parameters as Meta's standard parameters.
 * @param {Object} params
 * @return {Object}
 */
var em_conversion_tracking_meta_data = function( params ){
	let items = Array.isArray( params.items ) ? params.items : [];
	let data = {
		content_type : 'product',
		content_ids : items.map( item => String( item.item_id ) ),
		contents : items.map( item => ( { id : String( item.item_id ), quantity : item.quantity || 1, item_price : item.price } ) ),
		num_items : items.reduce( ( total, item ) => total + ( item.quantity || 1 ), 0 ),
	};
	if( items.length && items[0].item_name ) data.content_name = items[0].item_name;
	if( 'value' in params ) data.value = params.value;
	if( params.currency ) data.currency = params.currency;
	if( params.transaction_id ) data.order_id = params.transaction_id;
	return data;
};

/* ------------------------------------------------------------------------------------------------------------------
* Bookings and claims
* ------------------------------------------------------------------------------------------------------------------ */

/**
 * Sends what a booking reply reports: its events, and keeps its pending bookings to claim once paid.
 * @param {Object} tracking the reply's 'tracking'
 */
var em_conversion_tracking_reply = function( tracking ){
	if( !tracking ) return;
	em_conversion_tracking_send( tracking.events );
	if( Array.isArray( tracking.pending ) && tracking.pending.length ){
		em_conversion_tracking_add_pending( tracking.pending );
		em_conversion_tracking_retries.forEach( seconds => setTimeout( em_conversion_tracking_claim, seconds * 1000 ) );
	}
};

/**
 * The bookings this browser made that are still waiting for their payment, dropping any kept for over a day.
 * @return {Object[]} each with booking_id, token and expires
 */
var em_conversion_tracking_get_pending = function(){
	try {
		let pending = JSON.parse( window.localStorage.getItem( em_conversion_tracking_storage ) || '[]' );
		return Array.isArray( pending ) ? pending.filter( claim => claim && claim.booking_id && claim.token && claim.expires > Date.now() ) : [];
	} catch( e ) {
		return [];
	}
};

var em_conversion_tracking_set_pending = function( pending ){
	try {
		if( pending.length ){
			window.localStorage.setItem( em_conversion_tracking_storage, JSON.stringify( pending ) );
		} else {
			window.localStorage.removeItem( em_conversion_tracking_storage );
		}
	} catch( e ) {}
};

var em_conversion_tracking_add_pending = function( claims ){
	let pending = em_conversion_tracking_get_pending();
	claims.forEach( function( claim ){
		pending = pending.filter( kept => Number( kept.booking_id ) !== Number( claim.booking_id ) );
		pending.push( { booking_id : claim.booking_id, token : claim.token, expires : Date.now() + 86400000 } );
	});
	em_conversion_tracking_set_pending( pending );
};

// the claim being made, so retries and page events never claim twice at once
var em_conversion_tracking_claiming = null;

/**
 * Claims the conversions of this browser's bookings that have been paid since, sending what comes back and forgetting the bookings the server says are done.
 * @return {Promise}
 */
var em_conversion_tracking_claim = function(){
	let pending = em_conversion_tracking_get_pending();
	if( !pending.length || em_conversion_tracking_claiming || typeof EM_Conversion_Tracking === 'undefined' ) {
		return em_conversion_tracking_claiming || Promise.resolve();
	}
	let body = new URLSearchParams( {
		action : EM_Conversion_Tracking.action,
		bookings : JSON.stringify( pending.map( claim => ( { booking_id : claim.booking_id, token : claim.token } ) ) ),
	} );
	em_conversion_tracking_claiming = fetch( EM_Conversion_Tracking.ajaxurl, { method : 'POST', body : body, credentials : 'same-origin' } ).then( function( response ){
		return response.ok ? response.json() : Promise.reject( response );
	}).then( function( reply ){
		let done = Array.isArray( reply.done ) ? reply.done.map( Number ) : [];
		em_conversion_tracking_set_pending( em_conversion_tracking_get_pending().filter( claim => done.indexOf( Number( claim.booking_id ) ) === -1 ) );
		em_conversion_tracking_send( reply.events );
	}).catch( function(){} ).finally( function(){
		em_conversion_tracking_claiming = null;
	});
	return em_conversion_tracking_claiming;
};

/* ------------------------------------------------------------------------------------------------------------------
* Viewing an event and starting to book it
* ------------------------------------------------------------------------------------------------------------------ */

/**
 * What the page says about the event a booking form or booking card is for: the data printed in the form, or with the footer for a card.
 * @param {HTMLElement} el a booking form or card
 * @return {Object|null} event_id, currency, value and items
 */
var em_conversion_tracking_get_data = function( el ){
	let json = null;
	let script = el.querySelector('script.em-conversion-tracking-item');
	if( script ){
		json = script.textContent;
	} else if( el.matches('.em-booking-card') ){
		let cards = document.getElementById('em-conversion-tracking-cards');
		try {
			let data = cards ? JSON.parse( cards.textContent )[ el.getAttribute('data-event') ] : null;
			return data || null;
		} catch( e ) {
			return null;
		}
	}
	try {
		return json ? JSON.parse( json ) : null;
	} catch( e ) {
		return null;
	}
};

/**
 * Sends a step of booking an event, once per page for that event.
 * @param {string} name the GA4 event name
 * @param {HTMLElement} el the event's booking form or card
 * @param {Object} params added to the event's currency, value and items
 */
var em_conversion_tracking_step = function( name, el, params = {} ){
	let data = el ? em_conversion_tracking_get_data( el ) : null;
	if( !data ) return;
	em_conversion_tracking_send( [ {
		event : name,
		key : data.event_id,
		params : Object.assign( { currency : data.currency, value : data.value, items : data.items }, params ),
	} ] );
};

var em_conversion_tracking_view = function( container ){
	container.querySelectorAll('form.em-booking-form, .em-booking-card[data-event]').forEach( el => em_conversion_tracking_step( 'view_item', el ) );
};

/**
 * Sends begin_checkout for a booking form the visitor has used, once it has places chosen, valued at its total so far.
 * @param {HTMLFormElement} form
 */
var em_conversion_tracking_begin = function( form ){
	if( !form || !form.em_conversion_tracking_used ) return;
	let intent = form.querySelector('input.em-booking-intent');
	if( !intent ){
		em_conversion_tracking_step( 'begin_checkout', form );
	} else if( Number( intent.dataset.spaces ) > 0 ){
		em_conversion_tracking_step( 'begin_checkout', form, { value : Number( intent.dataset.amount ) || 0 } );
	}
};

/* ------------------------------------------------------------------------------------------------------------------
* Consent
* ------------------------------------------------------------------------------------------------------------------ */

/**
 * Runs a callback once the visitor consents to a category, as a WP Consent API plugin says, or at once on a site without one.
 * @param {string} category statistics or marketing
 * @param {Function} callback
 */
var em_conversion_tracking_consent = function( category, callback ){
	if( typeof window.wp_has_consent !== 'function' || window.wp_has_consent( category ) ){
		callback();
		return;
	}
	let listener = function(){
		if( window.wp_has_consent( category ) ){
			document.removeEventListener( 'wp_listen_for_consent_change', listener );
			callback();
		}
	};
	document.addEventListener( 'wp_listen_for_consent_change', listener );
};

/* ------------------------------------------------------------------------------------------------------------------
* Listeners
* ------------------------------------------------------------------------------------------------------------------ */

/**
 * Sends what a booking reply reports, after add_payment_info for the payment method it was sent with when there was something to pay (Pro prints its payment methods on a free event's form too).
 * @param {HTMLFormElement|null} form
 * @param {Object|null} response the booking_add reply
 */
var em_conversion_tracking_booked = function( form, response ){
	if( !response || !( response.success || response.result ) ) return;
	let tracking = response.tracking || {};
	let paid = ( Array.isArray( tracking.pending ) && tracking.pending.length > 0 ) || ( Array.isArray( tracking.events ) && tracking.events.some( event => event && event.event === 'purchase' && event.params && Number( event.params.value ) > 0 ) );
	if( paid && form && form.em_conversion_tracking_gateway ){
		em_conversion_tracking_step( 'add_payment_info', form, { payment_type : form.em_conversion_tracking_gateway } );
	}
	em_conversion_tracking_reply( response.tracking );
};

document.addEventListener('em_booking_success', function( e ){
	if( e.detail && e.detail.response ){
		em_conversion_tracking_booked( e.target instanceof HTMLElement ? e.target.closest('form.em-booking-form') : null, e.detail.response );
	}
});

// A payment method that takes payment in the page (Pro's gateways.js) takes the submit over before it bubbles, and hands the booking_add reply to em_gateway_payment_{gateway}, after which the page can leave to confirm the payment before em_booking_success ever fires. So the method is noted in the capture phase, and the reply read from that event too.
document.addEventListener('submit', function( e ){
	let form = e.target instanceof HTMLElement && e.target.matches('form.em-booking-form') ? e.target : null;
	if( !form ) return;
	let gateway = form.querySelector('input[name="gateway"]:checked, select[name="gateway"], input[type="hidden"][name="gateway"]');
	form.em_conversion_tracking_gateway = gateway && gateway.value ? gateway.value : '';
	if( form.em_conversion_tracking_payment ){
		form.removeEventListener( form.em_conversion_tracking_payment.type, form.em_conversion_tracking_payment.listener );
		form.em_conversion_tracking_payment = null;
	}
	if( form.em_conversion_tracking_gateway ){
		let type = 'em_gateway_payment_' + form.em_conversion_tracking_gateway;
		let listener = e => em_conversion_tracking_booked( form, e.detail ? e.detail.result : null );
		form.addEventListener( type, listener, { once : true } );
		form.em_conversion_tracking_payment = { type : type, listener : listener };
	}
}, true);

document.addEventListener('em_booking_form_loaded', function( e ){
	if( e.target instanceof HTMLElement && e.target.matches('form.em-booking-form') ){
		em_conversion_tracking_step( 'view_item', e.target );
	}
});

// a form's intent changes once the places chosen reach the server, after the change that chose them
document.addEventListener('em_booking_intent_updated', function( e ){
	if( e.target instanceof HTMLElement ){
		em_conversion_tracking_begin( e.target.closest('form.em-booking-form') );
	}
});

// the payment method a form opens with is chosen by script (Pro's gateways.js triggers a change on it), so only the form's other fields show the visitor using it
document.addEventListener('change', function( e ){
	let form = e.target instanceof HTMLElement ? e.target.closest('form.em-booking-form') : null;
	if( !form || e.target.matches('[name="gateway"]') ) return;
	form.em_conversion_tracking_used = true;
	em_conversion_tracking_begin( form );
});

document.addEventListener('em_checkout_overlay_opened', function( e ){
	let card = e.detail && e.detail.trigger instanceof HTMLElement ? e.detail.trigger.closest('.em-booking-card[data-event]') : null;
	if( card ){
		em_conversion_tracking_step( 'begin_checkout', card );
	}
});

document.addEventListener('em_checkout_overlay_message', function( e ){
	let message = e.detail ? e.detail.message : null;
	if( message && message.type === 'em_conversion_tracking' ){
		em_conversion_tracking_send( message.events );
	}
});

var em_conversion_tracking_init = function(){
	if( !em_conversion_tracking_is_framed() ){
		em_conversion_tracking_load();
	}
	em_conversion_tracking_view( document );
	em_conversion_tracking_claim();
};

if( document.readyState === 'loading' ){
	document.addEventListener( 'DOMContentLoaded', em_conversion_tracking_init );
} else {
	em_conversion_tracking_init();
}
