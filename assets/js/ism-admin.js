/**
 * ISM Dashboard — admin scripts (provider tests, manual syncs).
 */
( function () {
	'use strict';

	if ( typeof window.wp === 'undefined' || ! window.wp.apiFetch || typeof window.ISMDAdmin === 'undefined' ) {
		return;
	}

	var cfg = window.ISMDAdmin;

	function rest( path, options ) {
		return window.wp.apiFetch( Object.assign( {
			url: cfg.restUrl + path,
			headers: { 'X-WP-Nonce': cfg.nonce }
		}, options || {} ) );
	}

	document.querySelectorAll( '[data-ismd-provider]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var pid = btn.getAttribute( 'data-ismd-provider' );
			var out = document.querySelector( '[data-ismd-test-result="' + pid + '"]' );
			if ( ! out ) { return; }

			btn.disabled = true;
			out.textContent = cfg.i18n.testing;
			out.className = 'ismd-test-result';

			rest( 'admin/test-provider', { method: 'POST', data: { provider: pid } } )
				.then( function ( res ) {
					out.textContent = ( res.ok ? cfg.i18n.ok + ': ' : cfg.i18n.fail + ': ' ) + res.message;
					out.className = 'ismd-test-result ' + ( res.ok ? 'is-ok' : 'is-fail' );
				} )
				.catch( function ( err ) {
					out.textContent = cfg.i18n.fail + ': ' + ( err && err.message ? err.message : 'unknown error' );
					out.className = 'ismd-test-result is-fail';
				} )
				.finally( function () { btn.disabled = false; } );
		} );
	} );

	document.querySelectorAll( '[data-ismd-sync]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var job = btn.getAttribute( 'data-ismd-sync' );
			btn.disabled = true;
			var original = btn.textContent;
			btn.textContent = cfg.i18n.running;

			rest( 'admin/sync', { method: 'POST', data: { job: job } } )
				.then( function ( res ) {
					window.alert( cfg.i18n.ok + ' — ' + res.items + ' items' );
					window.location.reload();
				} )
				.catch( function ( err ) {
					window.alert( cfg.i18n.fail + ': ' + ( err && err.message ? err.message : 'unknown error' ) );
				} )
				.finally( function () {
					btn.disabled = false;
					btn.textContent = original;
				} );
		} );
	} );
} )();
