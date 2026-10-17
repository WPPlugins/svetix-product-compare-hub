/*!
 * Product Compare Hub — public script (vanilla JS, no dependencies).
 * Handles: glossary popups, compare selection and floating bar (persisted in
 * localStorage), color switcher / gallery / lightbox on the product page,
 * AJAX filters and live search in the catalog, "load more".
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
	/* Popup glossario: un'icona "i" qualsiasi, ovunque nella pagina       */
	/* ------------------------------------------------------------------ */
	function initGlossary() {
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '.pcx-info-btn' );
			if ( ! btn ) return;
			var overlay = qs( '#pcx-info-overlay' );
			if ( ! overlay ) return;
			var term  = btn.getAttribute( 'data-pcx-term' );
			var entry = svpcxData.glossary ? svpcxData.glossary[ term ] : null;
			var titleEl = qs( '#pcx-info-title', overlay );
			var textEl  = qs( '#pcx-info-text', overlay );
			if ( titleEl ) titleEl.textContent = entry ? entry.label : ( btn.getAttribute( 'aria-label' ) || '' );
			if ( textEl ) textEl.textContent = entry ? entry.text : '';
			openOverlay( overlay );
		} );
	}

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
		body.append( 'svpcx_lang', svpcxData.lang || '' );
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
			var activeImg = qs( '.pcx-gallery-image.is-active' ) || qs( '.pcx-gallery-image' );
			var titleEl   = qs( '.pcx-single-title' );
			var ok = addItem( {
				id:    addBtn.getAttribute( 'data-pcx-add-compare' ),
				name:  titleEl ? titleEl.textContent.trim() : '',
				thumb: activeImg ? activeImg.src : '',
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
	/* Galleria immagini + selettore colore nella scheda prodotto          */
	/* ------------------------------------------------------------------ */
	function setGalleryImages( gallery, urls ) {
		var main = qs( '.pcx-gallery-main', gallery );
		if ( ! main ) return;

		qsa( '.pcx-gallery-image, .pcx-gallery-empty', main ).forEach( function ( n ) { n.remove(); } );

		if ( ! urls.length ) {
			var empty = document.createElement( 'div' );
			empty.className = 'pcx-gallery-empty';
			main.appendChild( empty );
		}

		urls.forEach( function ( url, i ) {
			var img = document.createElement( 'img' );
			img.src       = url;
			img.alt       = '';
			img.className = 'pcx-gallery-image' + ( 0 === i ? ' is-active' : '' );
			img.setAttribute( 'data-idx', i );
			main.appendChild( img );
		} );

		var thumbsWrap = qs( '[data-pcx-thumbs]', gallery );
		if ( thumbsWrap ) {
			if ( urls.length > 1 ) {
				thumbsWrap.innerHTML = urls.map( function ( url, i ) {
					return '<button type="button" class="pcx-gallery-thumb' + ( 0 === i ? ' is-active' : '' ) + '" data-idx="' + i + '"><img src="' + url + '" alt=""></button>';
				} ).join( '' );
				thumbsWrap.hidden = false;
			} else {
				thumbsWrap.innerHTML = '';
				thumbsWrap.hidden = true;
			}
		}

		// Il colore appena scelto potrebbe non avere immagini (dato ancora
		// incompleto): il badge "ingrandisci" non deve restare visibile senza
		// nulla da ingrandire (vedi PCH_Render::gallery_zoom_hint()).
		var zoomHint = qs( '.pcx-gallery-zoom-hint', main );
		if ( zoomHint ) zoomHint.hidden = ! urls.length;
	}

	function initGalleries() {
		qsa( '[data-pcx-gallery]' ).forEach( function ( gallery ) {
			var galleryData = {};
			try {
				galleryData = JSON.parse( gallery.getAttribute( 'data-gallery-json' ) || '{}' );
			} catch ( e ) { /* JSON non valido: nessuna galleria per colore disponibile */ }

			gallery.addEventListener( 'click', function ( e ) {
				var swatch = e.target.closest( '.pcx-swatch' );
				if ( swatch ) {
					var slug = swatch.getAttribute( 'data-slug' );
					var name = swatch.getAttribute( 'data-name' );
					qsa( '.pcx-swatch', gallery ).forEach( function ( s ) {
						var active = s === swatch;
						s.classList.toggle( 'is-active', active );
						s.setAttribute( 'aria-checked', active ? 'true' : 'false' );
					} );
					var nameEl = qs( '[data-pcx-color-name]', gallery );
					if ( nameEl ) nameEl.textContent = name;
					setGalleryImages( gallery, galleryData[ slug ] || [] );
					return;
				}

				var thumb = e.target.closest( '.pcx-gallery-thumb' );
				if ( thumb ) {
					var idx = thumb.getAttribute( 'data-idx' );
					qsa( '.pcx-gallery-image', gallery ).forEach( function ( img ) {
						img.classList.toggle( 'is-active', img.getAttribute( 'data-idx' ) === idx );
					} );
					qsa( '.pcx-gallery-thumb', gallery ).forEach( function ( t ) {
						t.classList.toggle( 'is-active', t === thumb );
					} );
				}
			} );
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Lightbox: ingrandimento immagine dalla scheda prodotto. Funziona sia   */
	/* con la galleria a colori (.pcx-gallery[data-pcx-gallery]) sia con la   */
	/* variante senza colori (un solo .pcx-gallery-image, senza swatch):      */
	/* legge sempre le immagini presenti IN QUEL MOMENTO in .pcx-gallery-main,*/
	/* quindi segue automaticamente il colore già scelto, senza bisogno di    */
	/* tenere uno stato duplicato.                                            */
	/* ------------------------------------------------------------------ */
	function initLightbox() {
		var overlay = qs( '#pcx-lightbox-overlay' );
		if ( ! overlay ) return;

		var stage     = qs( '.pcx-lightbox-stage', overlay );
		var stageImg  = qs( '#pcx-lightbox-image', overlay );
		var counterEl = qs( '#pcx-lightbox-counter', overlay );
		var prevBtn   = qs( '#pcx-lightbox-prev', overlay );
		var nextBtn   = qs( '#pcx-lightbox-next', overlay );
		var images    = [];
		var colorName = '';
		var current   = 0;

		function render() {
			if ( ! stageImg || ! images.length ) return;
			stageImg.src = images[ current ];
			var multi = images.length > 1;
			if ( prevBtn ) prevBtn.hidden = ! multi;
			if ( nextBtn ) nextBtn.hidden = ! multi;
			if ( counterEl ) {
				counterEl.hidden = ! multi;
				var pos = ( current + 1 ) + ' / ' + images.length;
				counterEl.textContent = colorName ? ( colorName + ' — ' + pos ) : pos;
			}
		}

		function show( delta ) {
			if ( images.length < 2 ) return;
			current = ( current + delta + images.length ) % images.length;
			render();
		}

		function openFrom( main, startSrc ) {
			images = qsa( '.pcx-gallery-image', main ).map( function ( img ) { return img.src; } );
			if ( ! images.length ) return;
			var galleryRoot = main.closest( '.pcx-gallery' );
			var nameEl      = galleryRoot ? qs( '[data-pcx-color-name]', galleryRoot ) : null;
			colorName       = nameEl ? nameEl.textContent.trim() : '';
			var startIdx    = images.indexOf( startSrc );
			current = -1 !== startIdx ? startIdx : 0;
			render();
			openOverlay( overlay );
		}

		document.addEventListener( 'click', function ( e ) {
			var img  = e.target.closest( '.pcx-gallery-image' );
			var hint = e.target.closest( '.pcx-gallery-zoom-hint' );
			if ( ! img && ! hint ) return;
			var main = ( img || hint ).closest( '.pcx-gallery-main' );
			if ( ! main ) return;
			var startImg = img || qs( '.pcx-gallery-image.is-active', main ) || qs( '.pcx-gallery-image', main );
			openFrom( main, startImg ? startImg.src : '' );
		} );

		if ( prevBtn ) prevBtn.addEventListener( 'click', function () { show( -1 ); } );
		if ( nextBtn ) nextBtn.addEventListener( 'click', function () { show( 1 ); } );

		// Le due frecce sono bottoni piccoli e rotondi: un micro-tremore del
		// mouse proprio sul bordo puo' far "entrare e uscire" il cursore dal
		// bottone piu' volte in meno di un decimo di secondo, facendo
		// sfarfallare velocemente lo sfondo colorato dell'effetto hover
		// (segnalato dal vivo dalla cliente 20/9/2026 - "tasto destra
		// sinistra... si sposta e sfarfalla" - confermato analizzando
		// fotogramma per fotogramma il video inviato: fino a 3 cambi in
		// ~150ms proprio nell'istante in cui il cursore arriva sul bottone).
		// La posizione dei bottoni NON cambia mai (verificato nello stesso
		// video): il problema e' solo visivo, nel lampeggio del colore.
		//
		// Soluzione: l'aspetto "in hover" si accende subito al primo
		// ingresso (nessun ritardo, resta reattivo), ma si spegne solo dopo
		// una breve pausa (100ms) SENZA che il cursore sia rientrato nel
		// frattempo. Un rimbalzo piu' breve di cosi' (come il tremore
		// misurato nel video) annulla il proprio spegnimento prima ancora di
		// partire, quindi il colore resta acceso senza sfarfallare. Se per
		// qualunque motivo questo JS non dovesse partire, resta comunque
		// l'effetto hover tramite CSS puro (":hover", vedi public.css) come
		// prima - un po' piu' soggetto allo sfarfallio, ma mai assente.
		function addHoverStability( btn ) {
			if ( ! btn ) return;
			var leaveTimer = null;
			btn.addEventListener( 'mouseenter', function () {
				if ( leaveTimer ) { clearTimeout( leaveTimer ); leaveTimer = null; }
				btn.classList.add( 'is-hovering' );
			} );
			btn.addEventListener( 'mouseleave', function () {
				if ( leaveTimer ) clearTimeout( leaveTimer );
				leaveTimer = setTimeout( function () {
					btn.classList.remove( 'is-hovering' );
					leaveTimer = null;
				}, 100 );
			} );
		}
		addHoverStability( prevBtn );
		addHoverStability( nextBtn );

		document.addEventListener( 'keydown', function ( e ) {
			if ( ! overlay.classList.contains( 'is-open' ) ) return;
			if ( 'ArrowLeft' === e.key ) show( -1 );
			if ( 'ArrowRight' === e.key ) show( 1 );
		} );

		// Scorrimento a swipe su touch (mobile): stessa soglia di 40px usata
		// tipicamente per distinguere uno swipe intenzionale da un tocco.
		var touchStartX = null;
		if ( stage ) {
			stage.addEventListener( 'touchstart', function ( e ) {
				touchStartX = e.changedTouches[ 0 ].clientX;
			}, { passive: true } );
			stage.addEventListener( 'touchend', function ( e ) {
				if ( null === touchStartX ) return;
				var dx = e.changedTouches[ 0 ].clientX - touchStartX;
				if ( Math.abs( dx ) > 40 ) show( dx < 0 ? 1 : -1 );
				touchStartX = null;
			}, { passive: true } );
		}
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
			body.append( 'svpcx_lang', svpcxData.lang || '' );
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
	/* Web app (PWA): service worker + install button                      */
	/* ------------------------------------------------------------------ */
	var deferredInstall = null;
	function initPwa() {
		var cfg = svpcxData.pwa || {};
		if ( ! cfg.enabled ) { return; }
		if ( 'serviceWorker' in navigator && window.isSecureContext ) {
			navigator.serviceWorker.register( cfg.swUrl ).catch( function () {} );
		}
		if ( ! cfg.showButton ) { return; }
		var standalone = window.matchMedia( '(display-mode: standalone)' ).matches || window.navigator.standalone === true;
		if ( standalone ) { return; }
		var host = qs( '.pcx-catalog' ) || qs( '.pcx-single' ) || qs( '.pcx-compare-static' );
		if ( ! host ) { return; }
		var isIOS = /iphone|ipad|ipod/i.test( navigator.userAgent ) && ! window.MSStream;
		var box = document.createElement( 'div' );
		box.className = 'pcx-app-install';
		box.hidden = true;
		box.innerHTML = '<button type="button" class="pcx-btn pcx-btn-ghost pcx-btn-sm pcx-app-install-btn">' +
			'<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg> ' +
			'<span></span></button><span class="pcx-app-install-hint" hidden></span>';
		var btn  = qs( '.pcx-app-install-btn', box );
		var hint = qs( '.pcx-app-install-hint', box );
		qs( 'span', btn ).textContent = svpcxData.i18n.installApp;
		var switcher = qs( '.pcx-lang-switcher', host );
		if ( switcher ) { switcher.parentNode.insertBefore( box, switcher.nextSibling ); } else { host.insertBefore( box, host.firstChild ); }

		window.addEventListener( 'beforeinstallprompt', function ( e ) {
			e.preventDefault();
			deferredInstall = e;
			box.hidden = false;
		} );
		window.addEventListener( 'appinstalled', function () {
			qs( 'span', btn ).textContent = svpcxData.i18n.installed;
			btn.disabled = true;
			hint.hidden = true;
		} );
		if ( isIOS ) {
			box.hidden = false;
		}
		btn.addEventListener( 'click', function () {
			if ( deferredInstall ) {
				deferredInstall.prompt();
				deferredInstall.userChoice.then( function () { deferredInstall = null; } );
				return;
			}
			hint.textContent = ( isIOS ? svpcxData.i18n.iosHint : svpcxData.i18n.installHint );
			hint.hidden = ! hint.hidden;
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Bootstrap                                                            */
	/* ------------------------------------------------------------------ */
	/* If a cached copy of the page was served in another language than the
	   one remembered in the cookie, reload it with the language in the URL. */
	( function () {
		try {
			var m = document.cookie.match( /(?:^|; )svpcx_lang=([a-z]{2})/ );
			if ( m && svpcxData.lang && m[1] !== svpcxData.lang && window.location.search.indexOf( 'svpcx_lang=' ) === -1 && ! window.pcxLangReloaded ) {
				var u = new URL( window.location.href );
				u.searchParams.set( 'svpcx_lang', m[1] );
				window.location.replace( u.toString() );
			}
		} catch ( e ) {}
	} )();

	document.addEventListener( 'DOMContentLoaded', function () {
		initPwa();
		initGlossary();
		wireOverlay( 'pcx-info-overlay', 'pcx-info-close' );
		wireOverlay( 'pcx-compare-overlay', 'pcx-compare-close' );
		wireOverlay( 'pcx-lightbox-overlay', 'pcx-lightbox-close' );
		initCompare();
		initGalleries();
		initLightbox();
		initVariantPills();
		initCatalog();
		syncCheckboxes();
		renderBar();
	} );
} )();
