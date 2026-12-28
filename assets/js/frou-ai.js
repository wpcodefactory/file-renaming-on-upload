/* Rename Media Files: AI suggestion for one photo. Used in the media library window and on the photo's own screen. */
( function ( $ ) {
	var text = frouAi.text;

	function post( action, box, data ) {
		return $.post( frouAi.url, $.extend( { action: action, nonce: frouAi.nonce, id: box.data( 'id' ) }, data ) ).then( function ( answer ) {
			return answer && answer.success ? answer.data : $.Deferred().reject( answer && answer.data ? answer.data : {} );
		}, function ( xhr ) {
			return $.Deferred().reject( xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data : {} );
		} );
	}

	function message( panel, data ) {
		var line = $( '<p>' ).text( data.text || text.failed );
		if ( data.url ) {
			line.append( ' ', $( '<a>', { href: data.url, text: data.label } ) );
		}
		panel.empty().append( line );
	}

	function field( label, input ) {
		return $( '<label>' ).append( $( '<span>' ).text( label ), input );
	}

	function show( box, data ) {
		var panel = box.find( '.frou-ai-panel' ).empty(),
			name = $( '<input>', { type: 'text', value: data.name, readonly: ! frouAi.canRename } ),
			alt = $( '<textarea>', { rows: 3 } ).val( data.alt ),
			replace = $( '<input>', { type: 'checkbox' } ),
			apply = $( '<button>', { type: 'button', 'class': 'button button-primary button-small', text: text.apply } ),
			cancel = $( '<button>', { type: 'button', 'class': 'button button-small', text: text.cancel } );

		panel.append( field( text.name, name ) );
		if ( ! frouAi.canRename ) {
			panel.append( $( '<p>', { 'class': 'description' } ).text( text.proNote + ' ' ).append( $( '<a>', { href: frouAi.proUrl, target: '_blank', rel: 'noopener', 'class': 'frou-pro-badge', text: 'Pro' } ) ) );
		}
		panel.append( field( text.alt, alt ) );
		if ( data.current_alt ) {
			panel.append( $( '<label>', { 'class': 'frou-ai-check' } ).append( replace, document.createTextNode( ' ' + text.replace.replace( '%s', function () { return data.current_alt; } ) ) ) );
		}
		// Somebody who writes a text of their own wants that text.
		alt.on( 'input', function () {
			replace.prop( 'checked', true );
		} );
		panel.append( $( '<p>' ).append( apply, ' ', cancel ) );
		name.trigger( 'focus' );

		cancel.on( 'click', function () {
			panel.empty();
			box.find( '.frou-ai-suggest' ).trigger( 'focus' );
		} );
		apply.on( 'click', function () {
			apply.add( cancel ).prop( 'disabled', true );
			apply.text( text.saving );
			post( 'frou_ai_apply', box, {
				name: frouAi.canRename ? name.val() : '',
				alt: alt.val(),
				replace: replace.prop( 'checked' ) ? 1 : 0
			} ).then( function ( saved ) {
				message( panel, saved );
				// The fields on the screen, so saving the screen later does not bring the old values back.
				$( '#attachment_alt, [data-setting="alt"] textarea, [data-setting="alt"] input' ).val( saved.alt );
				$( '#froup_filename' ).val( saved.name );
				$( '#attachment_url, [data-setting="url"] input' ).val( saved.url );
				$( '.attachment-info .details .filename' ).contents().filter( function () { return 3 === this.nodeType && $.trim( this.nodeValue ); } ).last().replaceWith( ' ' + saved.file );
				if ( window.wp && wp.media && wp.media.attachment ) {
					wp.media.attachment( box.data( 'id' ) ).set( { alt: saved.alt, url: saved.url, filename: saved.file }, { silent: true } );
				}
			}, function ( error ) {
				message( panel, error );
			} );
		} );
	}

	$( document ).on( 'click', '.frou-ai-suggest', function () {
		var button = $( this ), box = button.closest( '.frou-ai' ), panel = box.find( '.frou-ai-panel' );
		// The media window saves and draws itself again on every change inside it. Keep our fields out of that.
		panel.off( '.frou' ).on( 'change.frou input.frou keydown.frou', function ( event ) {
			event.stopPropagation();
			if ( 'keydown' === event.type && 'Enter' === event.key && 'INPUT' === event.target.tagName ) {
				event.preventDefault();
			}
		} );
		button.prop( 'disabled', true );
		panel.empty().append( $( '<p>' ).text( text.working ) );
		post( 'frou_ai_suggest', box, {} ).then( function ( data ) {
			show( box, data );
		}, function ( error ) {
			message( panel, error );
		} ).always( function () {
			button.prop( 'disabled', false );
		} );
	} );
}( jQuery ) );
