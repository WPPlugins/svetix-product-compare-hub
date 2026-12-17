/*!
 * Product Compare Hub — public script (vanilla JS, no dependencies).
 * Handles: compare selection and floating bar (persisted in localStorage),
 * the comparison modal, AJAX filters and live search in the catalog,
 * "load more".
 */
( function () {
	'use strict';

	if ( typeof window.svpcxData === 'undefined' ) {
		return;
	}

	var STORAGE_KEY   = 'svpcx_compare_items';
	var parsedCompare = parseInt( svpcxData.maxCompare, 10 );
	var MAX_COMPARE   = isNaN( parsedCompare ) ? 0 : parsedCompare;
	var compareItems  = readStorage();

	/* ------------------------------------------------------------------ */
	/* Utility                                                             */
	/* ------------------------------------------------------------------ */
	function qs( sel, ctx ) {
		return ( ctx || document ).querySelector( sel );
	}
	function qsa( sel, ctx ) {
		return Array.prototype.slice.call( ( ctx || document ).querySelectorAll( sel ) );
	}
	function debounce( fn, wait ) {
		var t;
		return function () {
			var args = arguments, ctx = this;
			window.clearTimeout( t );
			t = window.setTimeout( function () { fn.apply( ctx, args ); }, wait );
		};
	}

	function readStorage() {
		try {
			var raw  = window.localStorage.getItem( STORAGE_KEY );
			var data = raw ? JSON.parse( raw ) : [];
			return Array.isArray( data ) ? data : [];
		} catch ( e ) {
			return [];
		}
	}
	function writeStorage( items ) {
		try {
			window.localStorage.setItem( STORAGE_KEY, JSON.stringify( items ) );
		} catch ( e ) { /* localStorage non disponibile: il confronto resta solo per la sessione corrente */ }
	}

	/* ------------------------------------------------------------------ */
	/* Modali generiche (apertura/chiusura animata + esc + click esterno)  */
	/* ------------------------------------------------------------------ */
	function openOverlay( el ) {
		if ( ! el ) return;
		el.hidden = false;
		window.requestAnimationFrame( function () { el.classList.add( 'is-open' ); } );
	}
	function closeOverlay( el ) {
		if ( ! el ) return;
		el.classList.remove( 'is-open' );
		window.setTimeout( function () { el.hidden = true; }, 250 );
	}
	function wireOverlay( overlayId, closeBtnId ) {
		var overlay = document.getElementById( overlayId );
		if ( ! overlay ) return;
		var closeBtn = document.getElementById( closeBtnId );
		if ( closeBtn ) {
			closeBtn.addEventListener( 'click', function () { closeOverlay( overlay ); } );
		}
		overlay.addEventListener( 'click', function ( e ) {
			if ( e.target === overlay ) closeOverlay( overlay );
		} );
	}
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key ) {
			qsa( '.pcx-modal-overlay.is-open' ).forEach( closeOverlay );
		}
	} );

	/* ------------------------------------------------------------------ */
	/* Confronto: stato condiviso, barra flottante e tabella in modale     */
	/* ------------------------------------------------------------------ */
	function isSelected( id ) {
		return compareItems.some( function ( it ) { return String( it.id ) === String( id ); } );
	}
	function addItem( item ) {
		if ( ! item.id || isSelected( item.id ) ) return true;
		if ( MAX_COMPARE > 0 && compareItems.length >= MAX_COMPARE ) {
			window.alert( ( svpcxData.i18n.compareLimit || '' ).replace( '%d', MAX_COMPARE ) );
			return false;
		}
		compareItems.push( item );
		writeStorage( compareItems );
		renderBar();
		return true;
	}
	function removeItem( id ) {
		compareItems = compareItems.filter( function ( it ) { return String( it.id ) !== String( id ); } );
		writeStorage( compareItems );
		renderBar();
		syncCheckboxes();
	}
	function clearItems() {
		compareItems = [];
		writeStorage( compareItems );
		renderBar();
		syncCheckboxes();
	}

	function syncCheckboxes() {
		qsa( '[data-pcx-compare-checkbox]' ).forEach( function ( cb ) {
			var checked = isSelected( cb.value );
			cb.checked  = checked;
			var label   = cb.closest( '.pcx-compare-toggle' );
			if ( label ) label.classList.toggle( 'is-checked', checked );
		} );
	}

	function renderBar() {
		var bar = qs( '#pcx-compare-bar' );
		if ( ! bar ) return;

		if ( 0 === compareItems.length ) {
			bar.classList.remove( 'is-open' );
			window.setTimeout( function () { bar.hidden = true; }, 350 );
			return;
		}

		bar.hidden = false;
		window.requestAnimationFrame( function () { bar.classList.add( 'is-open' ); } );

		var thumbsWrap = qs( '#pcx-compare-bar-thumbs' );
		if ( thumbsWrap ) {
			thumbsWrap.innerHTML = compareItems.slice( 0, 4 ).map( function ( it ) {
				return '<img src="' + ( it.thumb || '' ) + '" alt="">';
			} ).join( '' );
		}
		var countEl = qs( '#pcx-compare-bar-count' );
		if ( countEl ) {
			countEl.textContent = compareItems.length + ' ' + ( svpcxData.i18n.selected || '' );
		}
		var openBtn = qs( '#pcx-compare-bar-open' );
		if ( openBtn ) openBtn.disabled = compareItems.length < 2;
	}

	function fetchCompare() {
		var content = qs( '#pcx-compare-content' );
		if ( ! content ) return;

		if ( 0 === compareItems.length ) {
			content.innerHTML = '<p class="pcx-empty"></p>';
			closeOverlay( qs( '#pcx-compare-overlay' ) );
			return;
		}

		var body = new URLSearchParams();
		body.append( 'action', 'svpcx_get_compare' );
		body.append( 'nonce', svpcxData.nonce );
		compareItems.forEach( function ( it ) { body.append( 'ids[]', it.id ); } );

		fetch( svpcxData.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( res && res.success ) {
					content.innerHTML = res.data.html;
				}
			} )
			.catch( function () {} );
	}

	function openCompareModal() {
		var overlay = qs( '#pcx-compare-overlay' );
		var content = qs( '#pcx-compare-content' );
		if ( ! overlay || ! content ) return;
		content.innerHTML = '<p class="pcx-empty">' + ( svpcxData.i18n.loading || '' ) + '</p>';
		openOverlay( overlay );
		fetchCompare();
	}

	function initCompare() {
		// Checkbox "Confronta" nelle card del catalogo (delega: funziona anche su card caricate via AJAX).
		document.addEventListener( 'change', function ( e ) {
			var cb = e.target.closest( '[data-pcx-compare-checkbox]' );
			if ( ! cb ) return;
			var card = cb.closest( '.pcx-card' );
			if ( cb.checked ) {
				var img = card ? card.querySelector( '.pcx-card-media img' ) : null;
				var ok  = addItem( {
					id:    cb.value,
					name:  card ? card.getAttribute( 'data-name' ) : '',
					thumb: img ? img.src : '',
				} );
				if ( ! ok ) { cb.checked = false; return; }
			} else {
				removeItem( cb.value );
			}
			var label = cb.closest( '.pcx-compare-toggle' );
			if ( label ) label.classList.toggle( 'is-checked', cb.checked );
		} );

		// Bottone "Aggiungi al confronto" nella scheda prodotto singola.
		document.addEventListener( 'click', function ( e ) {
			var addBtn = e.target.closest( '[data-pcx-add-compare]' );
			if ( ! addBtn ) return;
			var heroImg = qs( '.pcx-hero-image' );
			var titleEl = qs( '.pcx-single-title' );
			var ok = addItem( {
				id:    addBtn.getAttribute( 'data-pcx-add-compare' ),
				name:  titleEl ? titleEl.textContent.trim() : '',
				thumb: heroImg ? heroImg.src : '',
			} );
			if ( ok ) {
				addBtn.classList.add( 'is-added' );
				window.setTimeout( function () { addBtn.classList.remove( 'is-added' ); }, 1800 );
			}
		} );

		// Rimozione di un prodotto direttamente dalla tabella di confronto in modale.
		document.addEventListener( 'click', function ( e ) {
			var rm = e.target.closest( '.pcx-compare-remove' );
			if ( ! rm ) return;
			removeItem( rm.getAttribute( 'data-remove' ) );
			if ( compareItems.length > 0 ) {
				fetchCompare();
			} else {
				closeOverlay( qs( '#pcx-compare-overlay' ) );
			}
		} );

		var openBtn  = qs( '#pcx-compare-bar-open' );
		var clearBtn = qs( '#pcx-compare-bar-clear' );
		if ( openBtn ) openBtn.addEventListener( 'click', openCompareModal );
		if ( clearBtn ) clearBtn.addEventListener( 'click', clearItems );
	}

	/* ------------------------------------------------------------------ */
	/* Pillole varianti RAM/memoria (interazione visiva)                   */
	/* ------------------------------------------------------------------ */
	function initVariantPills() {
		document.addEventListener( 'click', function ( e ) {
			var pill = e.target.closest( '.pcx-pill' );
			if ( ! pill ) return;
			var group = pill.closest( '.pcx-pills' );
			if ( ! group ) return;
			qsa( '.pcx-pill', group ).forEach( function ( p ) { p.classList.toggle( 'is-active', p === pill ); } );
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Catalog: filters, live search and "load more"                        */
	/* ------------------------------------------------------------------ */
	function initCatalog() {
		var root = qs( '.pcx-catalog[data-pcx-catalog]' );
		if ( ! root ) return;

		var grid         = qs( '#pcx-catalog-grid', root );
		var perPage      = parseInt( root.getAttribute( 'data-per-page' ), 10 );
		if ( isNaN( perPage ) ) { perPage = 12; }
		var loadMoreBtn  = qs( '#pcx-load-more', root );
		var resultsCount = qs( '#pcx-results-count', root );
		var filterToggle = qs( '#pcx-filter-toggle', root );
		var filtersPanel = qs( '#pcx-filters', root );
		var searchInput  = qs( '#pcx-search-input', root );
		var resetBtn     = qs( '#pcx-filters-reset', root );
		var toggleCount  = qs( '#pcx-filter-toggle-count', root );
		var allChecks    = qsa( 'input[data-pcx-filter]', root );
		var brandChecks  = allChecks.filter( function ( c ) { return 'pcx-filter-brand[]' === c.name; } );
		var catChecks    = allChecks.filter( function ( c ) { return 'pcx-filter-category[]' === c.name; } );
		var attrChecks   = allChecks.filter( function ( c ) { return 0 === c.name.indexOf( 'pcx-filter-attr[' ); } );
		var modelSelect  = qs( '#pcx-filter-model', root );

		if ( filterToggle && filtersPanel ) {
			filterToggle.addEventListener( 'click', function () {
				var open = filtersPanel.classList.toggle( 'is-open' );
				filterToggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			} );
		}

		qsa( '.pcx-filter-more-toggle', root ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var group = btn.closest( '.pcx-filter-group' );
				if ( group ) {
					qsa( '.pcx-filter-extra', group ).forEach( function ( el ) { el.hidden = false; } );
				}
				btn.hidden = true;
			} );
		} );

		/* -------------------------------------------------------------- */
		/* Stile barra filtri "In linea" (vedi PCX_Admin::toolbar_styles() */
		/* e .pcx-toolbar-style-inline in public.css): ogni gruppo diventa */
		/* un pulsante a tendina indipendente con pannello flottante,      */
		/* invece di restare dentro il pannello unico sempre aperto.       */
		/* Attivo SOLO quando il contenitore ha questa classe: per tutti   */
		/* gli altri stili (minimal/gradient/dark/soft/glass) il markup    */
		/* resta quello di sempre, questa funzione non interviene affatto. */
		/* Sposta i nodi DOM esistenti (h4, .pcx-filter-options/.pcx-     */
		/* dropdown, pulsante info) invece di ricrearli: gli <input>/      */
		/* <select> restano gli stessi elementi a cui vengono agganciati   */
		/* i listener più sotto in questa stessa funzione, solo spostati.  */
		if ( root.classList.contains( 'pcx-toolbar-style-inline' ) && filtersPanel && ! filtersPanel.dataset.pcxInlineBuilt ) {
			filtersPanel.dataset.pcxInlineBuilt = '1';

			var closeAllInlineGroups = function () {
				qsa( '.pcx-filter-group.pcx-inline-open', filtersPanel ).forEach( function ( g ) {
					g.classList.remove( 'pcx-inline-open' );
					var t = qs( '.pcx-inline-trigger', g );
					if ( t ) t.setAttribute( 'aria-expanded', 'false' );
				} );
			};

			qsa( ':scope > .pcx-filter-group', filtersPanel ).forEach( function ( group ) {
				var h4 = qs( ':scope > h4', group );
				if ( ! h4 ) return;

				var infoBtn = qs( '.pcx-info-btn', h4 );
				var labelText = '';
				Array.prototype.forEach.call( h4.childNodes, function ( n ) { if ( n.nodeType === 3 ) labelText += n.textContent; } );
				labelText = labelText.trim();

				var trigger = document.createElement( 'button' );
				trigger.type = 'button';
				trigger.className = 'pcx-inline-trigger';
				trigger.setAttribute( 'aria-expanded', 'false' );
				var labelSpan = document.createElement( 'span' );
				labelSpan.textContent = labelText;
				trigger.appendChild( labelSpan );
				var chevron = document.createElement( 'span' );
				chevron.className = 'pcx-inline-chevron';
				chevron.setAttribute( 'aria-hidden', 'true' );
				trigger.appendChild( chevron );

				var panel = document.createElement( 'div' );
				panel.className = 'pcx-inline-panel';
				qsa( ':scope > *', group ).forEach( function ( child ) {
					if ( child !== h4 && child !== infoBtn ) panel.appendChild( child );
				} );
				h4.remove();

				group.appendChild( trigger );
				if ( infoBtn ) group.appendChild( infoBtn );
				group.appendChild( panel );

				trigger.addEventListener( 'click', function ( e ) {
					e.stopPropagation();
					var isOpen = group.classList.contains( 'pcx-inline-open' );
					closeAllInlineGroups();
					if ( ! isOpen ) {
						group.classList.add( 'pcx-inline-open' );
						trigger.setAttribute( 'aria-expanded', 'true' );
					}
				} );
			} );

			document.addEventListener( 'click', function ( e ) {
				if ( ! filtersPanel.contains( e.target ) ) closeAllInlineGroups();
			} );
			document.addEventListener( 'keydown', function ( e ) {
				if ( 'Escape' === e.key ) closeAllInlineGroups();
			} );
		}

		function checkedValues( checks ) {
			return checks.filter( function ( c ) { return c.checked; } ).map( function ( c ) { return c.value; } );
		}

		var modelsData = [];
		try {
			modelsData = JSON.parse( root.getAttribute( 'data-pcx-models' ) || '[]' );
		} catch ( e ) {
			modelsData = [];
		}

		/**
		 * Rebuilds the "Product" dropdown according to the brands currently
		 * ticked: flat list for exactly one brand, grouped by brand otherwise.
		 */
		function populateModelSelect( brandSlugs, keepValue ) {
			if ( ! modelSelect ) return;
			var previousValue   = keepValue ? modelSelect.value : '';
			var placeholderText = modelSelect.options.length ? modelSelect.options[ 0 ].textContent : '';

			modelSelect.innerHTML = '';
			var placeholderOpt = document.createElement( 'option' );
			placeholderOpt.value = '';
			placeholderOpt.textContent = placeholderText;
			modelSelect.appendChild( placeholderOpt );

			var filtered = brandSlugs.length ? modelsData.filter( function ( m ) { return -1 !== brandSlugs.indexOf( m.brand ); } ) : modelsData;

			if ( 1 === brandSlugs.length ) {
				filtered.forEach( function ( m ) {
					var opt = document.createElement( 'option' );
					opt.value = String( m.id );
					opt.textContent = m.title;
					opt.setAttribute( 'data-brand', m.brand );
					modelSelect.appendChild( opt );
				} );
			} else {
				var groups = {};
				var order  = [];
				filtered.forEach( function ( m ) {
					if ( ! groups[ m.brand ] ) {
						groups[ m.brand ] = { name: m.brand_name, items: [] };
						order.push( m.brand );
					}
					groups[ m.brand ].items.push( m );
				} );
				order.forEach( function ( slug ) {
					var g = groups[ slug ];
					var optgroup = document.createElement( 'optgroup' );
					optgroup.label = g.name;
					g.items.forEach( function ( m ) {
						var opt = document.createElement( 'option' );
						opt.value = String( m.id );
						opt.textContent = m.title;
						opt.setAttribute( 'data-brand', slug );
						optgroup.appendChild( opt );
					} );
					modelSelect.appendChild( optgroup );
				} );
			}

			if ( previousValue && qs( 'option[value="' + previousValue + '"]', modelSelect ) ) {
				modelSelect.value = previousValue;
			}
		}

		var presetBrands = checkedValues( brandChecks );
		if ( presetBrands.length ) {
			populateModelSelect( presetBrands, false );
		}

		function getFilters() {
			var attrs = {};
			attrChecks.forEach( function ( c ) {
				if ( ! c.checked ) return;
				var m = c.name.match( /^pcx-filter-attr\[([^\]]+)\]/ );
				if ( ! m ) return;
				( attrs[ m[ 1 ] ] = attrs[ m[ 1 ] ] || [] ).push( c.value );
			} );
			return {
				brand:    checkedValues( brandChecks ),
				category: checkedValues( catChecks ),
				model:    modelSelect ? modelSelect.value : '',
				attrs:    attrs,
				search:   searchInput ? searchInput.value.trim() : '',
			};
		}

		function updateResultsCount( found ) {
			if ( ! resultsCount ) return;
			var word = 1 === found ? ( svpcxData.i18n.resultSingular || '' ) : ( svpcxData.i18n.resultPlural || '' );
			resultsCount.textContent = found + ' ' + word;
		}

		function updateFilterToggleCount() {
			if ( ! toggleCount ) return;
			var f     = getFilters();
			var total = f.brand.length + f.category.length + ( f.model ? 1 : 0 );
			Object.keys( f.attrs ).forEach( function ( k ) { total += f.attrs[ k ].length; } );
			toggleCount.textContent = total;
			toggleCount.hidden = 0 === total;
		}

		function fetchResults( page, append ) {
			var f    = getFilters();
			var body = new URLSearchParams();
			body.append( 'action', 'svpcx_filter_catalog' );
			body.append( 'nonce', svpcxData.nonce );
			body.append( 'search', f.search );
			body.append( 'paged', page );
			body.append( 'per_page', perPage );
			f.brand.forEach( function ( v ) { body.append( 'brand[]', v ); } );
			f.category.forEach( function ( v ) { body.append( 'category[]', v ); } );
			Object.keys( f.attrs ).forEach( function ( k ) {
				f.attrs[ k ].forEach( function ( v ) { body.append( 'attrs[' + k + '][]', v ); } );
			} );
			if ( f.model ) body.append( 'model', f.model );

			if ( grid ) grid.setAttribute( 'aria-busy', 'true' );

			fetch( svpcxData.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					if ( ! res || ! res.success || ! grid ) return;
					var data = res.data;
					var html = data.html || ( '<p class="pcx-empty">' + ( svpcxData.i18n.noResults || '' ) + '</p>' );
					if ( append ) {
						grid.insertAdjacentHTML( 'beforeend', html );
					} else {
						grid.innerHTML = html;
					}
					updateResultsCount( data.found || 0 );
					if ( loadMoreBtn ) {
						loadMoreBtn.setAttribute( 'data-page', page );
						loadMoreBtn.hidden = page >= data.maxPages;
					}
					syncCheckboxes();
				} )
				.catch( function () {} )
				.finally( function () {
					if ( grid ) grid.removeAttribute( 'aria-busy' );
				} );
		}

		var debouncedFetch = debounce( function () { fetchResults( 1, false ); }, 380 );

		brandChecks.forEach( function ( cb ) {
			cb.addEventListener( 'change', function () {
				var current    = checkedValues( brandChecks );
				var modelOpt   = ( modelSelect && modelSelect.value ) ? qs( 'option[value="' + modelSelect.value + '"]', modelSelect ) : null;
				var modelBrand = modelOpt ? modelOpt.getAttribute( 'data-brand' ) : '';
				var keepModel  = ! modelBrand || -1 !== current.indexOf( modelBrand );
				populateModelSelect( current, keepModel );
				if ( ! keepModel && modelSelect ) modelSelect.value = '';
				updateFilterToggleCount();
				fetchResults( 1, false );
			} );
		} );
		if ( modelSelect ) {
			modelSelect.addEventListener( 'change', function () {
				if ( modelSelect.value ) {
					var opt       = modelSelect.options[ modelSelect.selectedIndex ];
					var brandSlug = opt ? opt.getAttribute( 'data-brand' ) : '';
					if ( brandSlug ) {
						brandChecks.forEach( function ( cb ) { cb.checked = ( cb.value === brandSlug ); } );
						populateModelSelect( [ brandSlug ], true );
					}
				}
				updateFilterToggleCount();
				fetchResults( 1, false );
			} );
		}
		catChecks.concat( attrChecks ).forEach( function ( cb ) {
			cb.addEventListener( 'change', function () {
				updateFilterToggleCount();
				fetchResults( 1, false );
			} );
		} );
		if ( searchInput ) searchInput.addEventListener( 'input', debouncedFetch );
		if ( resetBtn ) {
			resetBtn.addEventListener( 'click', function () {
				allChecks.forEach( function ( cb ) { cb.checked = false; } );
				populateModelSelect( [], false );
				if ( searchInput ) searchInput.value = '';
				updateFilterToggleCount();
				fetchResults( 1, false );
			} );
		}
		if ( loadMoreBtn ) {
			loadMoreBtn.addEventListener( 'click', function () {
				var next = ( parseInt( loadMoreBtn.getAttribute( 'data-page' ), 10 ) || 1 ) + 1;
				fetchResults( next, true );
			} );
		}

		if ( grid ) {
			updateResultsCount( qsa( '.pcx-card', grid ).length );
		}
		updateFilterToggleCount();
	}

	/* ------------------------------------------------------------------ */
	/* Bootstrap                                                            */
	/* ------------------------------------------------------------------ */
	document.addEventListener( 'DOMContentLoaded', function () {
		wireOverlay( 'pcx-compare-overlay', 'pcx-compare-close' );
		initCompare();
		initVariantPills();
		initCatalog();
		syncCheckboxes();
		renderBar();
	} );
} )();
