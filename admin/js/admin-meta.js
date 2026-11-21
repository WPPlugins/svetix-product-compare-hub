/*!
 * Product Compare Hub — admin script: product image picker (media library)
 * and the attribute schema editor (sortable groups and attributes).
 */
jQuery( function ( $ ) {
	'use strict';

	var L = window.svpcxAdminMeta || {};

	/* Product image ------------------------------------------------- */
	var $imageBox = $( '.pcx-main-image-box' );
	if ( $imageBox.length ) {
		var $imageHidden = $imageBox.find( '#svpcx_cover_image' );
		var $imageThumbs = $imageBox.find( '[data-main-image-thumbs]' );
		var renderThumb  = function ( url ) {
			$imageThumbs.empty();
			if ( url ) {
				$imageThumbs.append( '<span class="pcx-image-thumb"><img src="' + url + '" alt=""><i class="pcx-thumb-remove" data-remove-main-image>&times;</i></span>' );
			}
		};
		$imageBox.on( 'click', '.pcx-pick-main-image', function ( e ) {
			e.preventDefault();
			if ( ! window.wp || ! wp.media ) { return; }
			var frame = wp.media( { title: L.imageTitle || 'Select an image', button: { text: L.imageButton || 'Use this image' }, multiple: false, library: { type: 'image' } } );
			frame.on( 'select', function () {
				var a   = frame.state().get( 'selection' ).first().toJSON();
				var url = ( a.sizes && a.sizes.large ) ? a.sizes.large.url : a.url;
				$imageHidden.val( url );
				renderThumb( url );
			} );
			frame.open();
		} );
		$imageBox.on( 'click', '[data-remove-main-image]', function () {
			$imageHidden.val( '' );
			renderThumb( '' );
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
} );
