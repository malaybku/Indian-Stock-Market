/**
 * ISM Dashboard — Gutenberg block registration.
 *
 * Registers the server-rendered dynamic block `ismd/dashboard-component`.
 * `save: null` because all markup is produced by the PHP render callback,
 * which delegates to the same shortcode handlers used on the frontend.
 */
( function ( blocks, blockEditor, components, element ) {
	'use strict';

	if ( ! blocks || ! blocks.registerBlockType ) {
		return;
	}

	var el = element.createElement;
	var __ = window.wp && window.wp.i18n ? window.wp.i18n.__ : function ( s ) { return s; };
	var InspectorControls = blockEditor.InspectorControls || components.InspectorControls;
	var PanelBody = components.PanelBody;
	var SelectControl = components.SelectControl;
	var TextControl = components.TextControl;
	var RangeControl = components.RangeControl;

	var COMPONENTS = [
		{ value: 'market_dashboard', label: 'Full Market Dashboard' },
		{ value: 'market_indices', label: 'Market Indices' },
		{ value: 'top_gainers', label: 'Top Gainers' },
		{ value: 'top_losers', label: 'Top Losers' },
		{ value: 'most_active', label: 'Most Active' },
		{ value: 'screener', label: 'Stock Screener' },
		{ value: 'stock_chart', label: 'Stock Chart' },
		{ value: 'stock_details', label: 'Stock Details' },
		{ value: 'market_news', label: 'Market News' },
		{ value: 'stock_comparison', label: 'Stock Comparison' },
		{ value: 'user_watchlist', label: 'User Watchlist' }
	];

	var NEEDS_SYMBOL = { stock_chart: true, stock_details: true };
	var USES_LIMIT = {
		market_indices: true, top_gainers: true, top_losers: true,
		most_active: true, market_news: true
	};

	blocks.registerBlockType( 'ismd/dashboard-component', {
		apiVersion: 2,
		title: 'ISM Dashboard',
		description: 'Indian stock market components: dashboard, indices, gainers/losers, charts, screener, news, watchlist and more. Rendered by the Indian Stock Market Live Dashboard plugin.',
		icon: 'chart-line',
		category: 'widgets',
		keywords: [ 'stock', 'market', 'nse', 'bse', 'nifty', 'sensex' ],
		supports: {
			html: false,
			align: [ 'wide', 'full' ]
		},

		attributes: {
			component: { type: 'string', default: 'market_dashboard' },
			symbol: { type: 'string', default: '' },
			limit: { type: 'number', default: 10 }
		},

		edit: function ( props ) {
			var component = props.attributes.component;
			var needsSymbol = !! NEEDS_SYMBOL[ component ];
			var usesLimit = !! USES_LIMIT[ component ];

			var controls = el(
				InspectorControls,
				{},
				el(
					PanelBody,
					{ title: __( 'Component settings' ), initialOpen: true },
					el( SelectControl, {
						label: __( 'Component' ),
						value: component,
						options: COMPONENTS,
						onChange: function ( value ) {
							props.setAttributes( { component: value } );
						}
					} ),
					needsSymbol ? el( TextControl, {
						label: __( 'Stock symbol (NSE ticker)' ),
						help: __( 'e.g. RELIANCE, TCS, HDFCBANK' ),
						value: props.attributes.symbol,
						onChange: function ( value ) {
							props.setAttributes( { symbol: value.toUpperCase().replace( /[^A-Z0-9&-]/g, '' ) } );
						}
					} ) : null,
					usesLimit ? el( RangeControl, {
						label: __( 'Number of items' ),
						min: 1,
						max: 50,
						value: props.attributes.limit,
						onChange: function ( value ) {
							props.setAttributes( { limit: value } );
						}
					} ) : null
				)
			);

			var preview;
			if ( needsSymbol && ! props.attributes.symbol ) {
				preview = el(
					'div',
					{ style: { padding: '16px', background: '#f0f4f8', borderRadius: '8px', color: '#5f6b7c' } },
					__( 'Set a stock symbol (e.g. RELIANCE) in the block settings to preview this component.' )
				);
			} else {
				var attrs = { limit: props.attributes.limit };
				if ( needsSymbol ) { attrs.symbol = props.attributes.symbol; }
				preview = el( 'div', { className: 'ismd-block-placeholder' },
					el( 'strong', {}, 'ISM Dashboard — ' + ( COMPONENTS.filter( function ( c ) { return c.value === component; } )[ 0 ] || {} ).label ),
					el( 'p', { style: { margin: '6px 0 0', color: '#5f6b7c' } },
						__( 'Live component. It renders with real data on the published page (frontend assets and REST data load there).' )
					)
				);
			}

			return el( element.Fragment, {}, controls, preview );
		},

		save: function () {
			return null;
		}
	} );
} )( window.wp.blocks, window.wp.blockEditor, window.wp.components, window.wp.element );
