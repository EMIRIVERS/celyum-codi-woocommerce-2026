/**
 * Panel de pago CoDi en la página de gracias.
 * Estados: elegir, cargando, solicitud al celular, QR, pagado, vencido y error.
 * Todo el texto dinámico se inserta con textContent (nunca innerHTML).
 *
 * Movimiento: una sola cosa se mueve a la vez y nada hace esperar. Al elegir un método se pinta de
 * inmediato el esqueleto del estado siguiente (mismo alto), así la respuesta del servidor solo
 * rellena y no empuja el layout. Solo se animan transform y opacity (CSS en pey-codi.css).
 *
 * Lenguaje visual (6-dic): tarjeta oscura de vidrio. Elegir es una lista de filas con mosaico
 * circular, título, descripción y radio; las esperas repiten el monto grande y el estado va en píldora.
 */
( function () {
	'use strict';
	var cfg = window.peyCodiConfig;
	var root = document.getElementById( 'pey-codi-panel' );
	if ( ! cfg || ! root ) {
		return;
	}
	var body = root.querySelector( '.pey-codi__body' );
	var t = cfg.i18n;
	var POLL_MS = 4000;
	var pollTimer = null;
	var tickTimer = null;
	var hint = null;
	var skew = 0; // segundos: reloj del servidor menos reloj del navegador
	var view = 0; // sube en cada cambio de pantalla: una respuesta tardía de otra pantalla se ignora
	var NS = 'http://www.w3.org/2000/svg';
	var totalNode = root.querySelector( '.pey-codi__total strong' );
	var amount = totalNode ? totalNode.textContent.trim() : '';
	var choice = 'push'; // fila marcada en «Elegir»; se recuerda al volver
	var shown = false; // la primera vez no se mueve el foco (la página apenas cargó)
	var typed = null; // lo que escribió la persona, para no reemplazarlo al marcar un error

	function el( tag, attrs, text ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			node.setAttribute( k, attrs[ k ] );
		} );
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function svg( cls, markup, box ) {
		var s = document.createElementNS( NS, 'svg' );
		s.setAttribute( 'viewBox', box || '0 0 52 52' );
		s.setAttribute( 'class', cls );
		s.setAttribute( 'aria-hidden', 'true' );
		markup.forEach( function ( m ) {
			var n = document.createElementNS( NS, m.tag );
			Object.keys( m.attrs ).forEach( function ( k ) {
				n.setAttribute( k, m.attrs[ k ] );
			} );
			s.appendChild( n );
		} );
		return s;
	}

	function check() {
		return svg( 'pey-codi__check', [
			{ tag: 'circle', attrs: { cx: 26, cy: 26, r: 24 } },
			{ tag: 'path', attrs: { d: 'M15 27l8 8 14-16' } },
		] );
	}

	// Íconos de trazo (24×24) para los mosaicos circulares.
	var ICONS = {
		push: [
			{ tag: 'rect', attrs: { x: 7, y: 2.75, width: 10, height: 18.5, rx: 2.6 } },
			{ tag: 'path', attrs: { d: 'M10.5 18h3' } },
		],
		qr: [
			{ tag: 'rect', attrs: { x: 3.5, y: 3.5, width: 6.5, height: 6.5, rx: 1.6 } },
			{ tag: 'rect', attrs: { x: 14, y: 3.5, width: 6.5, height: 6.5, rx: 1.6 } },
			{ tag: 'rect', attrs: { x: 3.5, y: 14, width: 6.5, height: 6.5, rx: 1.6 } },
			{ tag: 'path', attrs: { d: 'M14 14h2.5v2.5M20.5 14v.01M14 20.5h.01M18 18h2.5v2.5h-2.5' } },
		],
		link: [
			{ tag: 'rect', attrs: { x: 2.75, y: 5.25, width: 18.5, height: 13.5, rx: 2.8 } },
			{ tag: 'path', attrs: { d: 'M2.75 9.75h18.5M6.5 15h3.5' } },
		],
		expired: [
			{ tag: 'circle', attrs: { cx: 12, cy: 12, r: 8.75 } },
			{ tag: 'path', attrs: { d: 'M12 7.5V12l3 2' } },
		],
		error: [
			{ tag: 'circle', attrs: { cx: 12, cy: 12, r: 8.75 } },
			{ tag: 'path', attrs: { d: 'M12 7.75v5M12 16.25v.01' } },
		],
	};

	function icon( name ) {
		return svg( 'pey-codi__icon', ICONS[ name ], '0 0 24 24' );
	}

	function tile( name, extra ) {
		var node = el( 'span', { 'class': 'pey-codi__tile' + ( extra ? ' ' + extra : '' ), 'aria-hidden': 'true' } );
		node.appendChild( icon( name ) );
		return node;
	}

	// El monto con «MXN» pequeño: copia del que pintó el servidor (marcado ya escapado en PHP).
	function money( cls ) {
		var p = el( 'p', { 'class': cls } );
		if ( totalNode ) {
			Array.prototype.forEach.call( totalNode.childNodes, function ( n ) {
				p.appendChild( n.cloneNode( true ) );
			} );
		} else {
			p.textContent = amount;
		}
		return p;
	}

	// Un cambio que no viene de un toque (pagado, vencido, error) conserva el alto: la página no salta.
	function hold() {
		root.style.minHeight = root.offsetHeight + 'px';
	}

	function release() {
		root.style.minHeight = '';
	}

	// Cambia de estado; el contenido nuevo entra con un fundido corto (220 ms) solo si el estado cambió.
	// quiet: el esqueleto ya está en pantalla y solo se completa, no se vuelve a animar entero.
	function setState( s, method, quiet ) {
		var prev = root.getAttribute( 'data-state' );
		root.setAttribute( 'data-state', s );
		if ( method ) {
			root.setAttribute( 'data-method', method );
		} else if ( 'loading' !== s ) {
			root.removeAttribute( 'data-method' );
		}
		if ( prev !== s && 'paid' !== s && ! quiet ) {
			body.classList.remove( 'is-entering' );
			void body.offsetWidth; // reinicia la animación de entrada
			body.classList.add( 'is-entering' );
		}
	}

	function api( path, options ) {
		options = options || {};
		var headers = { 'X-WP-Nonce': cfg.nonce };
		if ( options.body ) {
			headers[ 'Content-Type' ] = 'application/json';
		}
		return window.fetch( cfg.restUrl + path, {
			method: options.method || 'GET',
			headers: headers,
			credentials: 'same-origin',
			body: options.body ? JSON.stringify( options.body ) : undefined,
		} ).then( function ( res ) {
			return res.json().then( function ( data ) {
				if ( ! res.ok ) {
					var err = new Error( data && data.message ? data.message : t.error );
					err.status = res.status;
					throw err;
				}
				return data;
			} );
		} );
	}

	function stopTimers() {
		window.clearTimeout( pollTimer );
		window.clearInterval( tickTimer );
	}

	function clear() {
		stopTimers();
		view++;
		body.removeAttribute( 'aria-busy' );
		while ( body.firstChild ) {
			body.removeChild( body.firstChild );
		}
	}

	function heading( text ) {
		// tabindex -1: al cambiar de estado el foco pasa al título y el lector de pantalla lo anuncia.
		var h = el( 'h3', { 'class': 'pey-codi__title', tabindex: '-1' }, text );
		window.setTimeout( function () {
			if ( h.parentNode ) {
				h.focus( { preventScroll: true } );
			}
		}, 0 );
		return h;
	}

	function button( text, cls, onClick ) {
		var b = el( 'button', { type: 'button', 'class': cls }, text );
		b.addEventListener( 'click', onClick );
		return b;
	}

	/* ---------- Elegir cómo pagar ---------- */
	function showChoices( errorMessage ) {
		clear();
		release();
		setState( 'choose' );
		var options = [
			{ id: 'push', title: t.optPush, desc: t.optPushDesc, cta: t.push },
			{ id: 'qr', title: t.optQr, desc: t.optQrDesc, cta: t.qr },
		];
		if ( cfg.allowLink ) {
			options.push( { id: 'link', title: t.optLink, desc: t.optLinkDesc, cta: t.link } );
		}
		if ( ! options.some( function ( o ) { return o.id === choice; } ) ) {
			choice = 'push';
		}
		var form = el( 'form', { 'class': 'pey-codi__form', novalidate: 'novalidate' } );
		var group = el( 'fieldset', { 'class': 'pey-codi__methods' } );
		group.appendChild( el( 'legend', { 'class': 'pey-codi__sr' }, t.methods ) );
		var radios = [];
		options.forEach( function ( o ) {
			var row = el( 'label', { 'class': 'pey-codi__option' } );
			var radio = el( 'input', { type: 'radio', name: 'pey-codi-method', value: o.id, 'class': 'pey-codi__radio' } );
			radio.checked = o.id === choice;
			row.appendChild( radio );
			row.appendChild( tile( o.id ) );
			var text = el( 'span', { 'class': 'pey-codi__optext' } );
			text.appendChild( el( 'span', { 'class': 'pey-codi__opttitle' }, o.title ) );
			text.appendChild( el( 'span', { 'class': 'pey-codi__optdesc' }, o.desc ) );
			row.appendChild( text );
			row.appendChild( el( 'span', { 'class': 'pey-codi__mark', 'aria-hidden': 'true' } ) );
			radio.addEventListener( 'change', function () {
				choice = o.id;
				sync();
			} );
			radios.push( radio );
			group.appendChild( row );
		} );
		form.appendChild( group );

		var field = el( 'div', { 'class': 'pey-codi__field' } );
		var id = 'pey-codi-phone';
		field.appendChild( el( 'label', { 'for': id, 'class': 'pey-codi__label' }, t.phoneLabel ) );
		var phone = el( 'input', {
			id: id, type: 'tel', inputmode: 'numeric', autocomplete: 'tel-national', maxlength: '10',
			'class': 'pey-codi__input', 'aria-describedby': id + '-help',
		} );
		phone.value = null !== typed ? typed : ( cfg.phone || '' ).slice( -10 );
		field.appendChild( phone );
		var help = el( 'p', { id: id + '-help', 'class': 'pey-codi__help' }, errorMessage || t.phoneHelp );
		if ( errorMessage ) {
			help.className += ' pey-codi__help--error';
			help.setAttribute( 'role', 'alert' );
			phone.setAttribute( 'aria-invalid', 'true' );
			phone.className += ' is-shaking';
		}
		field.appendChild( help );
		form.appendChild( field );
		var primary = el( 'button', { type: 'submit', 'class': 'pey-codi__btn pey-codi__btn--primary' } );
		form.appendChild( primary );

		// La fila marcada decide el botón; el celular solo se pide para la solicitud al celular.
		function sync() {
			options.forEach( function ( o, i ) {
				radios[ i ].parentNode.classList.toggle( 'is-selected', radios[ i ].checked );
				if ( radios[ i ].checked ) {
					primary.textContent = o.cta;
				}
			} );
			field.hidden = 'push' !== choice;
		}
		sync();

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( 'push' !== choice ) {
				charge( choice, '' );
				return;
			}
			typed = phone.value;
			var digits = phone.value.replace( /\D/g, '' );
			if ( ! /^\d{10}$/.test( digits ) ) {
				showChoices( t.badPhone );
				return;
			}
			charge( 'push', digits );
		} );
		body.appendChild( form );
		if ( errorMessage ) {
			phone.focus( { preventScroll: true } );
		} else if ( shown ) {
			radios.filter( function ( r ) { return r.checked; } )[ 0 ].focus( { preventScroll: true } );
		}
		shown = true;
	}

	/* ---------- Cargando ---------- */
	function showLoading( text ) {
		clear();
		release();
		setState( 'loading' );
		var wrap = el( 'div', { 'class': 'pey-codi__loading', role: 'status' } );
		wrap.appendChild( el( 'span', { 'class': 'pey-codi__spinner', 'aria-hidden': 'true' } ) );
		wrap.appendChild( el( 'p', {}, text || t.working ) );
		body.appendChild( wrap );
	}

	function charge( method, phone ) {
		// Celular y QR: esqueleto inmediato del estado siguiente; el enlace solo muestra el giro.
		var skeleton = 'link' === method ? null : waiting( method, phone ? phone.slice( -4 ) : '', true );
		if ( ! skeleton ) {
			showLoading( t.working );
		}
		var mine = view;
		api( '/charge', { method: 'POST', body: { key: cfg.orderKey, method: method, phone: phone } } )
			.then( function ( p ) {
				if ( mine !== view ) {
					return; // la persona ya eligió otra forma de pagar
				}
				if ( p.method === 'link' && p.paymentUrl ) {
					showLoading( t.redirecting );
					window.location.assign( p.paymentUrl );
					return;
				}
				p.phoneEnd = phone ? phone.slice( -4 ) : '';
				if ( skeleton && p.method === method && 'PENDING' === p.status ) {
					skew = p.serverNow ? p.serverNow - Math.floor( Date.now() / 1000 ) : skew;
					skeleton.fill( p );
					return;
				}
				show( p );
			} )
			.catch( function ( e ) {
				if ( mine !== view ) {
					return;
				}
				showError( e.status === 429 || e.status === 400 ? e.message : t.error, method, phone );
			} );
	}

	/* ---------- Error ---------- */
	function showError( message, method, phone ) {
		hold();
		clear();
		setState( 'error' );
		body.appendChild( tile( 'error', 'pey-codi__tile--lg' ) );
		body.appendChild( heading( t.errorTitle ) );
		body.appendChild( el( 'p', { 'class': 'pey-codi__text', role: 'alert' }, message || t.error ) );
		body.appendChild( button( t.retry, 'pey-codi__btn pey-codi__btn--primary', function () {
			if ( method ) {
				charge( method, phone || '' );
			} else {
				showChoices();
			}
		} ) );
		body.appendChild( button( t.change, 'pey-codi__btn pey-codi__btn--ghost', function () {
			showChoices();
		} ) );
	}

	function format( s ) {
		var m = Math.floor( s / 60 );
		var r = s % 60;
		return m + ':' + ( r < 10 ? '0' : '' ) + r;
	}

	/* ---------- Esperando el pago (celular o QR) ---------- */
	function show( p ) {
		skew = p.serverNow ? p.serverNow - Math.floor( Date.now() / 1000 ) : skew;
		if ( p.status === 'PAID' ) {
			return paid();
		}
		if ( p.status === 'EXPIRED' ) {
			return expired();
		}
		var method = p.method === 'push' ? 'push' : ( p.method === 'link' && p.paymentUrl ? 'link' : 'qr' );
		waiting( method, p.phoneEnd || ( cfg.phone || '' ).slice( -4 ), false ).fill( p );
	}

	/*
	 * Arma el estado de espera. Con pending = true queda como esqueleto (data-state="loading"): el
	 * mismo alto que tendrá ya listo, con líneas de esqueleto donde irá lo que aún no existe. fill(p)
	 * lo completa sin mover nada: aparecen el texto, el QR y la cuenta regresiva.
	 */
	function waiting( method, phoneEnd, pending ) {
		clear();
		release();
		var isPush = 'push' === method;
		setState( 'loading', method );
		body.setAttribute( 'aria-busy', 'true' );
		var later = []; // lo que aparece al llegar el cobro
		var pulse = null;
		var title;
		var slot = null;
		var linkSlot = null;
		var status = el( 'p', { 'class': 'pey-codi__sr', role: 'status' }, t.working );
		body.appendChild( status );

		if ( isPush ) {
			pulse = el( 'div', { 'class': 'pey-codi__pulse is-sending', 'aria-hidden': 'true' } );
			pulse.appendChild( svg( 'pey-codi__phone', ICONS.push, '0 0 24 24' ) );
			body.appendChild( pulse );
			title = el( 'h3', { 'class': 'pey-codi__title', tabindex: '-1' }, t.working );
			body.appendChild( title );
			var sent = el( 'p', { 'class': 'pey-codi__text' } );
			sent.appendChild( el( 'span', { 'class': 'pey-codi__ink' }, t.pushSent.replace( '%s', phoneEnd ) ) );
			body.appendChild( sent );
			later.push( sent );
			body.appendChild( money( 'pey-codi__money pey-codi__money--wait' ) );
		} else if ( 'link' === method ) {
			body.appendChild( tile( 'link', 'pey-codi__tile--lg' ) );
			title = el( 'h3', { 'class': 'pey-codi__title', tabindex: '-1' }, t.linkTitle );
			body.appendChild( title );
			body.appendChild( money( 'pey-codi__money pey-codi__money--wait' ) );
			linkSlot = el( 'div', { 'class': 'pey-codi__linkslot' } );
			body.appendChild( linkSlot );
		} else {
			title = el( 'h3', { 'class': 'pey-codi__title', tabindex: '-1' }, t.qrTitle );
			body.appendChild( title );
			body.appendChild( el( 'p', { 'class': 'pey-codi__text' }, t.qrHelp ) );
			var frame = el( 'div', { 'class': 'pey-codi__qrframe' } );
			slot = el( 'div', { 'class': 'pey-codi__qrslot' } );
			slot.appendChild( el( 'span', { 'class': 'pey-codi__spinner', 'aria-hidden': 'true' } ) );
			frame.appendChild( slot );
			body.appendChild( frame );
			body.appendChild( money( 'pey-codi__money pey-codi__money--wait' ) );
		}

		var total = Math.max( cfg.ttl || 600, 60 );
		var timer = el( 'div', { 'class': 'pey-codi__timer' } );
		var row = el( 'p', { 'class': 'pey-codi__timerrow' } );
		row.appendChild( el( 'span', { 'class': 'pey-codi__ink' }, t.timeLeft ) );
		var time = el( 'strong', { 'class': 'pey-codi__countdown', role: 'timer', 'aria-live': 'off' }, format( total ) );
		row.appendChild( time );
		var bar = el( 'div', { 'class': 'pey-codi__bar', 'aria-hidden': 'true' } );
		var fill = el( 'span', {} );
		bar.appendChild( fill );
		timer.appendChild( row );
		timer.appendChild( bar );
		body.appendChild( timer );
		hint = el( 'p', { 'class': 'pey-codi__hint' } );
		hint.appendChild( el( 'span', { 'class': 'pey-codi__live', 'aria-hidden': 'true' } ) );
		hint.appendChild( el( 'span', { 'class': 'pey-codi__ink' }, t.waiting ) );
		body.appendChild( hint );
		var change = button( t.change, 'pey-codi__btn pey-codi__btn--text', function () {
			showChoices();
		} );
		// Orden de lectura: estado en píldora, luego tiempo, luego la salida.
		body.insertBefore( hint, timer );
		body.appendChild( change );
		later.push( timer, hint );
		if ( pending ) {
			later.forEach( function ( n ) {
				n.classList.add( 'is-pending' );
				n.setAttribute( 'aria-hidden', 'true' );
			} );
		}
		if ( pending ) {
			title.focus( { preventScroll: true } );
		}

		return {
			fill: function ( p ) {
				body.removeAttribute( 'aria-busy' );
				setState( isPush ? 'push' : 'qr', method, pending );
				status.textContent = '';
				if ( isPush ) {
					title.textContent = t.pushTitle;
					// El pulso del teléfono termina su vuelta y se apaga: desde aquí solo late el punto «en vivo».
					pulse.addEventListener( 'animationiteration', function settle( e ) {
						pulse.classList.add( '::after' === e.pseudoElement ? 'is-done-b' : 'is-done-a' );
						if ( pulse.classList.contains( 'is-done-a' ) && pulse.classList.contains( 'is-done-b' ) ) {
							pulse.removeEventListener( 'animationiteration', settle );
						}
					} );
					pulse.classList.remove( 'is-sending' );
				} else if ( linkSlot ) {
					linkSlot.appendChild( el( 'a', { 'class': 'pey-codi__btn pey-codi__btn--primary', href: p.paymentUrl }, t.link ) );
				} else if ( p.qrImage ) {
					var img = el( 'img', { 'class': 'pey-codi__qr', alt: t.qrAlt, width: '320', height: '320' } );
					img.addEventListener( 'load', function () {
						slot.classList.add( 'is-ready' );
					} );
					img.src = 'data:image/png;base64,' + p.qrImage;
					slot.appendChild( img );
				}
				if ( pending ) {
					later.forEach( function ( n ) {
						n.classList.remove( 'is-pending' );
						n.classList.add( 'is-revealed' );
						n.removeAttribute( 'aria-hidden' );
					} );
				}
				title.focus( { preventScroll: true } );

				function tick() {
					var left = p.expiresAt - ( Math.floor( Date.now() / 1000 ) + skew );
					left = Math.max( 0, left );
					time.textContent = format( left );
					fill.style.transform = 'scaleX(' + Math.max( 0, Math.min( 1, left / total ) ) + ')';
					timer.className = 'pey-codi__timer' + ( left <= 60 ? ' is-low' : '' );
				}
				fill.style.transition = 'none'; // primer valor sin animar (al retomar un cobro a medias)
				tick();
				void fill.offsetWidth;
				fill.style.transition = '';
				tickTimer = window.setInterval( tick, 1000 );
				pollTimer = window.setTimeout( function () {
					poll( p.paymentId );
				}, POLL_MS );
			},
		};
	}

	function setHint( text, offline ) {
		if ( hint ) {
			hint.lastChild.textContent = text;
			hint.classList.toggle( 'is-offline', offline );
		}
	}

	function poll( paymentId ) {
		var mine = view;
		api( '/status?key=' + encodeURIComponent( cfg.orderKey ) + ( paymentId ? '&paymentId=' + encodeURIComponent( paymentId ) : '' ) )
			.then( function ( p ) {
				if ( mine !== view ) return;
				setHint( t.waiting, false );
				if ( p.status === 'PAID' ) {
					return paid();
				}
				if ( p.status === 'EXPIRED' ) {
					return expired();
				}
				pollTimer = window.setTimeout( function () {
					poll( paymentId );
				}, POLL_MS );
			} )
			.catch( function () {
				if ( mine !== view ) return;
				setHint( t.offline, true );
				pollTimer = window.setTimeout( function () {
					poll( paymentId );
				}, POLL_MS * 2 );
			} );
	}

	/* ---------- Pagado ---------- */
	// Clímax (≈650 ms en total): el panel se tiñe, el check se dibuja y suben título y monto.
	// El panel conserva su alto para que la página no salte.
	function paid() {
		hold();
		clear();
		setState( 'paid' );
		var seal = el( 'span', { 'class': 'pey-codi__seal', 'aria-hidden': 'true' } );
		seal.appendChild( check() );
		body.appendChild( seal );
		body.appendChild( heading( t.paidTitle ) );
		if ( amount ) {
			var sum = money( 'pey-codi__amount' );
			body.appendChild( sum );
		}
		body.appendChild( el( 'p', { 'class': 'pey-codi__note', role: 'status' }, t.paid ) );
		window.setTimeout( function () {
			window.location.reload();
		}, 2400 );
	}

	/* ---------- Vencido ---------- */
	function expired() {
		hold();
		clear();
		setState( 'expired' );
		body.appendChild( tile( 'expired', 'pey-codi__tile--lg' ) );
		body.appendChild( heading( t.expiredTitle ) );
		body.appendChild( el( 'p', { 'class': 'pey-codi__text' }, t.expired ) );
		body.appendChild( button( t.again, 'pey-codi__btn pey-codi__btn--primary', function () {
			showChoices();
		} ) );
	}

	/* ---------- Arranque ---------- */
	if ( cfg.resumeId ) {
		showLoading( t.loading );
		api( '/status?key=' + encodeURIComponent( cfg.orderKey ) + '&paymentId=' + encodeURIComponent( cfg.resumeId ) )
			.then( function ( p ) {
				if ( p.status === 'PENDING' ) {
					show( p );
				} else if ( p.status === 'PAID' ) {
					paid();
				} else {
					expired();
				}
			} )
			.catch( function () {
				showChoices();
			} );
	} else {
		showChoices();
	}
} )();
