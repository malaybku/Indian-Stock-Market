<?php
/**
 * Shortcodes. Each shortcode renders a server-side shell that the frontend
 * script hydrates with real REST data — no placeholder content, no fake
 * numbers. Where data is unavailable the UI states that explicitly.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode registry.
 */
final class ISM_Shortcodes {

	/**
	 * Registered?
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Register shortcodes.
	 */
	public static function init(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;

		add_shortcode( 'ism_market_dashboard', array( self::class, 'market_dashboard' ) );
		add_shortcode( 'ism_market_indices', array( self::class, 'market_indices' ) );
		add_shortcode( 'ism_top_gainers', array( self::class, 'top_gainers' ) );
		add_shortcode( 'ism_top_losers', array( self::class, 'top_losers' ) );
		add_shortcode( 'ism_most_active', array( self::class, 'most_active' ) );
		add_shortcode( 'ism_stock_screener', array( self::class, 'screener' ) );
		add_shortcode( 'ism_stock_chart', array( self::class, 'stock_chart' ) );
		add_shortcode( 'ism_stock_details', array( self::class, 'stock_details' ) );
		add_shortcode( 'ism_market_news', array( self::class, 'market_news' ) );
		add_shortcode( 'ism_stock_comparison', array( self::class, 'stock_comparison' ) );
		add_shortcode( 'ism_user_watchlist', array( self::class, 'user_watchlist' ) );
	}

	/**
	 * Ensure frontend assets are enqueued when a shortcode renders.
	 */
	private static function enqueue(): void {
		wp_enqueue_style( 'ismd-frontend' );
		wp_enqueue_script( 'ismd-frontend' );
	}

	/**
	 * Wrap content in a themed container with an optional theme toggle.
	 *
	 * @param string $inner      Inner HTML.
	 * @param string $extraClass Extra classes.
	 * @return string
	 */
	private static function shell( string $inner, string $extraClass = '' ): string {
		$theme = (string) ISM_Helpers::setting( 'frontend_theme', 'auto' );

		$html  = '<div class="ismd-app ismd-theme-' . esc_attr( $theme ) . ' ' . esc_attr( $extraClass ) . '" data-ismd-theme="' . esc_attr( $theme ) . '">';
		$html .= '<div class="ismd-topbar"><span class="ismd-brand">ISM<span>Dashboard</span></span><div class="ismd-topbar-right"><span class="ismd-market-status" data-ismd-market-status></span><button type="button" class="ismd-theme-toggle" data-ismd-theme-toggle aria-label="' . esc_attr__( 'Toggle light/dark theme', 'indian-stock-market-live-dashboard' ) . '"><span class="ismd-theme-icon">◐</span></button></div></div>';
		$html .= $inner;
		$html .= '</div>';

		return $html;
	}

	/**
	 * [ism_market_dashboard]
	 *
	 * @return string
	 */
	public static function market_dashboard(): string {
		self::enqueue();

		$inner  = '<section class="ismd-card ismd-hero" data-ismd="status">';
		$inner .= '<div class="ismd-status-grid"><div><h2>' . esc_html__( 'Indian Stock Market', 'indian-stock-market-live-dashboard' ) . '</h2><p class="ismd-muted" data-ismd-market-label>—</p></div>';
		$inner .= '<div class="ismd-status-meta"><div><span>' . esc_html__( 'IST time', 'indian-stock-market-live-dashboard' ) . '</span><strong data-ismd-ist-time>—</strong></div><div><span>' . esc_html__( 'Last update', 'indian-stock-market-live-dashboard' ) . '</span><strong data-ismd-last-update>—</strong></div><div><span>' . esc_html__( 'Data', 'indian-stock-market-live-dashboard' ) . '</span><strong data-ismd-data-badge>—</strong></div></div></div>';
		$inner .= '</section>';
		$inner .= '<div data-ismd="indices" data-ismd-limit="12" class="ismd-section"></div>';
		$inner .= '<div class="ismd-section ismd-tabs" data-ismd-tabs>' .
			'<div class="ismd-tab-buttons" role="tablist">' .
				'<button type="button" class="ismd-tab ismd-active" data-ismd-tab="gainers" role="tab">' . esc_html__( 'Top Gainers', 'indian-stock-market-live-dashboard' ) . '</button>' .
				'<button type="button" class="ismd-tab" data-ismd-tab="losers" role="tab">' . esc_html__( 'Top Losers', 'indian-stock-market-live-dashboard' ) . '</button>' .
				'<button type="button" class="ismd-tab" data-ismd-tab="active" role="tab">' . esc_html__( 'Most Active', 'indian-stock-market-live-dashboard' ) . '</button>' .
			'</div>' .
			'<div class="ismd-tab-panel" data-ismd-tab-panel></div>' .
		'</div>';
		$inner .= self::search_html();

		return self::shell( $inner );
	}

	/**
	 * [ism_market_indices limit="12"]
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	public static function market_indices( array $atts = array() ): string {
		self::enqueue();

		$atts = shortcode_atts(
			array(
				'limit' => 12,
				'style' => 'grid',
			),
			$atts,
			'ism_market_indices'
		);

		$html = '<div data-ismd="indices" data-ismd-limit="' . esc_attr( (string) (int) $atts['limit'] ) . '" data-ismd-style="' . esc_attr( (string) $atts['style'] ) . '" class="ismd-section"></div>';

		return self::shell( $html );
	}

	/**
	 * Shared movers shortcode body.
	 *
	 * @param string $type  gainers|losers|active.
	 * @param array  $atts  Atts.
	 * @return string
	 */
	private static function movers_html( string $type, array $atts ): string {
		self::enqueue();

		$atts = shortcode_atts(
			array(
				'limit'  => 10,
				'period' => 'today',
				'title'  => '',
			),
			$atts,
			'ism_top_' . $type
		);

		$titles = array(
			'gainers' => __( 'Top Gainers', 'indian-stock-market-live-dashboard' ),
			'losers'  => __( 'Top Losers', 'indian-stock-market-live-dashboard' ),
			'active'  => __( 'Most Active Stocks', 'indian-stock-market-live-dashboard' ),
		);

		$title = '' !== (string) $atts['title'] ? (string) $atts['title'] : $titles[ $type ];

		$periods = array(
			'today' => __( 'Today', 'indian-stock-market-live-dashboard' ),
			'week'  => __( 'This Week', 'indian-stock-market-live-dashboard' ),
			'month' => __( 'This Month', 'indian-stock-market-live-dashboard' ),
		);

		$html = '<section class="ismd-card ismd-section" data-ismd="movers" data-ismd-type="' . esc_attr( $type ) . '" data-ismd-limit="' . esc_attr( (string) (int) $atts['limit'] ) . '">';
		$html .= '<header class="ismd-card-head"><h3>' . esc_html( $title ) . '</h3><div class="ismd-period-switch" data-ismd-period-switch>';
		foreach ( $periods as $key => $label ) {
			$html .= '<button type="button" class="ismd-chip' . ( $key === (string) $atts['period'] ? ' ismd-active' : '' ) . '" data-ismd-period="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</button>';
		}
		$html .= '</div></header><div class="ismd-table-wrap" data-ismd-movers-table></div></section>';

		return $html;
	}

	/**
	 * [ism_top_gainers limit="10" period="today"]
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	public static function top_gainers( array $atts = array() ): string {
		return self::shell( self::movers_html( 'gainers', $atts ) );
	}

	/**
	 * [ism_top_losers limit="10" period="today"]
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	public static function top_losers( array $atts = array() ): string {
		return self::shell( self::movers_html( 'losers', $atts ) );
	}

	/**
	 * [ism_most_active limit="10" period="today"]
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	public static function most_active( array $atts = array() ): string {
		return self::shell( self::movers_html( 'active', $atts ) );
	}

	/**
	 * Search box markup.
	 *
	 * @return string
	 */
	private static function search_html(): string {
		return '<section class="ismd-card ismd-section ismd-search-card"><h3>' . esc_html__( 'Search Stocks', 'indian-stock-market-live-dashboard' ) . '</h3>' .
			'<div class="ismd-search" data-ismd-search><input type="search" class="ismd-input" data-ismd-search-input placeholder="' . esc_attr__( 'Search NSE/BSE companies…', 'indian-stock-market-live-dashboard' ) . '" aria-label="' . esc_attr__( 'Search stocks', 'indian-stock-market-live-dashboard' ) . '" /><div class="ismd-search-results" data-ismd-search-results hidden></div></div></section>';
	}

	/**
	 * [ism_stock_screener]
	 *
	 * @return string
	 */
	public static function screener(): string {
		self::enqueue();

		$html = '<section class="ismd-card ismd-section" data-ismd="screener">';
		$html .= '<header class="ismd-card-head"><h3>' . esc_html__( 'Stock Screener', 'indian-stock-market-live-dashboard' ) . '</h3><div class="ismd-strategy-chips" data-ismd-strategies></div></header>';
		$html .= '<form class="ismd-screener-form" data-ismd-screener-form>';
		$html .= '<div class="ismd-form-grid">';

		$fields = array(
			'sector'   => array( 'label' => __( 'Sector', 'indian-stock-market-live-dashboard' ), 'type' => 'select', 'options' => array( '' => __( 'All sectors', 'indian-stock-market-live-dashboard' ) ) ),
			'price_min'   => array( 'label' => __( 'Price ≥', 'indian-stock-market-live-dashboard' ), 'type' => 'number', 'step' => '0.01' ),
			'price_max'   => array( 'label' => __( 'Price ≤', 'indian-stock-market-live-dashboard' ), 'type' => 'number', 'step' => '0.01' ),
			'mcap_min'    => array( 'label' => __( 'Market Cap ≥ (₹ Cr)', 'indian-stock-market-live-dashboard' ), 'type' => 'number', 'step' => '1' ),
			'mcap_max'    => array( 'label' => __( 'Market Cap ≤ (₹ Cr)', 'indian-stock-market-live-dashboard' ), 'type' => 'number', 'step' => '1' ),
			'pe_min'      => array( 'label' => __( 'P/E ≥', 'indian-stock-market-live-dashboard' ), 'type' => 'number', 'step' => '0.1' ),
			'pe_max'      => array( 'label' => __( 'P/E ≤', 'indian-stock-market-live-dashboard' ), 'type' => 'number', 'step' => '0.1' ),
			'pb_max'      => array( 'label' => __( 'P/B ≤', 'indian-stock-market-live-dashboard' ), 'type' => 'number', 'step' => '0.1' ),
			'eps_min'     => array( 'label' => __( 'EPS ≥', 'indian-stock-market-live-dashboard' ), 'type' => 'number', 'step' => '0.1' ),
			'div_min'     => array( 'label' => __( 'Dividend Yield ≥ %', 'indian-stock-market-live-dashboard' ), 'type' => 'number', 'step' => '0.01' ),
			'vol_min'     => array( 'label' => __( 'Volume ≥', 'indian-stock-market-live-dashboard' ), 'type' => 'number', 'step' => '1' ),
		);

		foreach ( $fields as $name => $field ) {
			$html .= '<label class="ismd-field"><span>' . esc_html( $field['label'] ) . '</span>';
			if ( 'select' === $field['type'] ) {
				$html .= '<select class="ismd-input" name="' . esc_attr( $name ) . '" data-ismd-sector-select>';
				foreach ( $field['options'] as $value => $label ) {
					$html .= '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
				}
				$html .= '</select>';
			} else {
				$html .= '<input class="ismd-input" type="number" step="' . esc_attr( $field['step'] ) . '" name="' . esc_attr( $name ) . '" />';
			}
			$html .= '</label>';
		}

		$html .= '</div><div class="ismd-form-actions">';
		$html .= '<button type="submit" class="ismd-btn ismd-btn-primary">' . esc_html__( 'Apply Filters', 'indian-stock-market-live-dashboard' ) . '</button>';
		$html .= '<button type="button" class="ismd-btn" data-ismd-screener-reset>' . esc_html__( 'Reset', 'indian-stock-market-live-dashboard' ) . '</button>';
		$html .= '<button type="button" class="ismd-btn" data-ismd-save-screen>' . esc_html__( 'Save Screen', 'indian-stock-market-live-dashboard' ) . '</button>';
		$html .= '<select class="ismd-input ismd-saved-screens" data-ismd-saved-screens><option value="">' . esc_html__( 'Saved screens…', 'indian-stock-market-live-dashboard' ) . '</option></select>';
		$html .= '</div></form>';
		$html .= '<div class="ismd-table-wrap" data-ismd-screener-table></div>';
		$html .= '<div class="ismd-pagination" data-ismd-screener-pagination></div>';
		$html .= '</section>';

		return self::shell( $html );
	}

	/**
	 * Resolve the symbol from the shortcode att or the URL.
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	private static function resolve_symbol( array $atts ): string {
		$atts = shortcode_atts( array( 'symbol' => '' ), $atts, 'ism_stock_chart' );
		$symbol = ISM_Helpers::clean_symbol( (string) $atts['symbol'] );

		if ( '' === $symbol ) {
			$symbol = ISM_Helpers::current_symbol();
		}

		return $symbol;
	}

	/**
	 * [ism_stock_chart symbol="RELIANCE"]
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	public static function stock_chart( array $atts = array() ): string {
		self::enqueue();

		$symbol = self::resolve_symbol( $atts );

		if ( '' === $symbol ) {
			return '<div class="ismd-app"><div class="ismd-card ismd-notice">' . esc_html__( 'Provide a symbol: [ism_stock_chart symbol="RELIANCE"]', 'indian-stock-market-live-dashboard' ) . '</div></div>';
		}

		$html = '<section class="ismd-card ismd-section" data-ismd="chart" data-ismd-symbol="' . esc_attr( $symbol ) . '">';
		$html .= '<div class="ismd-chart-controls">';
		$html .= '<div class="ismd-control-group" data-ismd-range-group>';
		foreach ( array( '1D', '5D', '1M', '3M', '6M', '1Y', '3Y', '5Y', 'MAX' ) as $i => $range ) {
			$html .= '<button type="button" class="ismd-chip' . ( 5 === $i ? ' ismd-active' : '' ) . '" data-ismd-range="' . esc_attr( $range ) . '">' . esc_html( $range ) . '</button>';
		}
		$html .= '</div><div class="ismd-control-group">';
		$html .= '<select class="ismd-input ismd-input-sm" data-ismd-interval>';
		foreach ( array( '1m' => '1 min', '5m' => '5 min', '15m' => '15 min', '30m' => '30 min', '1h' => '1 hour', '1d' => '1 day', '1w' => '1 week', '1M' => '1 month' ) as $iv => $label ) {
			$html .= '<option value="' . esc_attr( $iv ) . '">' . esc_html( $label ) . '</option>';
		}
		$html .= '</select>';
		$html .= '<select class="ismd-input ismd-input-sm" data-ismd-chart-type>';
		foreach ( array( 'candles' => __( 'Candlestick', 'indian-stock-market-live-dashboard' ), 'line' => __( 'Line', 'indian-stock-market-live-dashboard' ), 'area' => __( 'Area', 'indian-stock-market-live-dashboard' ), 'bars' => __( 'OHLC Bars', 'indian-stock-market-live-dashboard' ) ) as $ct => $label ) {
			$html .= '<option value="' . esc_attr( $ct ) . '">' . esc_html( $label ) . '</option>';
		}
		$html .= '</select></div></div>';
		$html .= '<div class="ismd-indicator-toggles">';
		foreach ( array( 'sma' => 'SMA 20/50', 'ema' => 'EMA 20', 'bb' => 'Bollinger', 'vwap' => 'VWAP', 'rsi' => 'RSI', 'macd' => 'MACD', 'stoch' => 'Stochastic', 'volume' => 'Volume' ) as $ind => $label ) {
			$html .= '<label class="ismd-ind-toggle"><input type="checkbox" data-ismd-indicator="' . esc_attr( $ind ) . '" checked="' . checked( in_array( $ind, array( 'sma', 'volume', 'rsi' ), true ), true, false ) . '" /> ' . esc_html( $label ) . '</label>';
		}
		$html .= '</div>';
		$html .= '<div class="ismd-chart-main" data-ismd-chart-main></div>';
		$html .= '<div class="ismd-chart-sub" data-ismd-chart-rsi hidden></div>';
		$html .= '<div class="ismd-chart-sub" data-ismd-chart-macd hidden></div>';
		$html .= '<div class="ismd-chart-sub" data-ismd-chart-stoch hidden></div>';
		$html .= '<p class="ismd-attr" data-ismd-chart-attr></p>';
		$html .= '</section>';

		return self::shell( $html );
	}

	/**
	 * [ism_stock_details symbol="TCS"]
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	public static function stock_details( array $atts = array() ): string {
		self::enqueue();

		$symbol = self::resolve_symbol( $atts );

		if ( '' === $symbol ) {
			return '<div class="ismd-app"><div class="ismd-card ismd-notice">' . esc_html__( 'Provide a symbol: [ism_stock_details symbol="TCS"] or open the stock page.', 'indian-stock-market-live-dashboard' ) . '</div></div>';
		}

		$html = '<div data-ismd="stock-page" data-ismd-symbol="' . esc_attr( $symbol ) . '">';

		// Quote header (hydrated).
		$html .= '<section class="ismd-card ismd-stock-head" data-ismd="stock-head"></section>';

		// Key statistics.
		$html .= '<section class="ismd-card ismd-section" data-ismd="stock-stats"><h3>' . esc_html__( 'Key Statistics', 'indian-stock-market-live-dashboard' ) . '</h3><div class="ismd-stats-grid" data-ismd-stats-grid></div></section>';

		// Chart.
		$html .= self::stock_chart( array( 'symbol' => $symbol ) );

		// Research signal.
		$html .= '<section class="ismd-card ismd-section" data-ismd="stock-signal"><h3>' . esc_html__( 'Research Signal', 'indian-stock-market-live-dashboard' ) . '</h3><div data-ismd-signal-body></div></section>';

		// Fundamentals.
		$html .= '<section class="ismd-card ismd-section" data-ismd="stock-fundamentals"><h3>' . esc_html__( 'Fundamentals', 'indian-stock-market-live-dashboard' ) . '</h3><div data-ismd-fundamentals-body></div></section>';

		// News.
		$html .= '<section class="ismd-card ismd-section" data-ismd="stock-news"><h3>' . esc_html__( 'Company News & Announcements', 'indian-stock-market-live-dashboard' ) . '</h3><div data-ismd-news-body></div></section>';

		$html .= '</div>';

		return self::shell( $html );
	}

	/**
	 * [ism_market_news category="all" limit="15"]
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	public static function market_news( array $atts = array() ): string {
		self::enqueue();

		$atts = shortcode_atts(
			array(
				'category' => 'all',
				'limit'    => 15,
			),
			$atts,
			'ism_market_news'
		);

		$html = '<section class="ismd-card ismd-section" data-ismd="news" data-ismd-category="' . esc_attr( (string) $atts['category'] ) . '" data-ismd-limit="' . esc_attr( (string) (int) $atts['limit'] ) . '">';
		$html .= '<header class="ismd-card-head"><h3>' . esc_html__( 'Market News & Announcements', 'indian-stock-market-live-dashboard' ) . '</h3><div class="ismd-news-cats" data-ismd-news-cats></div></header>';
		$html .= '<div class="ismd-news-list" data-ismd-news-list></div></section>';

		return self::shell( $html );
	}

	/**
	 * [ism_stock_comparison symbols="RELIANCE,TCS,INFY"]
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	public static function stock_comparison( array $atts = array() ): string {
		self::enqueue();

		$atts    = shortcode_atts( array( 'symbols' => '' ), $atts, 'ism_stock_comparison' );
		$symbols = array_values( array_filter( array_map( array( ISM_Helpers::class, 'clean_symbol' ), explode( ',', (string) $atts['symbols'] ) ) ) );

		$html = '<section class="ismd-card ismd-section" data-ismd="compare" data-ismd-initial="' . esc_attr( implode( ',', $symbols ) ) . '">';
		$html .= '<h3>' . esc_html__( 'Compare Stocks', 'indian-stock-market-live-dashboard' ) . '</h3>';
		$html .= '<div class="ismd-compare-picker" data-ismd-compare-picker><input type="search" class="ismd-input" data-ismd-compare-input placeholder="' . esc_attr__( 'Add a stock (2–5 total)…', 'indian-stock-market-live-dashboard' ) . '" /><div class="ismd-compare-chips" data-ismd-compare-chips></div></div>';
		$html .= '<div class="ismd-table-wrap" data-ismd-compare-table></div>';
		$html .= '<div class="ismd-compare-chart" data-ismd-compare-chart></div>';
		$html .= '<p class="ismd-attr" data-ismd-compare-attr></p>';
		$html .= '</section>';

		return self::shell( $html );
	}

	/**
	 * [ism_user_watchlist]
	 *
	 * @return string
	 */
	public static function user_watchlist(): string {
		self::enqueue();

		$html = '<section class="ismd-card ismd-section" data-ismd="watchlist">';
		$html .= '<header class="ismd-card-head"><h3>' . esc_html__( 'My Watchlist', 'indian-stock-market-live-dashboard' ) . '</h3>';
		$html .= '<div class="ismd-watchlist-summary" data-ismd-watchlist-summary></div></header>';
		$html .= '<div class="ismd-watchlist-search"><input type="search" class="ismd-input" data-ismd-watchlist-add placeholder="' . esc_attr__( 'Add a stock to your watchlist…', 'indian-stock-market-live-dashboard' ) . '" /></div>';
		$html .= '<div class="ismd-table-wrap" data-ismd-watchlist-table></div>';
		$html .= '<h4>' . esc_html__( 'Price Alerts', 'indian-stock-market-live-dashboard' ) . '</h4>';
		$html .= '<form class="ismd-alert-form" data-ismd-alert-form><select class="ismd-input ismd-input-sm" data-ismd-alert-type>';
		$html .= '<option value="price_above">' . esc_html__( 'Price above ₹', 'indian-stock-market-live-dashboard' ) . '</option>';
		$html .= '<option value="price_below">' . esc_html__( 'Price below ₹', 'indian-stock-market-live-dashboard' ) . '</option>';
		$html .= '<option value="pct_up">' . esc_html__( 'Day gain ≥ %', 'indian-stock-market-live-dashboard' ) . '</option>';
		$html .= '<option value="pct_down">' . esc_html__( 'Day loss ≥ %', 'indian-stock-market-live-dashboard' ) . '</option>';
		$html .= '</select><input class="ismd-input ismd-input-sm" type="number" step="0.01" data-ismd-alert-value placeholder="100" />';
		$html .= '<select class="ismd-input ismd-input-sm" data-ismd-alert-symbol></select>';
		$html .= '<button type="submit" class="ismd-btn ismd-btn-primary">' . esc_html__( 'Create Alert', 'indian-stock-market-live-dashboard' ) . '</button></form>';
		$html .= '<div class="ismd-alerts-list" data-ismd-alerts-list></div>';
		$html .= '<p class="ismd-muted" data-ismd-watchlist-login-note hidden>' . esc_html__( 'Please log in to use watchlists and alerts.', 'indian-stock-market-live-dashboard' ) . '</p>';
		$html .= '</section>';

		return self::shell( $html );
	}
}
