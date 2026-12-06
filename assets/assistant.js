/* AI Agentic Commerce – B2C Produktberater (Frontend) */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var root = document.getElementById( 'aac-assistant' );
		if ( ! root || typeof aacAssistant === 'undefined' ) {
			return;
		}

		var toggle = root.querySelector( '.aac-assistant-toggle' );
		var panel  = root.querySelector( '.aac-assistant-panel' );
		var close  = root.querySelector( '.aac-assistant-close' );
		var log    = root.querySelector( '.aac-assistant-log' );
		var form   = root.querySelector( '.aac-assistant-form' );
		var input  = root.querySelector( '.aac-assistant-input' );
		var send   = root.querySelector( '.aac-assistant-send' );

		var greeted = false;
		var busy    = false;

		function scrollLog() {
			log.scrollTop = log.scrollHeight;
		}

		function addUser( text ) {
			var el = document.createElement( 'div' );
			el.className = 'aac-msg aac-msg-user';
			el.textContent = text;
			log.appendChild( el );
			scrollLog();
		}

		function addBot( text, productsHtml ) {
			var el = document.createElement( 'div' );
			el.className = 'aac-msg aac-msg-bot';

			var p = document.createElement( 'div' );
			p.className = 'aac-msg-text';
			p.textContent = text || '';
			el.appendChild( p );

			if ( productsHtml ) {
				var wrap = document.createElement( 'div' );
				wrap.innerHTML = productsHtml;
				el.appendChild( wrap );
			}

			log.appendChild( el );
			scrollLog();
			return el;
		}

		function addLoading() {
			var el = document.createElement( 'div' );
			el.className = 'aac-msg aac-msg-bot aac-loading';
			el.textContent = aacAssistant.labels.loading;
			log.appendChild( el );
			scrollLog();
			return el;
		}

		function setBusy( state ) {
			busy = state;
			if ( send ) {
				send.disabled = state;
			}
			if ( input ) {
				input.disabled = state;
			}
		}

		function openPanel() {
			panel.hidden = false;
			root.classList.add( 'aac-open' );
			if ( toggle ) {
				toggle.setAttribute( 'aria-expanded', 'true' );
			}
			if ( ! greeted && aacAssistant.greeting ) {
				addBot( aacAssistant.greeting, '' );
				greeted = true;
			}
			if ( input ) {
				input.focus();
			}
		}

		function closePanel() {
			panel.hidden = true;
			root.classList.remove( 'aac-open' );
			if ( toggle ) {
				toggle.setAttribute( 'aria-expanded', 'false' );
			}
		}

		if ( toggle ) {
			toggle.addEventListener( 'click', function () {
				if ( panel.hidden ) {
					openPanel();
				} else {
					closePanel();
				}
			} );
		}
		if ( close ) {
			close.addEventListener( 'click', closePanel );
		}

		if ( form ) {
			form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				if ( busy ) {
					return;
				}
				var text = input.value.trim();
				if ( ! text ) {
					return;
				}

				addUser( text );
				input.value = '';
				var loading = addLoading();
				setBusy( true );

				var body = new URLSearchParams();
				body.append( 'action', 'aac_assistant' );
				body.append( 'nonce', aacAssistant.nonce );
				body.append( 'message', text );

				fetch( aacAssistant.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: body
				} )
					.then( function ( response ) {
						return response.json();
					} )
					.then( function ( res ) {
						loading.remove();
						if ( res && res.success && res.data ) {
							addBot( res.data.reply || '', res.data.products_html || '' );
						} else {
							var msg = res && res.data && res.data.message ? res.data.message : aacAssistant.labels.error;
							addBot( msg, '' );
						}
					} )
					.catch( function () {
						loading.remove();
						addBot( aacAssistant.labels.error, '' );
					} )
					.then( function () {
						setBusy( false );
						if ( input ) {
							input.focus();
						}
					} );
			} );
		}
	} );
} )();
