( function ( $, wp ) {
	'use strict';

	var config = window.LunaraReviewImageStudio || {};

	function emitSourceChanged( card, overrides ) {
		if ( ! card || ! card.length ) {
			return;
		}
		var el = card.get( 0 );
		var slot = String( card.attr( 'data-slot' ) || '' );
		var mode = String( card.find( '.lunara-image-studio-mode' ).val() || card.attr( 'data-mode' ) || 'auto' );
		var detail = {
			origin: 'review_image_studio',
			slot: slot,
			mode: mode,
			attachmentId: Number( ( overrides && typeof overrides.attachmentId !== 'undefined' ) ? overrides.attachmentId : ( card.attr( 'data-resolved-attachment-id' ) || 0 ) ),
			url: String( ( overrides && typeof overrides.url !== 'undefined' ) ? overrides.url : ( card.attr( 'data-resolved-url' ) || '' ) ),
			width: Number( ( overrides && typeof overrides.width !== 'undefined' ) ? overrides.width : ( card.attr( 'data-resolved-width' ) || 0 ) ),
			height: Number( ( overrides && typeof overrides.height !== 'undefined' ) ? overrides.height : ( card.attr( 'data-resolved-height' ) || 0 ) )
		};
		if ( el && typeof document !== 'undefined' && typeof window.CustomEvent === 'function' ) {
			document.dispatchEvent( new window.CustomEvent( 'lunara:image-source-changed', { detail: detail } ) );
		}
	}

	function setPreview( card, url ) {
		var preview = card.find( '.lunara-image-studio-preview' );
		if ( url ) {
			preview.html( '' );
			var img = $( '<img>' ).attr( 'src', url ).attr( 'alt', '' );
			preview.append( img );
		} else {
			preview.html( '' );
			preview.append( $( '<span>' ).text( config.empty || 'No image selected' ) );
		}
	}

	$( document ).on( 'click', '.lunara-image-studio-retry', function ( event ) {
		event.preventDefault();
		var button = $( this );
		var studio = button.closest( '.lunara-image-studio' );
		var status = studio.find( '.lunara-image-studio-retry-status' );
		button.prop( 'disabled', true );
		status.text( config.retryPending );
		$.post( config.ajaxUrl, { action: config.retryAction, review_id: studio.attr( 'data-review-id' ), nonce: button.attr( 'data-nonce' ), run_now: '1' } )
			.done( function ( response ) {
				status.text( response && response.data && response.data.message ? response.data.message : config.retryFailed );
			} ).fail( function () { status.text( config.retryFailed ); } )
			.always( function () { button.prop( 'disabled', false ); } );
	} );

	function selectImage( card ) {
		if ( ! wp || ! wp.media ) {
			return;
		}
		var frame = wp.media( {
			title: config.title || 'Choose Review artwork',
			button: { text: config.button || 'Use this image' },
			library: { type: 'image' },
			multiple: false
		} );

		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first().toJSON();
			var fullUrl = String( attachment.url || '' );
			var previewUrl = attachment.sizes && attachment.sizes.medium_large
				? attachment.sizes.medium_large.url
				: fullUrl;
			var width = Number( attachment.width || ( attachment.sizes && attachment.sizes.full && attachment.sizes.full.width ) || 0 );
			var height = Number( attachment.height || ( attachment.sizes && attachment.sizes.full && attachment.sizes.full.height ) || 0 );

			card.attr( 'data-custom-url', fullUrl );
			card.attr( 'data-custom-attachment-id', String( attachment.id || 0 ) );
			card.attr( 'data-custom-width', String( width ) );
			card.attr( 'data-custom-height', String( height ) );
			card.attr( 'data-resolved-url', fullUrl );
			card.attr( 'data-resolved-attachment-id', String( attachment.id || 0 ) );
			card.attr( 'data-resolved-width', String( width ) );
			card.attr( 'data-resolved-height', String( height ) );
			card.attr( 'data-mode', 'custom' );

			card.find( '.lunara-image-studio-id' ).val( attachment.id ).trigger( 'change' );
			card.find( '.lunara-image-studio-clear' ).val( '0' );
			card.find( '.lunara-image-studio-mode' ).val( 'custom' );
			setPreview( card, previewUrl );
			emitSourceChanged( card, {
				mode: 'custom',
				attachmentId: Number( attachment.id || 0 ),
				url: fullUrl,
				width: width,
				height: height
			} );
		} );

		frame.open();
	}

	$( document ).on( 'click', '.lunara-image-studio-select', function ( event ) {
		event.preventDefault();
		selectImage( $( this ).closest( '.lunara-image-studio-card' ) );
	} );

	$( document ).on( 'click', '.lunara-image-studio-remove', function ( event ) {
		event.preventDefault();
		var card = $( this ).closest( '.lunara-image-studio-card' );
		var mode = String( card.find( '.lunara-image-studio-mode' ).val() || 'custom' );
		card.attr( 'data-custom-url', '' );
		card.attr( 'data-custom-attachment-id', '0' );
		card.attr( 'data-custom-width', '0' );
		card.attr( 'data-custom-height', '0' );
		card.find( '.lunara-image-studio-id' ).val( '0' ).trigger( 'change' );
		card.find( '.lunara-image-studio-clear' ).val( '1' );

		if ( mode === 'auto' ) {
			var autoUrl = String( card.attr( 'data-auto-url' ) || '' );
			var autoId = Number( card.attr( 'data-auto-attachment-id' ) || 0 );
			var autoW = Number( card.attr( 'data-auto-width' ) || 0 );
			var autoH = Number( card.attr( 'data-auto-height' ) || 0 );
			card.attr( 'data-resolved-url', autoUrl );
			card.attr( 'data-resolved-attachment-id', String( autoId ) );
			card.attr( 'data-resolved-width', String( autoW ) );
			card.attr( 'data-resolved-height', String( autoH ) );
			setPreview( card, autoUrl );
			emitSourceChanged( card, { mode: 'auto', attachmentId: autoId, url: autoUrl, width: autoW, height: autoH } );
		} else {
			card.attr( 'data-resolved-url', '' );
			card.attr( 'data-resolved-attachment-id', '0' );
			card.attr( 'data-resolved-width', '0' );
			card.attr( 'data-resolved-height', '0' );
			setPreview( card, '' );
			emitSourceChanged( card, { mode: mode, attachmentId: 0, url: '', width: 0, height: 0 } );
		}
	} );

	$( document ).on( 'change', '.lunara-image-studio-mode', function () {
		var card = $( this ).closest( '.lunara-image-studio-card' );
		var mode = String( $( this ).val() || 'off' );
		card.attr( 'data-mode', mode );

		if ( mode === 'off' ) {
			card.attr( 'data-resolved-url', '' );
			card.attr( 'data-resolved-attachment-id', '0' );
			setPreview( card, '' );
			emitSourceChanged( card, { mode: 'off', attachmentId: 0, url: '', width: 0, height: 0 } );
			return;
		}

		if ( mode === 'auto' ) {
			var autoUrl = String( card.attr( 'data-auto-url' ) || '' );
			var autoId = Number( card.attr( 'data-auto-attachment-id' ) || 0 );
			var autoW = Number( card.attr( 'data-auto-width' ) || 0 );
			var autoH = Number( card.attr( 'data-auto-height' ) || 0 );
			card.attr( 'data-resolved-url', autoUrl );
			card.attr( 'data-resolved-attachment-id', String( autoId ) );
			card.attr( 'data-resolved-width', String( autoW ) );
			card.attr( 'data-resolved-height', String( autoH ) );
			setPreview( card, autoUrl );
			emitSourceChanged( card, { mode: 'auto', attachmentId: autoId, url: autoUrl, width: autoW, height: autoH } );
			return;
		}

		var customUrl = String( card.attr( 'data-custom-url' ) || card.attr( 'data-resolved-url' ) || '' );
		var customId = Number( card.find( '.lunara-image-studio-id' ).val() || card.attr( 'data-custom-attachment-id' ) || 0 );
		var customW = Number( card.attr( 'data-custom-width' ) || card.attr( 'data-resolved-width' ) || 0 );
		var customH = Number( card.attr( 'data-custom-height' ) || card.attr( 'data-resolved-height' ) || 0 );
		if ( ! customId ) {
			customUrl = '';
		}
		card.attr( 'data-resolved-url', customUrl );
		card.attr( 'data-resolved-attachment-id', String( customId ) );
		setPreview( card, customUrl );
		emitSourceChanged( card, { mode: 'custom', attachmentId: customId, url: customUrl, width: customW, height: customH } );
	} );

	$( '.lunara-image-studio-mode' ).each( function () {
		var card = $( this ).closest( '.lunara-image-studio-card' );
		var mode = String( $( this ).val() || 'auto' );
		card.attr( 'data-mode', mode );
		if ( mode === 'custom' ) {
			card.attr( 'data-custom-url', card.attr( 'data-resolved-url' ) || '' );
			card.attr( 'data-custom-attachment-id', card.attr( 'data-resolved-attachment-id' ) || '0' );
			card.attr( 'data-custom-width', card.attr( 'data-resolved-width' ) || '0' );
			card.attr( 'data-custom-height', card.attr( 'data-resolved-height' ) || '0' );
		}
	} );
}( window.jQuery, window.wp ) );
