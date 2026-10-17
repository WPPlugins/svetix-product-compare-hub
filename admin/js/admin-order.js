/*!
 * Product Compare Hub — pagina "Catalog order": trascinamento (jQuery UI
 * Sortable, incluso nel core di WordPress) con salvataggio automatico via
 * AJAX ad ogni spostamento, ricerca live nell'elenco modelli e pulsanti
 * "Reimposta" per tornare all'ordine predefinito.
 */
jQuery( function ( $ ) {
	'use strict';

	if ( 'undefined' === typeof svpcxAdminOrder ) {
		return;
	}

	var strings = svpcxAdminOrder.strings || {};

	/**
	 * Legge l'ordine attuale di un elenco dal DOM (attributo data-id di ogni riga).
	 */
	function readOrder( $list ) {
		var ids = [];
		$list.find( '.pcx-order-item' ).each( function () {
			ids.push( $( this ).attr( 'data-id' ) );
		} );
		return ids;
	}

	/**
	 * Salva via AJAX l'ordine di un elenco, mostrando lo stato del
	 * salvataggio nello <span> di stato collegato (accanto al titolo o alla
	 * ricerca, secondo l'elenco).
	 */
	function saveOrder( $list ) {
		var type   = $list.attr( 'data-order-type' );
		var $status = $( '#pcx-order-' + type + '-status' );
		var ids    = readOrder( $list );

		$status.text( strings.saving || '' ).removeClass( 'pcx-order-status-error' );

		$.post( svpcxAdminOrder.ajaxUrl, {
			action: 'svpcx_save_manual_order',
			nonce:  svpcxAdminOrder.nonce,
			type:   type,
			ids:    ids,
		} ).done( function ( response ) {
			if ( response && response.success ) {
				$status.text( strings.saved || '' );
			} else {
				$status.text( strings.saveError || '' ).addClass( 'pcx-order-status-error' );
			}
		} ).fail( function () {
			$status.text( strings.saveError || '' ).addClass( 'pcx-order-status-error' );
		} );
	}

	$( '.pcx-order-list' ).each( function () {
		var $list = $( this );
		$list.sortable( {
			handle:               '.pcx-order-handle',
			axis:                 'y',
			containment:          'parent',
			placeholder:          'pcx-order-placeholder',
			forcePlaceholderSize: true,
			update:               function () {
				saveOrder( $list );
			},
		} );
	} );

	/* -------------------------------------------------------------- */
	/* Ricerca live nell'elenco modelli (nasconde solo, non tocca      */
	/* l'ordine reale salvato: il trascinamento resta invariato).      */
	/* -------------------------------------------------------------- */
	var $search       = $( '#pcx-order-products-search' );
	var $productsList   = $( '#pcx-order-products-list' );
	var $productsStatus = $( '#pcx-order-products-status' );

	$search.on( 'input', function () {
		var query = $( this ).val().toLowerCase().trim();
		var visible = 0;

		$productsList.find( '.pcx-order-item' ).each( function () {
			var $row = $( this );
			var match = ! query || -1 !== ( $row.attr( 'data-search' ) || '' ).indexOf( query );
			$row.toggle( match );
			if ( match ) {
				visible++;
			}
		} );

		if ( query && 0 === visible ) {
			$productsStatus.text( strings.noResults || '' );
		} else {
			$productsStatus.text( '' );
		}
	} );

	/* -------------------------------------------------------------- */
	/* Pulsanti "Reimposta": tornano all'ordine predefinito salvando   */
	/* un elenco vuoto, poi ricaricano la pagina per mostrarlo subito. */
	/* -------------------------------------------------------------- */
	function resetOrder( type ) {
		if ( ! window.confirm( strings.confirmReset || '' ) ) {
			return;
		}
		$.post( svpcxAdminOrder.ajaxUrl, {
			action: 'svpcx_save_manual_order',
			nonce:  svpcxAdminOrder.nonce,
			type:   type,
			ids:    [],
		} ).done( function ( response ) {
			if ( response && response.success ) {
				window.location.reload();
			}
		} );
	}

	$( '#pcx-order-brands-reset' ).on( 'click', function () {
		resetOrder( 'brands' );
	} );
	$( '#pcx-order-products-reset' ).on( 'click', function () {
		resetOrder( 'products' );
	} );
} );
