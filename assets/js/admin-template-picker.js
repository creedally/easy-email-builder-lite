/* WooCommerce and Contact Form 7 screens: keeps each "Create/Edit Template" button in step with its template list. */
( function () {
	var pairs = [];
	var wooSelect = document.querySelector( 'select.eb-wc-template-select' );
	var wooRow = wooSelect ? wooSelect.closest( 'tr' ) : null;

	if ( wooRow ) {
		pairs.push( [ wooSelect, wooRow.querySelector( '.eb-wc-template-edit' ) ] );
	}
	[
		[ 'eb-cf7-template-id', 'eb-cf7-edit-mail-template' ],
		[ 'eb-cf7-mail2-template-id', 'eb-cf7-edit-mail2-template' ],
	].forEach( function ( ids ) {
		pairs.push( [ document.getElementById( ids[ 0 ] ), document.getElementById( ids[ 1 ] ) ] );
	} );

	pairs.forEach( function ( pair ) {
		var select = pair[ 0 ];
		var button = pair[ 1 ];

		if ( ! select || ! button || ! button.dataset.baseUrl ) {
			return;
		}

		var sync = function () {
			var selected = select.value && '0' !== select.value;
			var url = new URL( button.dataset.baseUrl, window.location.href );

			if ( selected ) {
				url.searchParams.set( 'template_id', select.value );
			}
			button.href = url.toString();
			button.textContent = selected ? button.dataset.editLabel : button.dataset.createLabel;
		};

		select.addEventListener( 'change', sync );
		sync();
	} );
}() );
