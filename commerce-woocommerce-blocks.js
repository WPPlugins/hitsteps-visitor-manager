( function () {
	'use strict';

	var stopped = false;
	var attempts = 0;
	var timer = null;

	function boundedReference( value, maximum ) {
		value = typeof value === 'string' ? value.trim() : '';
		return value && value.length <= maximum && /^[#A-Za-z0-9][#A-Za-z0-9._:/#-]*$/.test( value ) ? value : '';
	}

	function registerData() {
		if ( stopped ) return;
		attempts += 1;
		var config = window.hitstepsCommerceWoo || {};
		var checkout = boundedReference( config.checkoutReference, 191 );
		var journey = '';
		try {
			journey = boundedReference( window.sessionStorage.getItem( '_HS_commerce_journey_v1' ) || '', 96 );
		} catch ( error ) {}
		try {
			var store = window.wp && window.wp.data ? window.wp.data.dispatch( 'wc/store/checkout' ) : null;
			if ( checkout && store && typeof store.setExtensionData === 'function' ) {
				store.setExtensionData( 'hitsteps-commerce', {
					checkout_reference: checkout,
					journey_reference: journey
				} );
				// The tracker may load after Blocks. Keep retrying the missing
				// journey, while already supplying Woo's checkout reference.
				if ( journey ) {
					stopped = true;
					if ( timer ) window.clearInterval( timer );
				}
				// The browser adapter owns checkout events, using this same
				// server reference. Do not emit a duplicate start here.
			}
		} catch ( storeError ) {}
		if ( attempts >= 60 && timer ) {
			window.clearInterval( timer );
			stopped = true;
		}
	}

	timer = window.setInterval( registerData, 500 );
	window.hitstepsWooCommerceBridge = window.hitstepsWooCommerceBridge || {};
	window.hitstepsWooCommerceBridge.refreshCheckoutLinkage = function () {
		stopped = false;
		registerData();
	};
	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', registerData );
	else registerData();
}() );
