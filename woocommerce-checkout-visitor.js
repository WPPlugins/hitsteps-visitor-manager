( function () {
	'use strict';

	/*
	 * Checkout block counterpart of the classic checkout's hidden _hs_uid_data
	 * field (5.99). getUID.php fills the visitor ID into a hidden field, which
	 * is passed to the Store API as checkout extension data, so the order
	 * keeps it and the staff New Order email can show the visitor's journey.
	 */
	var config = window.hitstepsWooCheckoutVisitor || {};
	var code = typeof config.code === 'string' && /^[A-Za-z0-9]{1,32}$/.test( config.code ) ? config.code : '';
	var field = null;
	var supplied = null;
	var attempts = 0;
	var timer = null;

	function visitorId() {
		var value = field ? String( field.value || '' ).replace( /^\s+|\s+$/g, '' ) : '';
		return /^[0-9]{1,18}$/.test( value ) && /[1-9]/.test( value ) ? value : '';
	}

	function requestVisitorId() {
		if ( visitorId() ) return;
		var script = document.createElement( 'script' );
		script.src = '//edgecdn.dev/api/getUID.php?code=' + encodeURIComponent( code );
		( document.head || document.body ).appendChild( script );
	}

	function supply() {
		attempts += 1;
		var uid = visitorId();
		try {
			var store = window.wp && window.wp.data ? window.wp.data.dispatch( 'wc/store/checkout' ) : null;
			// WooCommerce before 9.9 has only the __internal name for the same action.
			var setExtensionData = store && ( typeof store.setExtensionData === 'function' ? store.setExtensionData : store.__internalSetExtensionData );
			if ( typeof setExtensionData === 'function' && supplied !== uid ) {
				setExtensionData( 'hitsteps-visitor', { post_data: '1', uid: uid } );
				supplied = uid;
			}
		} catch ( error ) {}
		if ( ( uid && supplied === uid ) || attempts >= 60 ) {
			window.clearInterval( timer );
		}
	}

	function start() {
		if ( ! code || ! document.querySelector( '.wp-block-woocommerce-checkout, [data-block-name="woocommerce/checkout"]' ) ) return;
		field = document.createElement( 'input' );
		field.type = 'hidden';
		field.name = '_hs_uid_data';
		field.id = '_hs_data_uid_blocks';
		document.body.appendChild( field );
		// Install the interval first so an immediate success can clear it.
		timer = window.setInterval( supply, 500 );
		requestVisitorId();
		window.setTimeout( requestVisitorId, 1000 );
		window.setTimeout( requestVisitorId, 3000 );
		window.setTimeout( requestVisitorId, 9000 );
		supply();
	}

	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', start );
	else start();
}() );
