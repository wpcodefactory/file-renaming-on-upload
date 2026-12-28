/* Rename Media Files: the example follows the settings while you type. */
( function ( $ ) {
	$( function () {
		var box = $( '.frou-example' ), timer, request;
		if ( ! box.length ) {
			return;
		}
		$( '.frou' ).on( 'input change', 'form :input', function () {
			clearTimeout( timer );
			timer = setTimeout( function () {
				var data = $( '#frou_general_opt form, #frou_filenaming_rules_opt form, #frou_advanced_opt form' ).find( ':input[name^="frou_"]' ).serializeArray();
				data.push( { name: 'action', value: 'frou_example' }, { name: 'nonce', value: frouSettings.nonce } );
				if ( request ) {
					request.abort();
				}
				request = $.post( frouSettings.url, data, function ( answer ) {
					if ( answer && answer.success ) {
						box.html( answer.data );
					}
				} );
			}, 400 );
		} );
	} );
}( jQuery ) );
