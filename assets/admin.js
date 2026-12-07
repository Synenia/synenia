/* Synenia back end: copy buttons (data-synenia-copy = id of the element whose text is copied). */
document.addEventListener( 'click', function ( event ) {
	var button = event.target.closest( '[data-synenia-copy]' );
	if ( ! button ) {
		return;
	}
	var source = document.getElementById( button.getAttribute( 'data-synenia-copy' ) );
	if ( ! source || ! navigator.clipboard ) {
		return;
	}
	navigator.clipboard.writeText( 'value' in source ? source.value : source.textContent ).then( function () {
		button.classList.add( 'is-copied' );
		setTimeout( function () {
			button.classList.remove( 'is-copied' );
		}, 1200 );
	} );
} );

/* Snippets: the code of a file in the code editor of WordPress, read only. */
document.addEventListener( 'DOMContentLoaded', function () {
	var area = document.getElementById( 'synenia-editor' );
	if ( ! area || ! window.syneniaEditor || ! window.wp || ! wp.codeEditor ) {
		return;
	}
	var editor = wp.codeEditor.initialize( area, window.syneniaEditor ).codemirror;
	var bad    = parseInt( area.getAttribute( 'data-bad-line' ), 10 ) || 0;
	editor.setSize( null, Math.min( 640, Math.max( 120, editor.lineCount() * 19 + 24 ) ) );
	if ( bad > 0 && bad <= editor.lineCount() ) {
		editor.addLineClass( bad - 1, 'background', 'synenia-editor-bad' );
		editor.scrollIntoView( { line: bad - 1, ch: 0 }, 120 );
	}
} );

/* Access: the button of a way opens its steps in the same card; Cancel closes them. Without script the button leads to ?connect=<way>. */
document.addEventListener( 'click', function ( event ) {
	var opener = event.target.closest( '[data-synenia-way-open]' );
	var closer = event.target.closest( '[data-synenia-way-close]' );
	var way    = ( opener || closer ) && ( opener || closer ).closest( '.synenia-way' );
	if ( ! way ) {
		return;
	}
	event.preventDefault();
	if ( closer ) {
		way.classList.remove( 'is-open' );
		var back = way.querySelector( '[data-synenia-way-open]' );
		if ( back ) {
			back.focus();
		}
		return;
	}
	document.querySelectorAll( '.synenia-way.is-open' ).forEach( function ( other ) {
		other.classList.remove( 'is-open' );
	} );
	way.classList.add( 'is-open' );
	var first = way.querySelector( '.synenia-way-steps input[type="text"], .synenia-way-steps select, .synenia-way-steps button, .synenia-way-steps a' );
	if ( first ) {
		first.focus();
	}
} );

/* Access: a link to a part inside closed details (the checks behind "Show the checks") opens them first. */
( function () {
	function reveal( hash ) {
		if ( ! hash || hash.length < 2 ) {
			return;
		}
		var target = document.getElementById( decodeURIComponent( hash.slice( 1 ) ) );
		for ( var node = target; node; node = node.parentElement ) {
			if ( 'DETAILS' === node.tagName ) {
				node.open = true;
			}
		}
	}
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest( '.synenia-access-page a[href^="#"]' );
		if ( link ) {
			reveal( link.getAttribute( 'href' ) );
		}
	} );
	window.addEventListener( 'hashchange', function () {
		reveal( window.location.hash );
	} );
	document.addEventListener( 'DOMContentLoaded', function () {
		reveal( window.location.hash );
	} );
} )();

/* Call detail: the name of a routine opens, under its step, what it did and found. The panels start closed by CSS
   (.synenia-js on <html>, set in the head); without script every panel stays open. */
( function () {
	function set( button, open ) {
		var panel = document.getElementById( button.getAttribute( 'aria-controls' ) );
		button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		if ( panel ) {
			panel.classList.toggle( 'is-open', open );
		}
	}
	function closeAll() {
		document.querySelectorAll( '[data-synenia-pipe-open]' ).forEach( function ( button ) {
			set( button, false );
		} );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', closeAll );
	} else {
		closeAll();
	}
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-synenia-pipe-open]' );
		if ( button ) {
			set( button, 'true' !== button.getAttribute( 'aria-expanded' ) );
		}
	} );
} )();


/* Guided start: the box waits for the first call of the AI, asking the site every 4 seconds (10 minutes at most). */
document.addEventListener( 'DOMContentLoaded', function () {
	var box = document.querySelector( '[data-synenia-start-wait]' );
	if ( ! box || ! window.fetch ) {
		return;
	}
	var url = box.getAttribute( 'data-synenia-start-wait' );
	var tries = 0;
	var ask = function () {
		tries++;
		fetch( url, { credentials: 'same-origin' } ).then( function ( response ) {
			return response.json();
		} ).then( function ( answer ) {
			if ( answer && answer.success && answer.data.connected ) {
				box.classList.add( 'is-connected' );
				box.querySelector( '.synenia-start-wait-text' ).textContent = answer.data.text;
				var next = box.querySelector( '[data-synenia-start-next]' );
				if ( next ) {
					next.classList.add( 'button-primary' );
				}
				return;
			}
			if ( tries < 150 ) {
				setTimeout( ask, 4000 );
			}
		} ).catch( function () {
			if ( tries < 150 ) {
				setTimeout( ask, 8000 );
			}
		} );
	};
	setTimeout( ask, 2000 );
} );

/* Settings › Integrations (#112): one tab per integration, one card at a time. The tab chosen stays
   after Save or Test (sessionStorage); a link with #synenia-int-… opens that one. Without script the
   cards are all in a row and the tabs lead to them. The bar at the bottom says whether something
   changed since the page opened. */
( function () {
	var KEY = 'synenia-int-tab';
	function start() {
		var box = document.querySelector( '.synenia-int' );
		if ( ! box ) {
			return;
		}
		var tabs = Array.prototype.slice.call( box.querySelectorAll( '[role="tab"]' ) );
		var ids  = tabs.map( function ( tab ) {
			return tab.getAttribute( 'aria-controls' );
		} );
		function show( id, focus ) {
			tabs.forEach( function ( tab ) {
				var on    = tab.getAttribute( 'aria-controls' ) === id;
				var panel = document.getElementById( tab.getAttribute( 'aria-controls' ) );
				tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				tab.tabIndex = on ? 0 : -1;
				tab.classList.toggle( 'is-on', on );
				if ( panel ) {
					panel.hidden = ! on;
				}
				if ( on && focus ) {
					tab.focus();
				}
			} );
			try {
				window.sessionStorage.setItem( KEY, id );
			} catch ( e ) {}
		}
		var wanted = window.location.hash.slice( 1 );
		if ( ids.indexOf( wanted ) < 0 ) {
			try {
				wanted = window.sessionStorage.getItem( KEY ) || '';
			} catch ( e ) {
				wanted = '';
			}
		}
		show( ids.indexOf( wanted ) >= 0 ? wanted : ids[ 0 ], false );
		box.classList.add( 'is-tabs' );
		box.addEventListener( 'click', function ( event ) {
			var tab = event.target.closest( '[role="tab"]' );
			if ( tab ) {
				event.preventDefault();
				show( tab.getAttribute( 'aria-controls' ), false );
			}
		} );
		box.addEventListener( 'keydown', function ( event ) {
			var at = tabs.indexOf( event.target );
			var to = { ArrowRight: at + 1, ArrowLeft: at - 1, Home: 0, End: tabs.length - 1 }[ event.key ];
			if ( at < 0 || undefined === to ) {
				return;
			}
			event.preventDefault();
			show( ids[ ( to + tabs.length ) % tabs.length ], true );
		} );

		var state = document.querySelector( '.synenia-savebar-state' );
		var form  = box.closest( 'form' );
		if ( ! state || ! form ) {
			return;
		}
		state.textContent = state.getAttribute( 'data-clean' );
		var dirty = function () {
			state.textContent = state.getAttribute( 'data-dirty' );
			state.parentNode.classList.add( 'is-dirty' );
		};
		form.addEventListener( 'input', dirty );
		form.addEventListener( 'change', dirty );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
