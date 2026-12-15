/**
 * «Paga con CoDi» en el checkout de Bloques. Sin paso de compilación: usa los globales de WooCommerce.
 * El cobro se emite en la página de gracias, así que aquí solo se muestra el método y su descripción.
 */
( function () {
	'use strict';
	var registry = window.wc && window.wc.wcBlocksRegistry;
	var wcSettings = window.wc && window.wc.wcSettings;
	if ( ! registry || ! wcSettings ) {
		return;
	}
	var el = window.wp.element.createElement;
	var decode = window.wp.htmlEntities.decodeEntities;
	var data = wcSettings.getSetting( 'pey_codi_data', {} );
	var title = decode( data.title || 'Paga con CoDi' );

	var Label = function () {
		return el(
			'span',
			{ className: 'pey-codi-blocks-label' },
			data.icon ? el( 'img', { src: data.icon, alt: '', width: 28, height: 28 } ) : null,
			el( 'span', null, title )
		);
	};

	// Mismo marcado que el checkout clásico: tarjeta oscura con mosaico del teléfono y dos líneas.
	var phone = el(
		'svg',
		{ viewBox: '0 0 24 24', width: 22, height: 22, focusable: 'false' },
		el( 'rect', { x: 7, y: 2.75, width: 10, height: 18.5, rx: 2.6 } ),
		el( 'path', { d: 'M10.5 18h3' } )
	);

	var Content = function () {
		return el(
			'div',
			{ className: 'pey-codi-method pey-codi-blocks-description' },
			el( 'span', { className: 'pey-codi-method__tile', 'aria-hidden': 'true' }, phone ),
			el(
				'div',
				{ className: 'pey-codi-method__text' },
				data.description ? el( 'p', { className: 'pey-codi-method__desc' }, decode( data.description ) ) : null,
				data.next ? el( 'p', { className: 'pey-codi-method__next' }, decode( data.next ) ) : null
			)
		);
	};

	registry.registerPaymentMethod( {
		name: 'pey_codi',
		label: el( Label ),
		content: el( Content ),
		edit: el( Content ),
		canMakePayment: function () {
			return true;
		},
		ariaLabel: title,
		supports: { features: data.supports || [ 'products' ] },
	} );
} )();
