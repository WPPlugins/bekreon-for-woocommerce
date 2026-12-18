( function () {
	'use strict';
	var box = document.querySelector( '.bekreon-box' );
	if ( ! box || typeof bekreonProof === 'undefined' ) {
		return;
	}
	var message = box.querySelector( '.bekreon-message' );

	function say( text, kind ) {
		message.textContent = text;
		message.className = 'bekreon-message' + ( kind ? ' is-' + kind : '' );
	}

	function run( task, proof, file ) {
		var scope = box.querySelector( '#bekreon-scope' );
		var data = new FormData();
		data.append( 'action', 'bekreon_proof_action' );
		data.append( 'task', task );
		data.append( 'order', box.getAttribute( 'data-order' ) );
		data.append( 'nonce', box.getAttribute( 'data-nonce' ) );
		if ( proof ) {
			data.append( 'proof', proof );
		}
		if ( file ) {
			data.append( 'proof_file', file );
			if ( scope ) {
				data.append( 'scope', scope.value );
			}
		}
		say( bekreonProof.working );
		fetch( bekreonProof.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				var text = json && json.data && json.data.message ? json.data.message : bekreonProof.failed;
				if ( json && json.success ) {
					say( text, 'ok' );
					window.location.reload();
				} else {
					say( text, 'error' );
				}
			} )
			.catch( function () {
				say( bekreonProof.failed, 'error' );
			} );
	}

	box.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-bekreon]' );
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		var task = button.getAttribute( 'data-bekreon' );
		if ( 'upload' === task ) {
			var input = box.querySelector( '#bekreon-file' );
			if ( ! input || ! input.files.length ) {
				say( bekreonProof.noFile, 'error' );
				return;
			}
			run( 'upload', '', input.files[ 0 ] );
			return;
		}
		if ( bekreonProof.confirm[ task ] && ! window.confirm( bekreonProof.confirm[ task ] ) ) {
			return;
		}
		run( task, button.getAttribute( 'data-proof' ), null );
	} );
}() );
