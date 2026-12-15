/**
 * Pantalla de ajustes: prueba de conexión con los datos del formulario.
 * El resultado se pinta con textContent.
 */
( function () {
	'use strict';
	var cfg = window.peyCodiAdmin;
	var btn = document.getElementById( 'pey-codi-test' );
	var out = document.getElementById( 'pey-codi-test-result' );
	var spin = document.getElementById( 'pey-codi-test-spinner' );
	if ( ! cfg || ! btn || ! out ) {
		return;
	}
	var status = document.getElementById( 'pey-codi-status' );
	var statusText = document.getElementById( 'pey-codi-status-text' );
	function setStatus( level ) {
		if ( ! status || ! statusText ) {
			return;
		}
		var dot = status.querySelector( '.pey-codi-admin__dot' );
		dot.className = 'pey-codi-admin__dot is-' + ( level === 'info' ? 'warn' : level );
		statusText.textContent = cfg.i18n[ level === 'ok' ? 'ok' : level === 'warn' ? 'warn' : 'bad' ];
	}
	function field( name ) {
		var f = document.getElementById( cfg.prefix + name );
		return f ? f.value : '';
	}
	function show( level, message, webhook ) {
		out.hidden = false;
		out.className = 'pey-codi-admin__result is-' + level;
		out.textContent = '';
		var p = document.createElement( 'p' );
		p.textContent = message;
		out.appendChild( p );
		if ( webhook ) {
			var q = document.createElement( 'p' );
			q.textContent = cfg.i18n.webhook + ' ';
			var c = document.createElement( 'code' );
			c.textContent = webhook;
			q.appendChild( c );
			out.appendChild( q );
		}
	}
	function run( silent ) {
		var body = new URLSearchParams();
		body.set( 'action', 'pey_codi_test_connection' );
		body.set( 'nonce', cfg.nonce );
		body.set( 'backend_url', field( 'backend_url' ) );
		body.set( 'merchant_id', field( 'merchant_id' ) );
		body.set( 'merchant_token', field( 'merchant_token' ) );
		btn.disabled = true;
		spin.classList.add( 'is-active' );
		if ( ! silent ) {
			show( 'info', cfg.i18n.testing );
		}
		window.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( r ) {
				if ( r && r.success ) {
					setStatus( r.data.level );
					if ( ! silent || r.data.level !== 'ok' ) {
						show( r.data.level, r.data.message, r.data.webhookUrl );
					}
				} else {
					setStatus( 'error' );
					show( 'error', ( r && r.data && r.data.message ) || cfg.i18n.failed );
				}
			} )
			.catch( function () {
				setStatus( 'error' );
				show( 'error', cfg.i18n.failed );
			} )
			.then( function () {
				btn.disabled = false;
				spin.classList.remove( 'is-active' );
			} );
	}
	btn.addEventListener( 'click', function () {
		run( false );
	} );
	if ( status && status.getAttribute( 'data-auto' ) === '1' ) {
		run( true );
	}
} )();
