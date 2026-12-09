/**
 * ISM Dashboard — frontend application.
 *
 * Hydrates shortcode/block shells with live REST data (namespace ism/v1).
 * Charts use TradingView Lightweight Charts. No data is ever fabricated
 * client-side: when the API reports no data, components render an explicit
 * empty/unavailable state.
 */
( function () {
	'use strict';

	if ( typeof window.ISMD === 'undefined' ) {
		return;
	}

	var CFG = window.ISMD;
	var LWC = window.LightweightCharts;

	function api( path, options ) {
		var opts = Object.assign( { url: CFG.restUrl + path }, options || {} );
		opts.headers = Object.assign( { 'X-WP-Nonce': CFG.nonce }, ( opts.headers || {} ) );
		return window.wp.apiFetch( opts );
	}

	function el( tag, cls, text ) {
		var node = document.createElement( tag );
		if ( cls ) { node.className = cls; }
		if ( text !== undefined && text !== null ) { node.textContent = text; }
		return node;
	}

	function esc( str ) {
		var d = document.createElement( 'div' );
		d.textContent = str === null || str === undefined ? '' : String( str );
		return d.innerHTML;
	}

	function num( v, dec ) {
		if ( v === null || v === undefined || v === '' || isNaN( Number( v ) ) ) { return '—'; }
		return Number( v ).toLocaleString( 'en-IN', { minimumFractionDigits: dec === undefined ? 2 : dec, maximumFractionDigits: dec === undefined ? 2 : dec } );
	}

	function money( v, dec ) {
		if ( v === null || v === undefined || v === '' || isNaN( Number( v ) ) ) { return '—'; }
		return '₹' + num( v, dec );
	}

	function compact( v ) {
		if ( v === null || v === undefined || v === '' || isNaN( Number( v ) ) ) { return '—'; }
		v = Number( v );
		var abs = Math.abs( v );
		if ( abs >= 1e7 ) { return ( v / 1e7 ).toFixed( 2 ) + ' Cr'; }
		if ( abs >= 1e5 ) { return ( v / 1e5 ).toFixed( 2 ) + ' L'; }
		if ( abs >= 1e3 ) { return ( v / 1e3 ).toFixed( 1 ) + ' K'; }
		return String( Math.round( v ) );
	}

	function signClass( v ) {
		v = Number( v || 0 );
		if ( v > 0.0001 ) { return 'up'; }
		if ( v < -0.0001 ) { return 'down'; }
		return 'flat';
	}

	function signed( v, suffix ) {
		v = Number( v || 0 );
		return ( v > 0 ? '+' : '' ) + num( v, 2 ) + ( suffix || '' );
	}

	function pct( v ) {
		return signed( v, '%' );
	}

	function stockUrl( symbol ) {
		return CFG.stockBase.replace( 'SYMBOL', encodeURIComponent( symbol ) );
	}

	function stockLink( symbol, name, sub ) {
		return '<a class="ismd-stock-link" href="' + esc( stockUrl( symbol ) ) + '">' + esc( symbol ) + '</a>' +
			'<span class="ismd-stock-sub">' + esc( sub || name || '' ) + '</span>';
	}

	function emptyState( message, error ) {
		return '<div class="' + ( error ? 'ismd-error' : 'ismd-empty' ) + '">' + esc( message ) + '</div>';
	}

	function skeleton() {
		return '<div class="ismd-skeleton" style="width:90%"></div><div class="ismd-skeleton" style="width:70%"></div><div class="ismd-skeleton" style="width:80%"></div>';
	}

	var appEl = null;
	function rootEl() {
		if ( ! appEl ) { appEl = document.querySelector( '.ismd-app' ); }
		return appEl || document.body;
	}

	function color( cls ) {
		var styles = getComputedStyle( rootEl() );
		return styles.getPropertyValue( cls === 'up' ? '--ismd-up' : cls === 'down' ? '--ismd-down' : '--ismd-flat' ).trim() || '#888';
	}

	function initTheme() {
		document.querySelectorAll( '[data-ismd-theme-toggle]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var app = btn.closest( '.ismd-app' );
				var current = app.getAttribute( 'data-ismd-theme' ) === 'dark' ? 'light' : 'dark';
				applyTheme( app, current );
				try { localStorage.setItem( 'ismd-theme', current ); } catch ( e ) {}
			} );
		} );

		try {
			var stored = localStorage.getItem( 'ismd-theme' );
			if ( stored ) {
				document.querySelectorAll( '.ismd-app' ).forEach( function ( app ) { applyTheme( app, stored ); } );
			}
		} catch ( e ) {}
	}

	function applyTheme( app, theme ) {
		if ( ! app ) { return; }
		app.setAttribute( 'data-ismd-theme', theme );
		app.classList.toggle( 'ismd-theme-dark', theme === 'dark' );
	}

	function chartColors() {
		var dark = rootEl().getAttribute( 'data-ismd-theme' ) === 'dark';
		return {
			text: dark ? '#8b96a8' : '#5f6b7c',
			grid: dark ? 'rgba(42,49,64,0.6)' : 'rgba(227,232,239,0.8)',
			up: dark ? '#2fbf80' : '#0d9459',
			down: dark ? '#f2665e' : '#d8352c',
			accent: dark ? '#5b8def' : '#1a56db'
		};
	}

	var marketState = null;

	function renderMarketStatus() {
		if ( ! marketState ) { return; }
		document.querySelectorAll( '[data-ismd-market-status]' ).forEach( function ( n ) {
			n.textContent = marketState.label + ' · ' + marketState.ist_time + ' IST';
			n.className = 'ismd-market-status ' + ( marketState.open ? 'up' : 'down' );
		} );
		document.querySelectorAll( '[data-ismd-market-label]' ).forEach( function ( n ) {
			n.textContent = marketState.label + ' · ' + marketState.ist_date;
		} );
		document.querySelectorAll( '[data-ismd-ist-time]' ).forEach( function ( n ) {
			n.textContent = marketState.ist_time + ' IST';
		} );
	}

	function renderDataBadge( source, isRealtime, updatedAt ) {
		var badge, cls;
		if ( source === 'demo' ) {
			badge = CFG.i18n.demo; cls = 'demo';
		} else if ( isRealtime ) {
			badge = CFG.i18n.realtime; cls = 'live';
		} else {
			badge = CFG.i18n.delayed; cls = 'delayed';
		}
		var whenLabel = '';
		if ( updatedAt ) {
			var d = new Date( String( updatedAt ).replace( ' ', 'T' ) );
			if ( ! isNaN( d.getTime() ) ) { whenLabel = d.toLocaleString( 'en-IN' ); }
		}
		return '<span class="ismd-data-badge ' + cls + '">' + esc( badge ) + '</span>' + ( whenLabel ? ' <span class="ismd-muted">' + esc( whenLabel ) + '</span>' : '' );
	}

	function loadIndices() {
		var nodes = document.querySelectorAll( '[data-ismd="indices"]' );
		if ( ! nodes.length ) { return; }

		nodes.forEach( function ( node ) {
			node.innerHTML = '<div class="ismd-index-grid">' + new Array( 5 ).join( '<div class="ismd-card ismd-skeleton" style="height:110px"></div>' ) + '</div>';
		} );

		api( '/market/overview' ).then( function ( res ) {
			marketState = res.market || marketState;
			renderMarketStatus();

			document.querySelectorAll( '[data-ismd="indices"]' ).forEach( function ( node ) {
				var limit = parseInt( node.getAttribute( 'data-ismd-limit' ) || '12', 10 );
				var quotes = ( res.quotes || [] ).slice( 0, limit );

				document.querySelectorAll( '[data-ismd-last-update]' ).forEach( function ( n ) {
					n.innerHTML = renderDataBadge( res.source, res.is_realtime, res.updated_at );
				} );

				if ( ! quotes.length ) {
					node.innerHTML = emptyState( CFG.i18n.noData );
					return;
				}

				var html = '<div class="ismd-index-grid">';
				quotes.forEach( function ( q ) {
					var cls = signClass( q.change_pct );
					html += '<div class="ismd-index-card" data-ismd-index-card data-ismd-symbol="' + esc( q.symbol ) + '" role="button" tabindex="0">' +
						'<div class="ismd-index-name">' + esc( q.symbol ) + '</div>' +
						'<div class="ismd-index-value">' + num( q.price ) + '</div>' +
						'<div class="ismd-index-change ' + cls + '">' + signed( q.change_abs ) + ' (' + pct( q.change_pct ) + ')' +
						'<span class="ismd-trend-chip ' + cls + '">' + ( cls === 'up' ? '▲' : cls === 'down' ? '▼' : '■' ) + '</span></div>' +
						'<div class="ismd-index-meta">H ' + num( q.day_high ) + ' · L ' + num( q.day_low ) + ' · Prev ' + num( q.prev_close ) + '</div>' +
						'<div class="ismd-index-spark" data-ismd-spark="' + esc( q.symbol ) + '"></div>' +
						'</div>';
				} );
				html += '</div>';
				node.innerHTML = html;

				node.querySelectorAll( '[data-ismd-index-card]' ).forEach( function ( card ) {
					var openCard = function () {
						var sym = card.getAttribute( 'data-ismd-symbol' );
						if ( sym.indexOf( ' ' ) !== -1 ) { return; }
						window.location.href = stockUrl( sym );
					};
					card.addEventListener( 'click', openCard );
					card.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Enter' ) { openCard(); } } );
				} );

				if ( LWC ) { drawSparks( quotes ); }
			} );
		} ).catch( function () {
			document.querySelectorAll( '[data-ismd="indices"]' ).forEach( function ( node ) {
				node.innerHTML = emptyState( CFG.i18n.error, true );
			} );
		} );
	}

	function drawSparks( quotes ) {
		quotes.forEach( function ( q ) {
			var holder = document.querySelector( '[data-ismd-spark="' + q.symbol + '"]' );
			if ( ! holder ) { return; }

			api( '/stock/' + encodeURIComponent( q.symbol ) + '/history?interval=1d&range=1M' )
				.then( function ( res ) {
					var candles = res.candles || [];
					holder.innerHTML = '';
					if ( candles.length < 3 || ! LWC ) { return; }

					var chart = LWC.createChart( holder, {
						height: 42, width: holder.clientWidth,
						layout: { background: { type: 'solid', color: 'transparent' }, textColor: 'transparent' },
						grid: { vertLines: { visible: false }, horzLines: { visible: false } },
						rightPriceScale: { visible: false },
						leftPriceScale: { visible: false },
						timeScale: { visible: false },
						handleScroll: false, handleScale: false,
						crosshair: { visible: false }
					} );

					var cls = signClass( q.change_pct );
					var colorHex = color( cls );
					var series = chart.addAreaSeries( { lineColor: colorHex, topColor: colorHex + '33', bottomColor: 'transparent', lineWidth: 1.5, priceLineVisible: false, lastValueVisible: false } );
					series.setData( candles.map( function ( c ) { return { time: c.ts, value: c.close }; } ) );
					chart.timeScale().fitContent();

					var ro = new ResizeObserver( function () { chart.applyOptions( { width: holder.clientWidth } ); } );
					ro.observe( holder );
				} ).catch( function () {} );
		} );
	}

	var moversSort = { key: null, dir: -1 };

	function initMovers() {
		var sections = document.querySelectorAll( '[data-ismd="movers"]' );
		if ( ! sections.length ) { return; }

		sections.forEach( function ( section ) {
			var type = section.getAttribute( 'data-ismd-type' );
			var limit = section.getAttribute( 'data-ismd-limit' ) || '10';
			var period = 'today';

			section.querySelectorAll( '[data-ismd-period]' ).forEach( function ( chip ) {
				chip.addEventListener( 'click', function () {
					period = chip.getAttribute( 'data-ismd-period' );
					section.querySelectorAll( '[data-ismd-period]' ).forEach( function ( c ) { c.classList.remove( 'ismd-active' ); } );
					chip.classList.add( 'ismd-active' );
					fetchMovers( section, type, limit, period );
				} );
			} );

			fetchMovers( section, type, limit, period );
		} );
	}

	function fetchMovers( section, type, limit, period ) {
		var table = section.querySelector( '[data-ismd-movers-table]' );
		if ( ! table ) { return; }
		table.innerHTML = skeleton();

		api( '/movers?type=' + type + '&period=' + period + '&limit=' + limit ).then( function ( res ) {
			var stocks = res.stocks || [];
			if ( ! stocks.length ) {
				table.innerHTML = emptyState( CFG.i18n.noData );
				return;
			}

			var perfBased = res.period !== 'today';
			var cols = [
				{ key: 'symbol', label: 'Stock' },
				{ key: 'price', label: 'Price (₹)' },
				{ key: perfBased ? 'period_change_pct' : 'change_abs', label: perfBased ? 'Change %' : 'Change' },
				{ key: perfBased ? 'period_change_pct' : 'change_pct', label: perfBased ? '' : 'Change %' },
				{ key: 'volume', label: 'Volume' }
			];

			var renderTable = function () {
				var rows = stocks.slice();
				if ( moversSort.key ) {
					rows.sort( function ( a, b ) {
						if ( moversSort.key === 'symbol' ) {
							return String( a.symbol ).localeCompare( String( b.symbol ) ) * -moversSort.dir;
						}
						return ( Number( a[ moversSort.key ] || 0 ) - Number( b[ moversSort.key ] || 0 ) ) * moversSort.dir;
					} );
				}

				var html = '<table class="ismd-table"><thead><tr>';
				cols.forEach( function ( c ) {
					if ( ! c.label ) { return; }
					var sorted = moversSort.key === c.key ? ( moversSort.dir === 1 ? ' ismd-sorted-asc' : ' ismd-sorted-desc' ) : '';
					html += '<th class="' + sorted + '" data-ismd-sort="' + esc( c.key ) + '">' + esc( c.label ) + '</th>';
				} );
				html += '</tr></thead><tbody>';

				rows.forEach( function ( s ) {
					var chgKey = perfBased ? 'period_change_pct' : 'change_abs';
					var cls = signClass( s[ chgKey ] );
					html += '<tr>' +
						'<td>' + stockLink( s.symbol, s.name, s.name ) + '</td>' +
						'<td>' + money( s.price ) + '</td>' +
						'<td class="' + cls + '">' + ( perfBased ? pct( s.period_change_pct ) : signed( s.change_abs ) ) + '</td>' +
						( perfBased ? '' : '<td class="' + cls + '">' + pct( s.change_pct ) + '</td>' ) +
						'<td>' + compact( s.volume ) + '</td>' +
						'</tr>';
				} );

				html += '</tbody></table><p class="ismd-attr">' + ( res.is_demo ? '⚠ ' : '' ) + esc( res.attribution || '' ) + '</p>';
				table.innerHTML = html;

				table.querySelectorAll( '[data-ismd-sort]' ).forEach( function ( th ) {
					th.addEventListener( 'click', function () {
						var key = th.getAttribute( 'data-ismd-sort' );
						if ( moversSort.key === key ) { moversSort.dir = -moversSort.dir; }
						else { moversSort.key = key; moversSort.dir = -1; }
						renderTable();
					} );
				} );
			};

			renderTable();
		} ).catch( function () {
			table.innerHTML = emptyState( CFG.i18n.error, true );
		} );
	}

	function initTabs() {
		var wrap = document.querySelector( '[data-ismd-tabs]' );
		if ( ! wrap ) { return; }

		var panel = wrap.querySelector( '[data-ismd-tab-panel]' );

		wrap.querySelectorAll( '[data-ismd-tab]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				wrap.querySelectorAll( '[data-ismd-tab]' ).forEach( function ( b ) { b.classList.remove( 'ismd-active' ); } );
				btn.classList.add( 'ismd-active' );
				var type = btn.getAttribute( 'data-ismd-tab' );
				panel.innerHTML = '';
				var section = el( 'section', 'ismd-card', '' );
				section.setAttribute( 'data-ismd', 'movers' );
				section.setAttribute( 'data-ismd-type', type );
				section.setAttribute( 'data-ismd-limit', '10' );
				section.innerHTML = '<header class="ismd-card-head"><h3>' + esc( btn.textContent ) + '</h3></header><div class="ismd-table-wrap" data-ismd-movers-table></div>';
				panel.appendChild( section );
				fetchMovers( section, type, '10', 'today' );
			} );
		} );

		var first = wrap.querySelector( '[data-ismd-tab].ismd-active' );
		if ( first ) { first.click(); }
	}

	function initSearch() {
		document.querySelectorAll( '[data-ismd-search]' ).forEach( function ( box ) {
			var input = box.querySelector( '[data-ismd-search-input]' );
			var results = box.querySelector( '[data-ismd-search-results]' );
			if ( ! input || ! results ) { return; }

			var timer = null;

			input.addEventListener( 'input', function () {
				clearTimeout( timer );
				var q = input.value.trim();
				if ( q.length < 2 ) { results.hidden = true; results.innerHTML = ''; return; }
				timer = setTimeout( function () {
					api( '/search?q=' + encodeURIComponent( q ) ).then( function ( res ) {
						var items = res.results || [];
						if ( ! items.length ) { results.hidden = true; return; }
						results.innerHTML = items.map( function ( r ) {
							return '<div class="ismd-search-item" data-ismd-search-goto="' + esc( r.symbol ) + '" data-ismd-index-sym="' + ( r.is_index ? '1' : '0' ) + '"><strong>' + esc( r.symbol ) + '</strong><span>' + esc( r.name ) + ' · ' + esc( r.exchange || '' ) + '</span></div>';
						} ).join( '' );
						results.hidden = false;

						results.querySelectorAll( '[data-ismd-search-goto]' ).forEach( function ( item ) {
							item.addEventListener( 'click', function () {
								if ( item.getAttribute( 'data-ismd-index-sym' ) === '1' ) { return; }
								window.location.href = stockUrl( item.getAttribute( 'data-ismd-search-goto' ) );
							} );
						} );
					} ).catch( function () { results.hidden = true; } );
				}, 250 );
			} );

			document.addEventListener( 'click', function ( e ) {
				if ( ! box.contains( e.target ) ) { results.hidden = true; }
			} );
		} );
	}

	var INTERVAL_FOR_RANGE = { '1D': '5m', '5D': '15m', '1M': '1d', '3M': '1d', '6M': '1d', '1Y': '1d', '3Y': '1w', '5Y': '1w', 'MAX': '1M' };

	function initCharts() {
		document.querySelectorAll( '[data-ismd="chart"]' ).forEach( function ( section ) {
			var symbol = section.getAttribute( 'data-ismd-symbol' );
			if ( ! symbol || ! LWC ) { return; }

			var mainEl = section.querySelector( '[data-ismd-chart-main]' );
			var rsiEl = section.querySelector( '[data-ismd-chart-rsi]' );
			var macdEl = section.querySelector( '[data-ismd-chart-macd]' );
			var stochEl = section.querySelector( '[data-ismd-chart-stoch]' );
			var attrEl = section.querySelector( '[data-ismd-chart-attr]' );

			var state = {
				symbol: symbol,
				range: '6M',
				interval: '1d',
				chartType: 'candles',
				main: null,
				series: null,
				volume: null,
				overlays: {},
				panes: {},
				indicators: { sma: true, volume: true, rsi: true, ema: false, bb: false, vwap: false, macd: false, stoch: false }
			};

			function baseOptions( height, widthEl ) {
				var c = chartColors();
				return {
					height: height,
					width: widthEl.clientWidth,
					layout: { background: { type: 'solid', color: 'transparent' }, textColor: c.text, fontSize: 11 },
					grid: { vertLines: { color: c.grid }, horzLines: { color: c.grid } },
					timeScale: { timeVisible: state.interval !== '1d' && state.interval !== '1w' && state.interval !== '1M', borderColor: c.grid },
					rightPriceScale: { borderColor: c.grid },
					crosshair: { mode: LWC.CrosshairMode ? LWC.CrosshairMode.Normal : 0 }
				};
			}

			function buildCharts() {
				mainEl.innerHTML = '';
				[ rsiEl, macdEl, stochEl ].forEach( function ( pane ) { if ( pane ) { pane.innerHTML = ''; pane.hidden = true; } } );

				state.main = LWC.createChart( mainEl, baseOptions( 380, mainEl ) );
				state.overlays = {};
				state.panes = {};

				state.volume = state.main.addHistogramSeries( { priceScaleId: 'vol', priceFormat: { type: 'volume' } } );
				state.main.priceScale( 'vol' ).applyOptions( { scaleMargins: { top: 0.82, bottom: 0 } } );
			}

			function line( S, key, data, colorHex ) {
				if ( ! data || ! data.length ) { return; }
				if ( state.overlays[ key ] ) {
					state.overlays[ key ].setData( data.map( function ( p ) { return { time: p.ts, value: p.v }; } ) );
					return;
				}
				state.overlays[ key ] = state.main.addLineSeries( { color: colorHex, lineWidth: 1, priceLineVisible: false, lastValueVisible: false } );
				state.overlays[ key ].setData( data.map( function ( p ) { return { time: p.ts, value: p.v }; } ) );
			}

			function subPane( paneEl, key, seriesDefs, title ) {
				if ( ! paneEl ) { return; }
				if ( ! state.indicators[ key ] ) { paneEl.hidden = true; paneEl.innerHTML = ''; delete state.panes[ key ]; return; }
				paneEl.hidden = false;
				paneEl.setAttribute( 'data-ismd-pane-title', title );
				paneEl.innerHTML = '';

				var chart = LWC.createChart( paneEl, baseOptions( 130, paneEl ) );
				state.panes[ key ] = chart;

				seriesDefs.forEach( function ( def ) {
					var s = chart.addLineSeries( { color: def.color, lineWidth: 1 } );
					if ( def.data && def.data.length ) {
						s.setData( def.data.map( function ( p ) { return { time: p.ts, value: p.v }; } ) );
					}
				} );
				chart.timeScale().fitContent();

				state.main.timeScale().subscribeVisibleLogicalRangeChange( function ( range ) {
					if ( range ) { chart.timeScale().setVisibleLogicalRange( range ); }
				} );
			}

			function renderData( payload, indicators ) {
				var candles = payload.candles || [];
				if ( ! candles.length ) {
					mainEl.innerHTML = '<div class="ismd-empty">' + esc( CFG.i18n.noData ) + '</div>';
					attrEl.textContent = '';
					return;
				}

				buildCharts();
				var c = chartColors();
				var bars = candles.map( function ( cd ) {
					return { time: cd.ts, open: cd.open, high: cd.high, low: cd.low, close: cd.close };
				} );

				if ( state.chartType === 'line' || state.chartType === 'area' ) {
					var data = candles.map( function ( cd ) { return { time: cd.ts, value: cd.close }; } );
					if ( state.chartType === 'area' ) {
						state.series = state.main.addAreaSeries( { lineColor: c.accent, topColor: c.accent + '44', bottomColor: 'transparent', lineWidth: 2 } );
					} else {
						state.series = state.main.addLineSeries( { color: c.accent, lineWidth: 2 } );
					}
					state.series.setData( data );
				} else if ( state.chartType === 'bars' ) {
					state.series = state.main.addBarSeries( { upColor: c.up, downColor: c.down } );
					state.series.setData( bars );
				} else {
					state.series = state.main.addCandlestickSeries( { upColor: c.up, downColor: c.down, borderVisible: false, wickUpColor: c.up, wickDownColor: c.down } );
					state.series.setData( bars );
				}

				state.volume.setData( candles.map( function ( cd ) {
					return { time: cd.ts, value: cd.volume, color: cd.close >= cd.open ? c.up + '55' : c.down + '55' };
				} ) );

				state.main.timeScale().fitContent();

				var S = ( indicators && indicators.series ) || {};
				var show = state.indicators;

				if ( show.sma ) { line( S, 'sma20', S.sma20, '#e8a33d' ); line( S, 'sma50', S.sma50, '#8250df' ); }
				if ( show.ema ) { line( S, 'ema20', S.ema20, '#1a7f64' ); }
				if ( show.vwap ) { line( S, 'vwap', S.vwap, '#0ea5e9' ); }
				if ( show.bb ) { line( S, 'bb_upper', S.bb_upper, '#94a3b8' ); line( S, 'bb_middle', S.bb_middle, '#cbd5e1' ); line( S, 'bb_lower', S.bb_lower, '#94a3b8' ); }

				subPane( rsiEl, 'rsi', [ { data: S.rsi14, color: '#e8a33d' } ], 'RSI (14)' );
				subPane( macdEl, 'macd', [ { data: S.macd, color: '#1a56db' }, { data: S.macd_signal, color: '#e8a33d' } ], 'MACD (12, 26, 9)' );
				subPane( stochEl, 'stoch', [ { data: S.stoch_k, color: '#1a56db' }, { data: S.stoch_d, color: '#e8a33d' } ], 'Stochastic (14, 3)' );

				attrEl.textContent = ( payload.attribution || '' ) + ( payload.source ? ' · source: ' + payload.source : '' );
			}

			function fetchAll() {
				mainEl.innerHTML = '<div class="ismd-skeleton" style="height:300px"></div>';
				Promise.all( [
					api( '/stock/' + encodeURIComponent( symbol ) + '/history?interval=' + state.interval + '&range=' + state.range ),
					api( '/stock/' + encodeURIComponent( symbol ) + '/indicators?interval=' + state.interval + '&range=' + state.range )
				] ).then( function ( all ) {
					renderData( all[ 0 ], all[ 1 ] );
				} ).catch( function () {
					mainEl.innerHTML = emptyState( CFG.i18n.error, true );
				} );
			}

			section.querySelectorAll( '[data-ismd-range]' ).forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					section.querySelectorAll( '[data-ismd-range]' ).forEach( function ( b ) { b.classList.remove( 'ismd-active' ); } );
					btn.classList.add( 'ismd-active' );
					state.range = btn.getAttribute( 'data-ismd-range' );
					state.interval = INTERVAL_FOR_RANGE[ state.range ] || '1d';
					var ivSel = section.querySelector( '[data-ismd-interval]' );
					if ( ivSel ) { ivSel.value = state.interval; }
					fetchAll();
				} );
			} );

			var intervalSel = section.querySelector( '[data-ismd-interval]' );
			if ( intervalSel ) {
				intervalSel.addEventListener( 'change', function () {
					state.interval = intervalSel.value;
					fetchAll();
				} );
			}

			var typeSel = section.querySelector( '[data-ismd-chart-type]' );
			if ( typeSel ) {
				typeSel.addEventListener( 'change', function () {
					state.chartType = typeSel.value;
					fetchAll();
				} );
			}

			section.querySelectorAll( '[data-ismd-indicator]' ).forEach( function ( cb ) {
				cb.addEventListener( 'change', function () {
					state.indicators[ cb.getAttribute( 'data-ismd-indicator' ) ] = cb.checked;
					fetchAll();
				} );
			} );

			var ro = new ResizeObserver( function () {
				if ( state.main ) { state.main.applyOptions( { width: mainEl.clientWidth } ); }
				[ [ 'rsi', rsiEl ], [ 'macd', macdEl ], [ 'stoch', stochEl ] ].forEach( function ( pair ) {
					if ( state.panes[ pair[ 0 ] ] && pair[ 1 ] ) { state.panes[ pair[ 0 ] ].applyOptions( { width: pair[ 1 ].clientWidth } ); }
				} );
			} );
			ro.observe( mainEl );

			fetchAll();
		} );
	}

	function initStockPage() {
		var page = document.querySelector( '[data-ismd="stock-page"]' );
		if ( ! page ) { return; }

		var symbol = page.getAttribute( 'data-ismd-symbol' );

		function loadQuote() {
			api( '/stock/' + encodeURIComponent( symbol ) + '/quote' ).then( function ( res ) {
				var head = page.querySelector( '[data-ismd="stock-head"]' );
				var q = ( res.quotes || [] )[ 0 ];

				if ( ! q ) {
					head.innerHTML = emptyState( ( res && res.message ) || CFG.i18n.noData );
					return;
				}

				marketState = res.market || marketState;
				renderMarketStatus();

				var cls = signClass( q.change_pct );

				head.innerHTML = '<div class="ismd-stock-head">' +
					'<span class="ismd-logo">' + esc( ( q.name || q.symbol || '?' ).charAt( 0 ).toUpperCase() ) + '</span>' +
					'<div class="ismd-stock-title"><h2>' + esc( q.name || q.symbol ) + '</h2>' +
					'<p class="ismd-muted">NSE: ' + esc( q.symbol ) + ( q.bse_code ? ' · BSE: ' + esc( q.bse_code ) : '' ) + ( q.sector ? ' · ' + esc( q.sector ) : '' ) + '</p></div>' +
					'<div class="ismd-stock-price"><div class="ismd-price">' + money( q.price ) + '</div>' +
					'<div class="ismd-change ' + cls + '">' + signed( q.change_abs ) + ' (' + pct( q.change_pct ) + ')</div>' +
					'<div>' + renderDataBadge( res.source, res.is_realtime, res.updated_at ) + '</div></div>' +
					( CFG.loggedIn ? '<button type="button" class="ismd-btn" data-ismd-watch-toggle="' + esc( symbol ) + '">☆ ' + esc( CFG.i18n.addToWatch ) + '</button>' : '' ) +
					'</div>';

				var grid = page.querySelector( '[data-ismd-stats-grid]' );
				var stats = [
					[ 'Open', money( q.open ) ],
					[ 'Previous Close', money( q.prev_close ) ],
					[ "Day's High", money( q.day_high ) ],
					[ "Day's Low", money( q.day_low ) ],
					[ '52-Week High', money( q.week52_high ) ],
					[ '52-Week Low', money( q.week52_low ) ],
					[ 'Volume', compact( q.volume ) ],
					[ 'Market Cap', q.market_cap ? '₹' + compact( q.market_cap ) : '—' ],
					[ 'P/E', num( q.pe ) ],
					[ 'P/B', num( q.pb ) ],
					[ 'EPS', num( q.eps ) ],
					[ 'Dividend Yield', ( q.div_yield !== null && q.div_yield !== undefined && q.div_yield !== '' ) ? num( q.div_yield ) + '%' : '—' ],
					[ 'Book Value', money( q.book_value ) ],
					[ 'Face Value', money( q.face_value ) ]
				];
				grid.innerHTML = stats.map( function ( s ) {
					return '<div class="ismd-stat"><span>' + esc( s[ 0 ] ) + '</span><strong>' + esc( s[ 1 ] ) + '</strong></div>';
				} ).join( '' );

				if ( CFG.loggedIn ) {
					var toggle = head.querySelector( '[data-ismd-watch-toggle]' );
					if ( toggle ) {
						toggle.addEventListener( 'click', function () {
							api( '/watchlist', { method: 'POST', data: { action: 'add', symbol: symbol } } ).then( function () {
								toggle.textContent = '★ Saved';
							} ).catch( function () {} );
						} );
					}
				}
			} ).catch( function () {} );
		}

		loadQuote();

		var signalBody = page.querySelector( '[data-ismd-signal-body]' );
		if ( signalBody ) {
			signalBody.innerHTML = skeleton();
			api( '/stock/' + encodeURIComponent( symbol ) + '/signal' ).then( function ( s ) {
				if ( s.error ) {
					signalBody.innerHTML = '<div class="ismd-empty">' + esc( s.message ) + '</div>' +
						'<p class="ismd-methodology"><strong>Methodology</strong><br>' + ( s.methodology || [] ).map( esc ).join( '<br>' ) + '</p>' +
						'<p class="ismd-disclaimer">' + esc( s.disclaimer ) + '</p>';
					return;
				}

				var vCls = s.verdict.indexOf( 'BUY' ) !== -1 ? 'buy' : s.verdict.indexOf( 'SELL' ) !== -1 ? 'sell' : 'hold';
				var pinPos = Math.max( 0, Math.min( 100, ( ( Number( s.score ) + 100 ) / 200 ) * 100 ) );

				signalBody.innerHTML =
					'<div><span class="ismd-signal-verdict ' + vCls + '">' + esc( s.verdict_label ) + '</span>' +
					'<span class="ismd-muted"> · trend: <strong class="' + esc( s.trend ) + '">' + esc( s.trend ) + '</strong> · score ' + esc( s.score ) + ' (−100 … +100)</span></div>' +
					'<div class="ismd-signal-score-bar"><span class="ismd-signal-score-pin" style="left:' + pinPos + '%"></span></div>' +
					'<div class="ismd-signal-grid"><div><h4>Why this signal</h4>' +
					( s.reasons || [] ).map( function ( r ) {
						return '<div class="ismd-reason"><span><strong>' + esc( r.label ) + '</strong><br><span class="ismd-muted">' + esc( r.value ) + '</span></span><span class="ismd-reason-bias ' + esc( r.bias ) + '">' + esc( r.bias ) + '</span></div>';
					} ).join( '' ) + '</div>' +
					'<div><h4>Levels & scenarios</h4>' +
					'<p><strong>Support:</strong> ' + ( ( s.support || [] ).map( function ( v ) { return money( v ); } ).join( ', ' ) || '—' ) + '<br>' +
					'<strong>Resistance:</strong> ' + ( ( s.resistance || [] ).map( function ( v ) { return money( v ); } ).join( ', ' ) || '—' ) + '</p>' +
					( s.upside_scenario ? '<p>' + esc( s.upside_scenario ) + '</p>' : '' ) +
					( s.downside_scenario ? '<p>' + esc( s.downside_scenario ) + '</p>' : '' ) +
					( ( s.risks || [] ).length ? '<h4>Risk notes</h4><ul>' + s.risks.map( function ( r ) { return '<li>' + esc( r ) + '</li>'; } ).join( '' ) + '</ul>' : '' ) +
					'</div></div>' +
					'<p class="ismd-methodology"><strong>Methodology</strong><br>' + ( s.methodology || [] ).map( esc ).join( '<br>' ) +
					'<br><em>Data as of: ' + esc( s.generated_at ) + ( s.data_attribution ? ' · ' + esc( s.data_attribution ) : '' ) + '</em></p>' +
					'<p class="ismd-disclaimer">' + esc( s.disclaimer ) + '</p>';
			} ).catch( function () {
				signalBody.innerHTML = emptyState( CFG.i18n.error, true );
			} );
		}

		var fundBody = page.querySelector( '[data-ismd-fundamentals-body]' );
		if ( fundBody ) {
			fundBody.innerHTML = skeleton();
			api( '/stock/' + encodeURIComponent( symbol ) + '/fundamentals' ).then( function ( res ) {
				if ( ! res.available ) {
					fundBody.innerHTML = '<div class="ismd-empty">' + esc( res.message ) + '</div>';
					return;
				}
				var d = res.data || {};
				var tables = '';

				function finTable( title, rows ) {
					var body = rows.map( function ( r ) {
						return '<tr><td>' + esc( r[ 0 ] ) + '</td><td>' + esc( r[ 1 ] === null || r[ 1 ] === undefined ? '—' : '₹' + compact( r[ 1 ] ) ) + '</td></tr>';
					} ).join( '' );
					if ( ! body ) { return ''; }
					return '<div><h4>' + esc( title ) + '</h4><div class="ismd-table-wrap"><table class="ismd-table"><thead><tr><th>Period</th><th>Value</th></tr></thead><tbody>' + body + '</tbody></table></div></div>';
				}

				var profileRows = [];
				var p = d.profile || {};
				[ [ 'Company', p.name ], [ 'Sector', p.sector ], [ 'Industry', p.industry ], [ 'Market Cap', p.market_cap ? '₹' + compact( p.market_cap ) : null ], [ 'P/E', p.pe ], [ 'CEO', p.ceo ] ].forEach( function ( r ) {
					if ( r[ 1 ] !== null && r[ 1 ] !== undefined && r[ 1 ] !== '' ) {
						profileRows.push( '<div class="ismd-stat"><span>' + esc( r[ 0 ] ) + '</span><strong>' + esc( r[ 1 ] ) + '</strong></div>' );
					}
				} );

				if ( profileRows.length ) {
					tables += '<div><h4>Company profile</h4><div class="ismd-stats-grid">' + profileRows.join( '' ) + '</div></div>';
				}

				tables += finTable( 'Quarterly results', ( d.quarterly || [] ).map( function ( q ) { return [ q.period, q.revenue ]; } ) );
				tables += finTable( 'Annual results', ( d.annual || [] ).map( function ( q ) { return [ q.period, q.revenue ]; } ) );

				fundBody.innerHTML = '<div class="ismd-fund-tables">' + ( tables || emptyState( CFG.i18n.noData ) ) + '</div>' +
					'<p class="ismd-attr">' + esc( 'Provider: ' + ( d.provider || '—' ) + ' · fundamentals availability depends on your data provider plan.' ) + '</p>';
			} ).catch( function () {
				fundBody.innerHTML = emptyState( CFG.i18n.error, true );
			} );
		}

		var newsBody = page.querySelector( '[data-ismd-news-body]' );
		if ( newsBody ) {
			newsBody.innerHTML = skeleton();
			api( '/stock/' + encodeURIComponent( symbol ) + '/news' ).then( function ( res ) {
				var items = res.items || [];
				newsBody.innerHTML = items.length ? items.map( newsItemHtml ).join( '' ) : emptyState( CFG.i18n.noData );
			} ).catch( function () {
				newsBody.innerHTML = emptyState( CFG.i18n.error, true );
			} );
		}
	}

	function newsItemHtml( n ) {
		var when = '';
		if ( n.published_at ) {
			var d = new Date( String( n.published_at ).replace( ' ', 'T' ) + ( /Z$|[+\-]\d\d:\d\d$/.test( String( n.published_at ) ) ? '' : 'Z' ) );
			if ( ! isNaN( d.getTime() ) ) { when = d.toLocaleString( 'en-IN' ); }
		}
		return '<div class="ismd-news-item">' +
			'<a href="' + esc( n.url || '#' ) + '" target="_blank" rel="noopener noreferrer nofollow">' + esc( n.title ) + '</a>' +
			( n.excerpt ? '<div class="ismd-news-excerpt">' + esc( String( n.excerpt ).slice( 0, 220 ) ) + ( String( n.excerpt ).length > 220 ? '…' : '' ) + '</div>' : '' ) +
			'<div class="ismd-news-meta">' + esc( n.source || '' ) + ( when ? ' · ' + when : '' ) + ( n.symbol ? ' · ' + esc( n.symbol ) : '' ) + '</div>' +
			'</div>';
	}

	function initScreener() {
		var sections = document.querySelectorAll( '[data-ismd="screener"]' );
		if ( ! sections.length ) { return; }

		sections.forEach( function ( section ) {
			var form = section.querySelector( '[data-ismd-screener-form]' );
			var table = section.querySelector( '[data-ismd-screener-table]' );
			var pagination = section.querySelector( '[data-ismd-screener-pagination]' );
			var strategiesEl = section.querySelector( '[data-ismd-strategies]' );
			var sectorSelect = section.querySelector( '[data-ismd-sector-select]' );
			var savedSelect = section.querySelector( '[data-ismd-saved-screens]' );
			var page = 1;
			var strategy = '';
			var lastQuery = '';

			function buildQuery( resetPage ) {
				if ( resetPage ) { page = 1; }
				var params = new URLSearchParams();
				new FormData( form ).forEach( function ( value, key ) {
					if ( value === '' || value === null ) { return; }
					if ( key === 'mcap_min' || key === 'mcap_max' ) {
						value = String( Number( value ) * 1e7 );
					}
					params.append( key, value );
				} );
				if ( strategy ) { params.set( 'strategy', strategy ); }
				params.set( 'page', String( page ) );
				lastQuery = params.toString();
				return lastQuery;
			}

			function fetchScreen( query ) {
				table.innerHTML = skeleton();
				pagination.innerHTML = '';

				api( '/screener?' + query ).then( function ( res ) {
					var rows = res.rows || [];

					if ( sectorSelect && sectorSelect.options.length <= 1 && res.sectors ) {
						res.sectors.forEach( function ( s ) {
							var opt = el( 'option', '', s );
							opt.value = s;
							sectorSelect.appendChild( opt );
						} );
					}

					if ( strategiesEl && ! strategiesEl.childNodes.length && res.strategies ) {
						Object.keys( res.strategies ).forEach( function ( key ) {
							var chip = el( 'button', 'ismd-chip', res.strategies[ key ] );
							chip.type = 'button';
							chip.setAttribute( 'data-ismd-strategy', key );
							chip.addEventListener( 'click', function () {
								strategy = strategy === key ? '' : key;
								section.querySelectorAll( '[data-ismd-strategy]' ).forEach( function ( c ) {
									c.classList.toggle( 'ismd-active', c.getAttribute( 'data-ismd-strategy' ) === strategy );
								} );
								fetchScreen( buildQuery( true ) );
							} );
							strategiesEl.appendChild( chip );
						} );
					}

					if ( ! rows.length ) {
						table.innerHTML = emptyState( CFG.i18n.noData );
						return;
					}

					var html = '<table class="ismd-table"><thead><tr>' +
						'<th>Stock</th><th>Price (₹)</th><th>Chg %</th><th>Mkt Cap</th><th>P/E</th><th>P/B</th><th>EPS</th><th>Div Yld</th><th>Volume</th>' +
						'</tr></thead><tbody>';

					rows.forEach( function ( s ) {
						var cls = signClass( s.change_pct );
						html += '<tr>' +
							'<td>' + stockLink( s.symbol, s.name, s.sector || '' ) + '</td>' +
							'<td>' + money( s.price ) + '</td>' +
							'<td class="' + cls + '">' + pct( s.change_pct ) + '</td>' +
							'<td>' + compact( s.market_cap ) + '</td>' +
							'<td>' + num( s.pe ) + '</td>' +
							'<td>' + num( s.pb ) + '</td>' +
							'<td>' + num( s.eps ) + '</td>' +
							'<td>' + ( s.div_yield ? num( s.div_yield ) + '%' : '—' ) + '</td>' +
							'<td>' + compact( s.volume ) + '</td>' +
							'</tr>';
					} );
					html += '</tbody></table>';
					table.innerHTML = html;

					var pageSize = res.page_size || 25;
					var pages = Math.min( 12, Math.ceil( ( res.total || 0 ) / pageSize ) );
					if ( pages > 1 ) {
						var nav = '<button type="button" class="ismd-chip" data-ismd-page="prev"' + ( page <= 1 ? ' disabled' : '' ) + '>‹</button>';
						for ( var p = 1; p <= pages; p++ ) {
							nav += '<button type="button" class="ismd-chip' + ( p === page ? ' ismd-active' : '' ) + '" data-ismd-page="' + p + '">' + p + '</button>';
						}
						nav += '<button type="button" class="ismd-chip" data-ismd-page="next"' + ( page >= pages ? ' disabled' : '' ) + '>›</button>';
						pagination.innerHTML = nav;

						pagination.querySelectorAll( '[data-ismd-page]' ).forEach( function ( btn ) {
							btn.addEventListener( 'click', function () {
								var v = btn.getAttribute( 'data-ismd-page' );
								if ( v === 'prev' && page > 1 ) { page--; }
								else if ( v === 'next' && page < pages ) { page++; }
								else if ( v !== 'prev' && v !== 'next' ) { page = parseInt( v, 10 ) || 1; }
								fetchScreen( buildQuery( false ) );
							} );
						} );
					}
				} ).catch( function () {
					table.innerHTML = emptyState( CFG.i18n.error, true );
				} );
			}

			function readScreens() {
				try { return JSON.parse( localStorage.getItem( 'ismd-screens' ) || '[]' ); } catch ( e ) { return []; }
			}

			function renderSavedScreens() {
				if ( ! savedSelect ) { return; }
				var screens = readScreens();
				savedSelect.innerHTML = '<option value="">' + esc( 'Saved screens…' ) + '</option>';
				screens.forEach( function ( s, i ) {
					var opt = el( 'option', '', s.name );
					opt.value = String( i );
					savedSelect.appendChild( opt );
				} );
			}

			if ( form ) {
				form.addEventListener( 'submit', function ( ev ) {
					ev.preventDefault();
					fetchScreen( buildQuery( true ) );
				} );
			}

			var resetBtn = section.querySelector( '[data-ismd-screener-reset]' );
			if ( resetBtn ) {
				resetBtn.addEventListener( 'click', function () {
					form.reset();
					strategy = '';
					section.querySelectorAll( '[data-ismd-strategy]' ).forEach( function ( c ) { c.classList.remove( 'ismd-active' ); } );
					fetchScreen( buildQuery( true ) );
				} );
			}

			var saveBtn = section.querySelector( '[data-ismd-save-screen]' );
			if ( saveBtn ) {
				saveBtn.addEventListener( 'click', function () {
					var name = window.prompt( 'Name this screen:', strategy || 'My screen' );
					if ( ! name ) { return; }
					var params = {};
					new FormData( form ).forEach( function ( value, key ) {
						if ( value !== '' && value !== null ) { params[ key ] = value; }
					} );
					if ( strategy ) { params.__strategy = strategy; }
					var screens = readScreens();
					screens.push( { name: name, params: params } );
					try { localStorage.setItem( 'ismd-screens', JSON.stringify( screens ) ); } catch ( e ) {}
					renderSavedScreens();
				} );
			}

			if ( savedSelect ) {
				savedSelect.addEventListener( 'change', function () {
					var screens = readScreens();
					var s = screens[ parseInt( savedSelect.value, 10 ) ];
					if ( ! s ) { return; }
					form.reset();
					strategy = s.params.__strategy || '';
					Object.keys( s.params ).forEach( function ( key ) {
						if ( key === '__strategy' ) { return; }
						var field = form.elements[ key ];
						if ( field ) { field.value = s.params[ key ]; }
					} );
					section.querySelectorAll( '[data-ismd-strategy]' ).forEach( function ( c ) {
						c.classList.toggle( 'ismd-active', c.getAttribute( 'data-ismd-strategy' ) === strategy );
					} );
					fetchScreen( buildQuery( true ) );
				} );
			}

			renderSavedScreens();
			fetchScreen( buildQuery( false ) );
		} );
	}

	function initCompare() {
		var sections = document.querySelectorAll( '[data-ismd="compare"]' );
		if ( ! sections.length ) { return; }

		sections.forEach( function ( section ) {
			var input = section.querySelector( '[data-ismd-compare-input]' );
			var chipsEl = section.querySelector( '[data-ismd-compare-chips]' );
			var tableEl = section.querySelector( '[data-ismd-compare-table]' );
			var chartEl = section.querySelector( '[data-ismd-compare-chart]' );
			var attrEl = section.querySelector( '[data-ismd-compare-attr]' );

			var defaults = [ 'RELIANCE', 'TCS', 'INFY' ];
			var initial = ( section.getAttribute( 'data-ismd-initial' ) || '' )
				.split( ',' ).map( function ( s ) { return s.trim().toUpperCase(); } ).filter( Boolean );
			var symbols = initial.slice( 0, 5 );
			defaults.forEach( function ( d ) {
				if ( symbols.length < 2 && symbols.indexOf( d ) === -1 ) { symbols.push( d ); }
			} );

			var palette = [ '#1a56db', '#0d9459', '#d8352c', '#e8a33d', '#8250df' ];
			var chart = null;
			var seriesMap = {};

			function renderChips() {
				chipsEl.innerHTML = '';
				symbols.forEach( function ( sym, i ) {
					var chip = el( 'span', 'ismd-chip ismd-active' );
					chip.innerHTML = esc( sym ) + ' <button type="button" aria-label="Remove ' + esc( sym ) + '" data-ismd-remove="' + esc( sym ) + '" style="border:0;background:none;cursor:pointer;color:inherit;font-weight:700;">✕</button>';
					if ( i < palette.length ) { chip.style.borderColor = palette[ i ]; }
					chipsEl.appendChild( chip );
				} );

				chipsEl.querySelectorAll( '[data-ismd-remove]' ).forEach( function ( btn ) {
					btn.addEventListener( 'click', function () {
						var sym = btn.getAttribute( 'data-ismd-remove' );
						symbols = symbols.filter( function ( s ) { return s !== sym; } );
						renderChips();
						fetchCompare();
					} );
				} );
			}

			function fetchCompare() {
				if ( symbols.length < 2 ) {
					tableEl.innerHTML = emptyState( 'Add at least 2 stocks to compare.' );
					chartEl.innerHTML = '';
					if ( attrEl ) { attrEl.textContent = ''; }
					return;
				}

				tableEl.innerHTML = skeleton();
				api( '/compare?symbols=' + encodeURIComponent( symbols.join( ',' ) ) ).then( function ( res ) {
					var metrics = res.metrics || {};
					var performance = res.performance || {};

					var labelMap = [
						[ 'price', 'Current Price (₹)', 'money' ],
						[ 'market_cap', 'Market Cap', 'compact' ],
						[ 'pe', 'P/E Ratio', 'num' ],
						[ 'pb', 'P/B Ratio', 'num' ],
						[ 'eps', 'EPS (₹)', 'num' ],
						[ 'div_yield', 'Dividend Yield', 'divy' ],
						[ '1M', '1M Performance', 'perf' ],
						[ '1Y', '1Y Performance', 'perf' ],
						[ '5Y', '5Y Performance', 'perf' ]
					];

					var html = '<table class="ismd-table"><thead><tr><th>Metric</th>';
					symbols.forEach( function ( sym ) {
						html += '<th>' + esc( sym ) + '</th>';
					} );
					html += '</tr></thead><tbody>';

					labelMap.forEach( function ( row ) {
						var key = row[ 0 ];
						var fmt = row[ 1 ] !== undefined ? row[ 2 ] : 'num';
						html += '<tr><th>' + esc( row[ 1 ] ) + '</th>';
						symbols.forEach( function ( sym ) {
							var v;
							if ( fmt === 'perf' ) {
								v = performance[ sym ] ? performance[ sym ][ key ] : null;
								html += '<td class="' + signClass( v ) + '">' + pct( v ) + '</td>';
							} else if ( fmt === 'divy' ) {
								v = metrics[ sym ] ? metrics[ sym ][ key ] : null;
								html += '<td>' + ( v ? num( v ) + '%' : '—' ) + '</td>';
							} else if ( fmt === 'money' ) {
								v = metrics[ sym ] ? metrics[ sym ][ key ] : null;
								html += '<td>' + money( v ) + '</td>';
							} else if ( fmt === 'compact' ) {
								v = metrics[ sym ] ? metrics[ sym ][ key ] : null;
								html += '<td>' + compact( v ) + '</td>';
							} else {
								v = metrics[ sym ] ? metrics[ sym ][ key ] : null;
								html += '<td>' + num( v ) + '</td>';
							}
						} );
						html += '</tr>';
					} );

					html += '</tbody></table>';
					tableEl.innerHTML = html;

					if ( attrEl ) {
						attrEl.textContent = ( res.is_demo ? '⚠ ' : '' ) + 'Performance and series data: ' + ( res.is_demo ? 'demo (simulated) values, not real market prices.' : 'provider historical data.' );
					}

					drawChart( performance );
				} ).catch( function () {
					tableEl.innerHTML = emptyState( CFG.i18n.error, true );
				} );
			}

			function drawChart( performance ) {
				if ( ! LWC || ! chartEl ) { return; }
				chartEl.innerHTML = '';
				if ( chart ) { chart.remove(); }
				seriesMap = {};

				var c = chartColors();
				chart = LWC.createChart( chartEl, {
					height: 340,
					width: chartEl.clientWidth,
					layout: { background: { type: 'solid', color: 'transparent' }, textColor: c.text, fontSize: 11 },
					grid: { vertLines: { color: c.grid }, horzLines: { color: c.grid } },
					timeScale: { borderColor: c.grid },
					rightPriceScale: { borderColor: c.grid },
					crosshair: { mode: LWC.CrosshairMode ? LWC.CrosshairMode.Normal : 0 }
				} );

				symbols.forEach( function ( sym, i ) {
					var candles = ( performance[ sym ] && performance[ sym ].series ) || [];
					if ( candles.length < 2 ) { return; }

					var step = Math.max( 1, Math.ceil( candles.length / 300 ) );
					var base = Number( candles[ 0 ].close ) || 1;
					var points = [];
					for ( var k = 0; k < candles.length; k += step ) {
						points.push( { time: candles[ k ].time, value: ( Number( candles[ k ].close ) / base ) * 100 } );
					}

					seriesMap[ sym ] = chart.addLineSeries( {
						color: palette[ i % palette.length ],
						lineWidth: 2,
						priceLineVisible: false,
						lastValueVisible: false
					} );
					seriesMap[ sym ].setData( points );
				} );

				chart.timeScale().fitContent();
			}

			if ( input ) {
				input.addEventListener( 'keydown', function ( ev ) {
					if ( ev.key !== 'Enter' ) { return; }
					ev.preventDefault();
					var sym = input.value.trim().toUpperCase().replace( /[^A-Z0-9&-]/g, '' );
					if ( ! sym || symbols.indexOf( sym ) !== -1 || symbols.length >= 5 ) { return; }
					input.value = '';
					symbols.push( sym );
					renderChips();
					fetchCompare();
				} );
			}

			if ( chartEl ) {
				window.addEventListener( 'resize', function () {
					if ( chart ) { chart.applyOptions( { width: chartEl.clientWidth } ); }
				} );
			}

			renderChips();
			fetchCompare();
		} );
	}

	function initWatchlist() {
		var sections = document.querySelectorAll( '[data-ismd="watchlist"]' );
		if ( ! sections.length ) { return; }

		sections.forEach( function ( section ) {
			var table = section.querySelector( '[data-ismd-watchlist-table]' );
			var summary = section.querySelector( '[data-ismd-watchlist-summary]' );
			var addInput = section.querySelector( '[data-ismd-watchlist-add]' );
			var alertForm = section.querySelector( '[data-ismd-alert-form]' );
			var alertType = section.querySelector( '[data-ismd-alert-type]' );
			var alertValue = section.querySelector( '[data-ismd-alert-value]' );
			var alertSymbol = section.querySelector( '[data-ismd-alert-symbol]' );
			var alertList = section.querySelector( '[data-ismd-alerts-list]' );
			var loginNote = section.querySelector( '[data-ismd-watchlist-login-note]' );

			if ( ! CFG.loggedIn ) {
				table.innerHTML = emptyState( CFG.i18n.loginFirst );
				if ( loginNote ) { loginNote.hidden = false; }
				if ( addInput ) { addInput.disabled = true; }
				if ( alertForm ) { alertForm.hidden = true; }
				return;
			}

			var symbols = [];

			function typeLabel( t ) {
				return {
					price_above: 'Price above',
					price_below: 'Price below',
					pct_up: 'Day gain ≥',
					pct_down: 'Day loss ≥'
				}[ t ] || t;
			}

			function renderAlerts( alerts ) {
				if ( ! alertList ) { return; }
				if ( ! ( alerts || [] ).length ) {
					alertList.innerHTML = '';
					return;
				}
				var html = '<div class="ismd-alert-items">';
				alerts.forEach( function ( a ) {
					var triggered = a.status === 'triggered';
					html += '<div class="ismd-alert-item' + ( triggered ? ' ismd-alert-triggered' : '' ) + '">' +
						'<strong>' + esc( a.symbol ) + '</strong> — ' + esc( typeLabel( a.alert_type ) ) + ' ' + esc( String( a.compare_value ) ) +
						' <span class="ismd-alert-status">' + esc( triggered ? 'Triggered' : 'Active' ) + '</span>' +
						' <button type="button" class="ismd-alert-delete" data-ismd-alert-delete="' + esc( String( a.id ) ) + '" aria-label="Delete alert">✕</button>' +
						'</div>';
				} );
				alertList.innerHTML = html + '</div>';

				alertList.querySelectorAll( '[data-ismd-alert-delete]' ).forEach( function ( btn ) {
					btn.addEventListener( 'click', function () {
						api( '/alerts?id=' + encodeURIComponent( btn.getAttribute( 'data-ismd-alert-delete' ) ), { method: 'DELETE' } ).then( function ( res ) {
							renderAlerts( res.alerts || [] );
						} );
					} );
				} );
			}

			function renderQuotes( quotes ) {
				if ( ! quotes.length ) {
					table.innerHTML = emptyState( 'Your watchlist is empty. Add a stock above.' );
					if ( summary ) { summary.textContent = ''; }
					return;
				}

				var up = 0, down = 0, sum = 0;
				quotes.forEach( function ( q ) {
					var ch = Number( q.change_pct || 0 );
					if ( ch > 0 ) { up++; } else if ( ch < 0 ) { down++; }
					sum += ch;
				} );

				if ( summary ) {
					summary.innerHTML = quotes.length + ' stocks · <span class="up">' + up + ' up</span> · <span class="down">' + down + ' down</span> · avg <span class="' + signClass( sum / quotes.length ) + '">' + pct( sum / quotes.length ) + '</span>';
				}

				var html = '<table class="ismd-table"><thead><tr><th>Stock</th><th>Price (₹)</th><th>Change</th><th>Change %</th><th>Volume</th><th></th></tr></thead><tbody>';
				quotes.forEach( function ( q ) {
					var cls = signClass( q.change_pct );
					html += '<tr>' +
						'<td>' + stockLink( q.symbol, q.name, q.name ) + '</td>' +
						'<td>' + money( q.price ) + '</td>' +
						'<td class="' + cls + '">' + signed( q.change_abs ) + '</td>' +
						'<td class="' + cls + '">' + pct( q.change_pct ) + '</td>' +
						'<td>' + compact( q.volume ) + '</td>' +
						'<td><button type="button" class="ismd-watchlist-remove" data-ismd-remove="' + esc( q.symbol ) + '" aria-label="Remove from watchlist">✕</button></td>' +
						'</tr>';
				} );
				table.innerHTML = html + '</tbody></table>';

				table.querySelectorAll( '[data-ismd-remove]' ).forEach( function ( btn ) {
					btn.addEventListener( 'click', function () {
						setWatchlist( symbols.filter( function ( s ) { return s !== btn.getAttribute( 'data-ismd-remove' ); } ) );
					} );
				} );
			}

			function load() {
				table.innerHTML = skeleton();
				api( '/watchlist' ).then( function ( res ) {
					symbols = ( res.watchlist && res.watchlist.symbols ) || [];
					var quotes = res.quotes || [];
					renderQuotes( quotes );

					if ( alertSymbol ) {
						alertSymbol.innerHTML = '';
						var src = quotes.length ? quotes : symbols.map( function ( s ) { return { symbol: s, name: '' }; } );
						src.forEach( function ( q ) {
							var opt = el( 'option', '', q.symbol + ( q.name ? ' — ' + q.name : '' ) );
							opt.value = q.symbol;
							alertSymbol.appendChild( opt );
						} );
					}

					renderAlerts( res.alerts || [] );
				} ).catch( function () {
					table.innerHTML = emptyState( CFG.i18n.error, true );
				} );
			}

			function setWatchlist( next ) {
				api( '/watchlist', {
					method: 'POST',
					data: { symbols: next }
				} ).then( load ).catch( function () {
					table.innerHTML = emptyState( CFG.i18n.error, true );
				} );
			}

			if ( addInput ) {
				addInput.addEventListener( 'keydown', function ( ev ) {
					if ( ev.key !== 'Enter' ) { return; }
					ev.preventDefault();
					var sym = addInput.value.trim().toUpperCase().replace( /[^A-Z0-9&-]/g, '' );
					if ( ! sym || symbols.indexOf( sym ) !== -1 ) { return; }
					addInput.value = '';
					setWatchlist( symbols.concat( [ sym ] ) );
				} );
			}

			if ( alertForm ) {
				alertForm.addEventListener( 'submit', function ( ev ) {
					ev.preventDefault();
					var value = Number( alertValue && alertValue.value );
					if ( ! alertSymbol || ! alertSymbol.value || isNaN( value ) || alertValue.value === '' ) { return; }
					api( '/alerts', {
						method: 'POST',
						data: { symbol: alertSymbol.value, type: alertType.value, value: value }
					} ).then( function ( res ) {
						alertValue.value = '';
						renderAlerts( res.alerts || [] );
					} ).catch( function () {
						if ( alertList ) { alertList.innerHTML = emptyState( CFG.i18n.error, true ); }
					} );
				} );
			}

			load();
		} );
	}

	function initNews() {
		var sections = document.querySelectorAll( '[data-ismd="news"]' );
		if ( ! sections.length ) { return; }

		sections.forEach( function ( section ) {
			var catsEl = section.querySelector( '[data-ismd-news-cats]' );
			var list = section.querySelector( '[data-ismd-news-list]' );
			var category = section.getAttribute( 'data-ismd-category' ) || 'all';
			var limit = section.getAttribute( 'data-ismd-limit' ) || '15';

			function fetchList() {
				list.innerHTML = skeleton();
				api( '/news?symbol=&category=' + encodeURIComponent( category ) + '&limit=' + encodeURIComponent( limit ) ).then( function ( res ) {
					var items = res.items || [];

					if ( catsEl && ! catsEl.childNodes.length ) {
						var cats = [ [ 'all', 'All' ] ].concat( ( res.categories || [] ).map( function ( c ) {
							return Array.isArray( c ) ? c : [ c, c ];
						} ) );
						cats.forEach( function ( pair ) {
							var chip = el( 'button', 'ismd-chip' + ( category === pair[ 0 ] ? ' ismd-active' : '' ), pair[ 1 ] );
							chip.type = 'button';
							chip.setAttribute( 'data-ismd-news-cat', pair[ 0 ] );
							chip.addEventListener( 'click', function () {
								category = pair[ 0 ];
								catsEl.querySelectorAll( '[data-ismd-news-cat]' ).forEach( function ( c ) {
									c.classList.toggle( 'ismd-active', c.getAttribute( 'data-ismd-news-cat' ) === category );
								} );
								fetchList();
							} );
							catsEl.appendChild( chip );
						} );
					}

					if ( ! items.length ) {
						list.innerHTML = emptyState( CFG.i18n.noData );
						return;
					}

					list.innerHTML = items.map( newsItemHtml ).join( '' );
				} ).catch( function () {
					list.innerHTML = emptyState( CFG.i18n.error, true );
				} );
			}

			fetchList();
		} );
	}

	function startPolling() {
		var interval = ( parseInt( CFG.poll, 10 ) || 60 ) * 1000;
		window.setInterval( function () {
			if ( document.hidden ) { return; }
			if ( marketState && ! marketState.open ) { return; }
			loadIndices();
		}, interval );
	}

	function boot() {
		initTheme();
		initTabs();
		initMovers();
		initSearch();
		initCharts();
		initStockPage();
		initScreener();
		initCompare();
		initWatchlist();
		initNews();
		loadIndices();
		startPolling();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
