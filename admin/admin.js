/* global tlpcc */
( function () {
	'use strict';

	var form = document.getElementById( 'tlpcc-form' );
	var box = document.getElementById( 'tlpcc-progress' );
	var cancel = document.getElementById( 'tlpcc-cancel' );
	if ( ! form || ! box ) {
		return;
	}
	var bar = box.querySelector( 'progress' );
	var text = box.querySelector( '.tlpcc-progress-text' );
	var stopped = false;

	function post( action, data ) {
		var body = new URLSearchParams( data || {} );
		body.append( 'action', action );
		body.append( 'nonce', tlpcc.nonce );
		return fetch( tlpcc.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json();
			} );
	}

	function format( template, values ) {
		return template.replace( /%(\d)\$s/g, function ( m, i ) {
			return values[ i - 1 ];
		} );
	}

	function show( p ) {
		var share = p.files_all ? p.files_done / p.files_all : 0;
		bar.value = p.total ? Math.round( ( ( p.done + share ) / p.total ) * 100 ) : 0;
		var line = format( tlpcc.text.progress, [ p.done, p.total ] );
		if ( p.current ) {
			line += '. ' + format( tlpcc.text.current, [ p.current, p.files_done, p.files_all ] );
		}
		text.textContent = line;
	}

	// A step the host kills (time or memory limit) is resumed by the next one,
	// which skips the file it died on, so a failed request is retried.
	var failures = 0;

	function step() {
		if ( stopped ) {
			return;
		}
		var started = Date.now();
		post( 'tlpcc_step' ).then( function ( res ) {
			if ( ! res.success ) {
				throw new Error();
			}
			failures = 0;
			show( res.data );
			if ( 'running' === res.data.status ) {
				// A quick answer means another step (WP-Cron) holds the lock: poll gently.
				window.setTimeout( step, Date.now() - started < 1000 ? 3000 : 0 );
			} else {
				window.location.reload();
			}
		} ).catch( function () {
			failures++;
			if ( failures > 5 ) {
				text.textContent = tlpcc.text.error;
				return;
			}
			window.setTimeout( step, 5000 );
		} );
	}

	function running( on ) {
		box.hidden = ! on;
		cancel.hidden = ! on;
		form.querySelector( '[type=submit]' ).disabled = on;
	}

	form.addEventListener( 'submit', function ( e ) {
		e.preventDefault();
		var data = new FormData( form );
		running( true );
		stopped = false;
		var results = document.querySelectorAll( '.tlpcc-summary, .tlpcc-component' );
		results.forEach( function ( el ) {
			el.remove();
		} );
		post( 'tlpcc_start', { version: data.get( 'version' ), scope: data.get( 'scope' ) } ).then( function ( res ) {
			show( res.data );
			step();
		} );
	} );

	cancel.addEventListener( 'click', function () {
		stopped = true;
		post( 'tlpcc_cancel' ).then( function () {
			window.location.reload();
		} );
	} );

	if ( '1' === box.dataset.running ) {
		running( true );
		step();
	}
}() );
