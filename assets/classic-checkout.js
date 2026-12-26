( function ( $ ) {
	function update() {
		var box = $( '.perfcsa-fields' ),
			chosen = $( 'input[name^="shipping_method"]:checked, input[type="hidden"][name^="shipping_method"]' ).first().val() || '',
			ours = chosen.indexOf( 'perfcsa_account:' ) === 0;
		box.children().prop( 'hidden', ! ours );
		box.find( '.perfcsa-hint' ).prop( 'hidden', true );
		box.find( '#perfcsa_carrier_name_field' ).prop( 'hidden', ! ours || box.find( '#perfcsa_carrier' ).val() !== 'other' );
	}
	$( document.body ).on( 'updated_checkout change', update );
	$( update );
} )( jQuery );
