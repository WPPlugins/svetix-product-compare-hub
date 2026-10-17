/*!
 * Product Compare Hub — admin script: color pickers, color repeater with
 * media-library galleries, glossary repeater and the attribute schema editor.
 */
jQuery( function ( $ ) {
	'use strict';

	var L = window.svpcxAdminMeta || {};

	function initColorPicker( context ) {
		$( '.pcx-color-hex-picker', context ).wpColorPicker();
	}

	function renderThumbs( $thumbs, urls ) {
		$thumbs.empty();
		urls.forEach( function ( url ) {
			$thumbs.append( '<span class="pcx-color-thumb"><img src="' + url + '" alt=""><i class="pcx-thumb-remove" data-remove-thumb>&times;</i></span>' );
		} );
	}

	/* Cover image ---------------------------------------------------- */
	var $coverBox = $( '.pcx-cover-image-box' );
	if ( $coverBox.length ) {
		var $coverHidden = $coverBox.find( '#svpcx_cover_image' );
		var $coverThumbs = $coverBox.find( '[data-cover-thumbs]' );
		var renderCoverThumb = function ( url ) {
			$coverThumbs.empty();
			if ( url ) {
				$coverThumbs.append( '<span class="pcx-color-thumb"><img src="' + url + '" alt=""><i class="pcx-thumb-remove" data-remove-cover-image>&times;</i></span>' );
			}
		};
		$coverBox.on( 'click', '.pcx-manage-cover-image', function ( e ) {
			e.preventDefault();
			var frame = wp.media( { title: L.coverTitle || 'Select an image', button: { text: L.coverButton || 'Use this image' }, multiple: false } );
			frame.on( 'select', function () {
				var a   = frame.state().get( 'selection' ).first().toJSON();
				var url = ( a.sizes && a.sizes.large ) ? a.sizes.large.url : a.url;
				$coverHidden.val( url );
				renderCoverThumb( url );
			} );
			frame.open();
		} );
		$coverBox.on( 'click', '[data-remove-cover-image]', function () {
			$coverHidden.val( '' );
			renderCoverThumb( '' );
		} );
	}

	/* Colors repeater ------------------------------------------------ */
	var $colorsRepeater = $( '#pcx-colors-repeater' );
	if ( $colorsRepeater.length ) {
		$( '#pcx-add-color' ).on( 'click', function () {
			var index    = parseInt( $colorsRepeater.attr( 'data-index' ), 10 ) || 0;
			var template = $( '#tmpl-pcx-color-row' ).html().replace( /__INDEX__/g, index );
			var $row     = $( template );
			$colorsRepeater.find( '.pcx-color-rows' ).append( $row );
			initColorPicker( $row );
			$colorsRepeater.attr( 'data-index', index + 1 );
		} );
		$( document ).on( 'click', '.pcx-remove-color', function () {
			$( this ).closest( '.pcx-color-row' ).remove();
		} );
		$( document ).on( 'click', '.pcx-manage-images', function ( e ) {
			e.preventDefault();
			var $row    = $( this ).closest( '.pcx-color-row' );
			var $hidden = $row.find( '.pcx-color-images-json' );
			var $thumbs = $row.find( '[data-thumbs]' );
			var frame   = wp.media( { title: L.mediaTitle || 'Select images', button: { text: L.mediaButton || 'Use these images' }, multiple: true } );
			frame.on( 'select', function () {
				var newUrls = frame.state().get( 'selection' ).toJSON().map( function ( a ) {
					return ( a.sizes && a.sizes.large ) ? a.sizes.large.url : a.url;
				} );
				var existing = [];
				try { existing = JSON.parse( $hidden.val() || '[]' ); } catch ( err ) { existing = []; }
				var merged = existing.concat( newUrls );
				$hidden.val( JSON.stringify( merged ) );
				renderThumbs( $thumbs, merged );
			} );
			frame.open();
		} );
		$( document ).on( 'click', '[data-remove-thumb]', function () {
			var $thumb  = $( this ).closest( '.pcx-color-thumb' );
			var $hidden = $( this ).closest( '.pcx-color-row' ).find( '.pcx-color-images-json' );
			var index   = $thumb.index();
			var urls    = [];
			try { urls = JSON.parse( $hidden.val() || '[]' ); } catch ( err ) { urls = []; }
			urls.splice( index, 1 );
			$hidden.val( JSON.stringify( urls ) );
			$thumb.remove();
		} );
	}
	initColorPicker( document );

	/* Glossary repeater ---------------------------------------------- */
	var $glossaryRepeater = $( '#pcx-glossary-repeater' );
	if ( $glossaryRepeater.length ) {
		$( '#pcx-add-glossary' ).on( 'click', function () {
			var index    = parseInt( $glossaryRepeater.attr( 'data-index' ), 10 ) || 0;
			var template = $( '#tmpl-pcx-glossary-row' ).html().replace( /__INDEX__/g, index );
			$glossaryRepeater.find( '.pcx-glossary-rows' ).append( template );
			$glossaryRepeater.attr( 'data-index', index + 1 );
		} );
		$( document ).on( 'click', '.pcx-remove-glossary', function () {
			$( this ).closest( '.pcx-glossary-row' ).remove();
		} );
	}

	/* Attribute schema editor ---------------------------------------- */
	var $schema = $( '#pcx-schema-groups' );
	if ( $schema.length ) {
		function makeSortable( $el, handle, cls ) {
			$el.sortable( { handle: handle, axis: 'y', placeholder: 'pcx-order-placeholder', forcePlaceholderSize: true, items: '> ' + cls } );
		}
		makeSortable( $schema, '.pcx-group-handle', '.pcx-schema-group' );
		$schema.find( '[data-attrs]' ).each( function () {
			makeSortable( $( this ), '.pcx-order-handle', '.pcx-schema-attr' );
		} );

		function groupIndexOf( $group ) {
			// The group index is taken from the hidden key input name: svpcx_groups[N][key].
			var name = $group.find( 'input[type=hidden]' ).first().attr( 'name' ) || '';
			var m    = name.match( /svpcx_groups\[(\d+)\]/ );
			return m ? parseInt( m[ 1 ], 10 ) : 0;
		}

		$( '#pcx-add-group' ).on( 'click', function () {
			var index = parseInt( $schema.attr( 'data-index' ), 10 ) || 0;
			var html  = $( '#tmpl-pcx-schema-group' ).html().replace( /__G__/g, index );
			var $g    = $( html );
			$schema.append( $g );
			makeSortable( $g.find( '[data-attrs]' ), '.pcx-order-handle', '.pcx-schema-attr' );
			$schema.attr( 'data-index', index + 1 );
			$g.find( '.pcx-schema-group-title' ).trigger( 'focus' );
		} );

		$schema.on( 'click', '.pcx-add-attr', function () {
			var $group  = $( this ).closest( '[data-group]' );
			var $attrs  = $group.find( '[data-attrs]' );
			var gi      = groupIndexOf( $group );
			var ai      = parseInt( $attrs.attr( 'data-index' ), 10 ) || 0;
			var html    = $( '#tmpl-pcx-schema-attr' ).html().replace( /__G__/g, gi ).replace( /__A__/g, ai );
			$attrs.append( html );
			$attrs.attr( 'data-index', ai + 1 );
			$attrs.find( '.pcx-schema-attr' ).last().find( 'input[type=text]' ).first().trigger( 'focus' );
		} );

		$schema.on( 'click', '.pcx-remove-attr', function () {
			$( this ).closest( '.pcx-schema-attr' ).remove();
		} );
		$schema.on( 'click', '.pcx-remove-group', function () {
			var $group = $( this ).closest( '[data-group]' );
			if ( $group.find( '.pcx-schema-attr' ).length && ! window.confirm( L.confirmRemove || 'Remove this group?' ) ) {
				return;
			}
			$group.remove();
		} );

		// Before submitting, renumber the field names so the server receives
		// groups and attributes in the order shown on screen.
		$( '#pcx-schema-form' ).on( 'submit', function () {
			$schema.find( '[data-group]' ).each( function ( gi ) {
				var $group = $( this );
				$group.find( '> .pcx-schema-group-head [name]' ).each( function () {
					this.name = this.name.replace( /svpcx_groups\[[^\]]*\]/, 'svpcx_groups[' + gi + ']' );
				} );
				$group.find( '[data-attr]' ).each( function ( ai ) {
					$( this ).find( '[name]' ).each( function () {
						this.name = this.name.replace( /svpcx_groups\[[^\]]*\]\[attributes\]\[[^\]]*\]/, 'svpcx_groups[' + gi + '][attributes][' + ai + ']' );
					} );
				} );
			} );
		} );
	}

	/* Language icons (Settings > Languages) ------------------------- */
	$( '.pcx-admin-wrap' ).on( 'click', '.pcx-lang-icon-pick', function ( e ) {
		e.preventDefault();
		if ( ! window.wp || ! wp.media ) { return; }
		var $cell  = $( this ).closest( '.pcx-lang-icon-cell' );
		var $input = $cell.find( '.pcx-lang-icon-url' );
		var frame  = wp.media( { title: L.iconTitle || 'Choose an icon', button: { text: L.iconButton || 'Use this icon' }, multiple: false, library: { type: 'image' } } );
		frame.on( 'select', function () {
			var a   = frame.state().get( 'selection' ).first().toJSON();
			var big = $cell.find( '.pcx-app-icon-preview' ).length > 0;
			var url = ( ! big && a.sizes && a.sizes.thumbnail ) ? a.sizes.thumbnail.url : a.url;
			$input.val( url );
			$cell.find( '.pcx-lang-icon-preview' ).html( '<img class="pcx-lang-icon" src="' + url + '" alt="" width="' + ( big ? 48 : 24 ) + '" height="' + ( big ? 48 : 16 ) + '">' );
			$cell.find( '.pcx-lang-icon-reset' ).prop( 'disabled', false );
		} );
		frame.open();
	} ).on( 'click', '.pcx-lang-icon-reset', function ( e ) {
		e.preventDefault();
		var $cell  = $( this ).closest( '.pcx-lang-icon-cell' );
		var $input = $cell.find( '.pcx-lang-icon-url' );
		$input.val( '' );
		var def = $input.data( 'default-flag' ) || '';
		$cell.find( '.pcx-lang-icon-preview' ).html( def.indexOf( '<img' ) === 0 ? def : '<span class="pcx-lang-icon pcx-lang-flag">' + def + '</span>' );
		$( this ).prop( 'disabled', true );
	} );
} );
