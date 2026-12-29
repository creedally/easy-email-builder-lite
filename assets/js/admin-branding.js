/* Branding screen: colour pickers, live preview and logo chooser. */
( function ( $ ) {
	var text = window.EEBLITE_BRANDING || {};
	var byId = function ( id ) {
		return document.getElementById( id );
	};
	var bind = function ( id, apply ) {
		var input = byId( id );
		if ( input ) {
			var update = function () {
				apply( input.value );
			};
			input.addEventListener( 'input', update );
			input.addEventListener( 'change', update );
		}
	};
	var setText = function ( id, fallback ) {
		return function ( value ) {
			byId( id ).textContent = value || fallback || '';
		};
	};
	var setStyle = function ( id, property ) {
		return function ( value ) {
			byId( id ).style[ property ] = value;
		};
	};

	var colors = {
		eeblite_header_bg: setStyle( 'ebBrandingPreviewHeader', 'background' ),
		eeblite_header_color: setStyle( 'ebBrandingPreviewHeader', 'color' ),
		eeblite_button_bg: setStyle( 'ebBrandingPreviewButton', 'background' ),
		eeblite_button_color: setStyle( 'ebBrandingPreviewButton', 'color' ),
		eeblite_footer_bg: setStyle( 'ebBrandingPreviewFooter', 'background' ),
		eeblite_footer_color: setStyle( 'ebBrandingPreviewFooter', 'color' ),
	};

	bind( 'eeblite_brand_name', setText( 'ebBrandingPreviewName', text.brandName ) );
	bind( 'eeblite_footer_text', setText( 'ebBrandingPreviewFooterText' ) );
	bind( 'eeblite_unsub_text', setText( 'ebBrandingPreviewUnsub' ) );
	Object.keys( colors ).forEach( function ( id ) {
		bind( id, colors[ id ] );
	} );

	$( '.eb-color-field' ).wpColorPicker( {
		change: function ( event, ui ) {
			if ( colors[ event.target.id ] ) {
				colors[ event.target.id ]( ui.color.toString() );
			}
		},
	} );

	var themeRow = byId( 'ebThemeCustomRow' );
	document.querySelectorAll( 'input[name="eeblite_theme[scheme]"]' ).forEach( function ( radio ) {
		radio.addEventListener( 'change', function () {
			if ( themeRow ) {
				themeRow.style.display = 'custom' === radio.value && radio.checked ? '' : 'none';
			}
		} );
	} );

	var logoInput = byId( 'eeblite_brand_logo' );
	var chooseLogo = byId( 'ebChooseLogoBtn' );
	var removeLogo = byId( 'ebRemoveLogoBtn' );
	var showLogo = function ( url ) {
		logoInput.value = url;
		byId( 'ebLogoPreview' ).src = url;
		byId( 'ebLogoPreviewWrap' ).style.display = url ? '' : 'none';
		removeLogo.style.display = url ? '' : 'none';
		chooseLogo.textContent = url ? text.changeLogo : text.uploadLogo;
	};

	if ( chooseLogo ) {
		chooseLogo.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			var frame = window.wp.media( {
				title: text.selectLogo,
				button: { text: text.useLogo },
				library: { type: 'image' },
				multiple: false,
			} );
			frame.on( 'select', function () {
				showLogo( frame.state().get( 'selection' ).first().toJSON().url );
			} );
			frame.open();
		} );
	}
	if ( removeLogo ) {
		removeLogo.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			showLogo( '' );
		} );
	}
}( window.jQuery ) );
