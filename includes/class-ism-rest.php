<?php
/**
 * REST API (namespace ism/v1) powering all frontend components.
 *
 * Read endpoints are public with per-IP rate limiting; user endpoints
 * require a logged-in session with a valid wp_rest nonce.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * REST routes.
 */
final class ISM_REST {

	public const NS = 'ism/v1';

	/**
	 * Register routes.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Route definitions.
	 */
	public static function routes(): void {
		register_rest_route(
			self::NS,
			'/market/overview',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'market_overview' ),
				'permission_callback' => array( self::class, 'public_perm' ),
				'args'                => array(
					'refresh' => array( 'type' => 'boolean', 'default' => false ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/movers',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'movers' ),
				'permission_callback' => array( self::class, 'public_perm' ),
				'args'                => array(
					'type'   => array( 'type' => 'string', 'enum' => array( 'gainers', 'losers', 'active' ), 'default' => 'gainers' ),
					'period' => array( 'type' => 'string', 'enum' => array( 'today', 'week', 'month' ), 'default' => 'today' ),
					'limit'  => array( 'type' => 'integer', 'default' => 10 ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/stock/(?P<symbol>[A-Za-z0-9\-&\. ]+)/quote',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'stock_quote' ),
				'permission_callback' => array( self::class, 'public_perm' ),
			)
		);

		register_rest_route(
			self::NS,
			'/stock/(?P<symbol>[A-Za-z0-9\-&\. ]+)/history',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'stock_history' ),
				'permission_callback' => array( self::class, 'public_perm' ),
				'args'                => array(
					'interval' => array( 'type' => 'string', 'default' => '1d' ),
					'range'    => array( 'type' => 'string', 'default' => '3M' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/stock/(?P<symbol>[A-Za-z0-9\-&\. ]+)/indicators',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'stock_indicators' ),
				'permission_callback' => array( self::class, 'public_perm' ),
				'args'                => array(
					'interval' => array( 'type' => 'string', 'default' => '1d' ),
					'range'    => array( 'type' => 'string', 'default' => '1Y' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/stock/(?P<symbol>[A-Za-z0-9\-&\. ]+)/signal',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'stock_signal' ),
				'permission_callback' => array( self::class, 'public_perm' ),
				'args'                => array(
					'refresh' => array( 'type' => 'boolean', 'default' => false ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/stock/(?P<symbol>[A-Za-z0-9\-&\. ]+)/fundamentals',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'stock_fundamentals' ),
				'permission_callback' => array( self::class, 'public_perm' ),
			)
		);

		register_rest_route(
			self::NS,
			'/stock/(?P<symbol>[A-Za-z0-9\-&\. ]+)/news',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'stock_news' ),
				'permission_callback' => array( self::class, 'public_perm' ),
			)
		);

		register_rest_route(
			self::NS,
			'/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'search' ),
				'permission_callback' => array( self::class, 'public_perm' ),
				'args'                => array( 'q' => array( 'type' => 'string', 'required' => true ) ),
			)
		);

		register_rest_route(
			self::NS,
			'/screener',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'screener' ),
				'permission_callback' => array( self::class, 'public_perm' ),
			)
		);

		register_rest_route(
			self::NS,
			'/screener/strategies',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'screener_strategies' ),
				'permission_callback' => array( self::class, 'public_perm' ),
			)
		);

		register_rest_route(
			self::NS,
			'/compare',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'compare' ),
				'permission_callback' => array( self::class, 'public_perm' ),
				'args'                => array(
					'symbols' => array( 'type' => 'string', 'required' => true ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/news',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'news' ),
				'permission_callback' => array( self::class, 'public_perm' ),
				'args'                => array(
					'symbol'   => array( 'type' => 'string', 'default' => '' ),
					'category' => array( 'type' => 'string', 'default' => 'all' ),
					'limit'    => array( 'type' => 'integer', 'default' => 15 ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/watchlist',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'watchlist_get' ),
					'permission_callback' => array( self::class, 'user_perm' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'watchlist_set' ),
					'permission_callback' => array( self::class, 'user_perm' ),
					'args'                => array(
						'symbols' => array( 'type' => 'array', 'required' => true ),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/alerts',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'alerts_get' ),
					'permission_callback' => array( self::class, 'user_perm' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'alert_add' ),
					'permission_callback' => array( self::class, 'user_perm' ),
					'args'                => array(
						'symbol' => array( 'type' => 'string', 'required' => true ),
						'type'   => array( 'type' => 'string', 'required' => true ),
						'value'  => array( 'type' => 'number', 'required' => true ),
					),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( self::class, 'alert_delete' ),
					'permission_callback' => array( self::class, 'user_perm' ),
					'args'                => array( 'id' => array( 'type' => 'integer', 'required' => true ) ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'status' ),
				'permission_callback' => array( self::class, 'public_perm' ),
			)
		);

		register_rest_route(
			self::NS,
			'/admin/test-provider',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'test_provider' ),
				'permission_callback' => array( self::class, 'admin_perm' ),
				'args'                => array( 'provider' => array( 'type' => 'string', 'required' => true ) ),
			)
		);

		register_rest_route(
			self::NS,
			'/admin/sync',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'admin_sync' ),
				'permission_callback' => array( self::class, 'admin_perm' ),
				'args'                => array( 'job' => array( 'type' => 'string', 'required' => true ) ),
			)
		);
	}

	/**
	 * Public permission with rate limiting.
	 *
	 * @return bool|WP_Error
	 */
	public static function public_perm() {
		$limit = (int) ISM_Helpers::setting( 'http_rate_limit', 60 );
		if ( ! ISM_Helpers::rate_ok( 'rest', max( 10, $limit ) ) ) {
			return new WP_Error( 'ismd_rate_limited', __( 'Too many requests. Please slow down.', 'indian-stock-market-live-dashboard' ), array( 'status' => 429 ) );
		}
		return true;
	}

	/**
	 * Logged-in users only (REST nonce validated automatically).
	 *
	 * @return bool
	 */
	public static function user_perm(): bool {
		return is_user_logged_in();
	}

	/**
	 * Admins only.
	 *
	 * @return bool
	 */
	public static function admin_perm(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Market overview: all indices + status.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function market_overview( WP_REST_Request $req ): WP_REST_Response {
		$refresh = (bool) $req->get_param( 'refresh' );
		$data    = ISM_Provider_Registry::indices( $refresh );

		return rest_ensure_response( $data );
	}

	/**
	 * Movers: gainers / losers / most active, today + week + month.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function movers( WP_REST_Request $req ): WP_REST_Response {
		$type   = (string) $req->get_param( 'type' );
		$period = (string) $req->get_param( 'period' );
		$limit  = min( 50, max( 1, (int) $req->get_param( 'limit' ) ) );

		$stocks = ISM_Repository::stocks(
			array(
				'is_index' => 0,
				'limit'    => 500,
			)
		);

		if ( 'week' === $period || 'month' === $period ) {
			// Performance-based ranking from stored daily history.
			$bars   = 'week' === $period ? 5 : 21;
			$scored = array();

			foreach ( $stocks as $stock ) {
				$history = ISM_Provider_Registry::history( (string) $stock['symbol'], '1d', '1M' );
				$closes  = array_map( static fn ( array $c ): float => (float) $c['close'], $history['candles'] ?? array() );
				$perf    = ISM_Indicators::perf( $closes, $bars );

				if ( null !== $perf ) {
					$stock['period_change_pct'] = $perf;
					$scored[] = $stock;
				}
			}

			$stocks = $scored;
			$key    = 'period_change_pct';
		} else {
			$key = 'change_pct';
		}

		if ( 'gainers' === $type ) {
			usort( $stocks, static fn ( array $a, array $b ): int => ( (float) ( $b[ $key ] ?? 0 ) ) <=> ( (float) ( $a[ $key ] ?? 0 ) ) );
		} elseif ( 'losers' === $type ) {
			usort( $stocks, static fn ( array $a, array $b ): int => ( (float) ( $a[ $key ] ?? 0 ) ) <=> ( (float) ( $b[ $key ] ?? 0 ) ) );
		} else {
			usort( $stocks, static fn ( array $a, array $b ): int => ( (int) ( $b['volume'] ?? 0 ) ) <=> ( (int) ( $a['volume'] ?? 0 ) ) );
		}

		$rows = ISM_Repository::get_quotes( array_column( array_slice( $stocks, 0, $limit ), 'symbol' ) );
		$source = (string) ( $rows[0]['source'] ?? ( $stocks[0]['source'] ?? '' ) );
		$isDemo = 'demo' === $source;
		$active = ISM_Provider_Registry::get( '' !== $source ? $source : (string) ISM_Helpers::setting( 'active_provider', 'demo' ) );

		return rest_ensure_response(
			array(
				'type'        => $type,
				'period'      => $period,
				'stocks'      => array_slice( $stocks, 0, $limit ),
				'is_demo'     => $isDemo,
				'attribution' => $active ? $active->attribution() : '',
				'market'      => ISM_Helpers::market_status(),
			)
		);
	}

	/**
	 * Single stock quote.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function stock_quote( WP_REST_Request $req ): WP_REST_Response {
		$symbol = ISM_Helpers::clean_symbol( (string) $req->get_param( 'symbol' ) );
		$data   = ISM_Provider_Registry::quotes( array( $symbol ), (bool) $req->get_param( 'refresh' ) );

		if ( empty( $data['quotes'] ) ) {
			return new WP_REST_Response(
				array(
					'error'   => 'no_data',
					'message' => __( 'No quote data is available for this symbol from the configured provider yet. Data appears once a sync has run.', 'indian-stock-market-live-dashboard' ),
					'market'  => ISM_Helpers::market_status(),
				),
				200
			);
		}

		return rest_ensure_response( $data );
	}

	/**
	 * OHLCV history + computed indicator series for charts.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function stock_history( WP_REST_Request $req ): WP_REST_Response {
		$symbol   = ISM_Helpers::clean_symbol( (string) $req->get_param( 'symbol' ) );
		$interval = (string) $req->get_param( 'interval' );
		$range    = (string) $req->get_param( 'range' );

		$data = ISM_Provider_Registry::history( $symbol, $interval, $range );

		return rest_ensure_response( $data );
	}

	/**
	 * Indicator series for the chart page.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function stock_indicators( WP_REST_Request $req ): WP_REST_Response {
		$symbol   = ISM_Helpers::clean_symbol( (string) $req->get_param( 'symbol' ) );
		$interval = (string) $req->get_param( 'interval' );
		$range    = (string) $req->get_param( 'range' );

		$history = ISM_Provider_Registry::history( $symbol, $interval, $range );
		$candles = $history['candles'] ?? array();

		if ( count( $candles ) < 5 ) {
			return rest_ensure_response( array( 'candles' => array(), 'series' => new stdClass() ) );
		}

		$closes = array_map( static fn ( array $c ): float => (float) $c['close'], $candles );

		$sma20 = ISM_Indicators::sma( $closes, 20 );
		$sma50 = ISM_Indicators::sma( $closes, 50 );
		$ema20 = ISM_Indicators::ema( $closes, 20 );
		$rsi14 = ISM_Indicators::rsi( $closes, 14 );
		$macd  = ISM_Indicators::macd( $closes );
		$bb    = ISM_Indicators::bollinger( $closes );
		$vwap  = ISM_Indicators::vwap( $candles );
		$stoch = ISM_Indicators::stochastic( $candles );

		$pack = static function ( array $series ) use ( $candles ): array {
			$out = array();
			foreach ( $series as $i => $v ) {
				if ( null !== $v && isset( $candles[ $i ] ) ) {
					$out[] = array( 'ts' => (int) $candles[ $i ]['ts'], 'v' => (float) $v );
				}
			}
			return $out;
		};

		return rest_ensure_response(
			array(
				'candles' => $candles,
				'series'  => array(
					'sma20' => $pack( $sma20 ),
					'sma50' => $pack( $sma50 ),
					'ema20' => $pack( $ema20 ),
					'rsi14' => $pack( $rsi14 ),
					'macd'  => $pack( $macd['macd'] ),
					'macd_signal' => $pack( $macd['signal'] ),
					'macd_hist'   => $pack( $macd['hist'] ),
					'bb_upper'    => $pack( $bb['upper'] ),
					'bb_middle'   => $pack( $bb['middle'] ),
					'bb_lower'    => $pack( $bb['lower'] ),
					'vwap'        => $pack( $vwap ),
					'stoch_k'     => $pack( $stoch['k'] ),
					'stoch_d'     => $pack( $stoch['d'] ),
				),
				'source'  => $history['source'] ?? '',
				'attribution' => $history['attribution'] ?? '',
			)
		);
	}

	/**
	 * Research signal.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function stock_signal( WP_REST_Request $req ): WP_REST_Response {
		$symbol = ISM_Helpers::clean_symbol( (string) $req->get_param( 'symbol' ) );
		$signal = ISM_Signals::for_symbol( $symbol, (bool) $req->get_param( 'refresh' ) );

		if ( ! $signal ) {
			return new WP_REST_Response(
				array(
					'error'   => 'insufficient_data',
					'message' => __( 'A research signal requires at least ~3 months of daily price data for this symbol. No signal is shown rather than an unreliable one.', 'indian-stock-market-live-dashboard' ),
					'methodology' => ISM_Signals::methodology(),
					'disclaimer'  => ISM_Signals::disclaimer(),
				),
				200
			);
		}

		return rest_ensure_response( $signal );
	}

	/**
	 * Fundamentals.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function stock_fundamentals( WP_REST_Request $req ): WP_REST_Response {
		$symbol = ISM_Helpers::clean_symbol( (string) $req->get_param( 'symbol' ) );
		$data   = ISM_Provider_Registry::fundamentals( $symbol );

		if ( ! $data ) {
			return rest_ensure_response(
				array(
					'available' => false,
					'message'   => __( 'Fundamental data is not available from the configured provider for this symbol. Configure a provider with fundamentals coverage to populate quarterly/annual results.', 'indian-stock-market-live-dashboard' ),
				)
			);
		}

		return rest_ensure_response(
			array(
				'available' => true,
				'data'      => $data,
			)
		);
	}

	/**
	 * Company news.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function stock_news( WP_REST_Request $req ): WP_REST_Response {
		$symbol = ISM_Helpers::clean_symbol( (string) $req->get_param( 'symbol' ) );

		return rest_ensure_response(
			array(
				'items' => ISM_Provider_Registry::news( $symbol ),
			)
		);
	}

	/**
	 * Symbol search.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function search( WP_REST_Request $req ): WP_REST_Response {
		return rest_ensure_response(
			array(
				'results' => ISM_Provider_Registry::search( (string) $req->get_param( 'q' ) ),
			)
		);
	}

	/**
	 * Screener with metric filters applied in PHP over the quote join.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function screener( WP_REST_Request $req ): WP_REST_Response {
		$params = $req->get_params();

		$args = array(
			'is_index' => 0,
			'limit'    => 500,
			'sector'   => sanitize_text_field( (string) ( $params['sector'] ?? '' ) ),
			'search'   => sanitize_text_field( (string) ( $params['q'] ?? '' ) ),
			'exchange' => sanitize_text_field( (string) ( $params['exchange'] ?? '' ) ),
		);

		if ( ! empty( $params['strategy'] ) ) {
			$args = array_merge( $args, self::strategy_args( (string) $params['strategy'] ) );
		}

		$rows = ISM_Repository::stocks( $args );

		$filters = array(
			'price_min'     => 'price',
			'price_max'     => 'price',
			'mcap_min'      => 'market_cap',
			'mcap_max'      => 'market_cap',
			'pe_min'        => 'pe',
			'pe_max'        => 'pe',
			'pb_min'        => 'pb',
			'pb_max'        => 'pb',
			'eps_min'       => 'eps',
			'div_min'       => 'div_yield',
			'div_max'       => 'div_yield',
		);

		$out = array();

		foreach ( $rows as $row ) {
			$ok = true;

			foreach ( $filters as $param => $field ) {
				$val = $params[ $param ] ?? null;
				if ( null === $val || '' === $val ) {
					continue;
				}

				$val  = (float) $val;
				$data = isset( $row[ $field ] ) ? (float) $row[ $field ] : 0.0;

				if ( $data <= 0 ) {
					$ok = false; // Metric unavailable — do not pass the stock through silently.
					break;
				}

				if ( str_ends_with( $param, '_min' ) && $data < $val ) {
					$ok = false;
					break;
				}
				if ( str_ends_with( $param, '_max' ) && $data > $val ) {
					$ok = false;
					break;
				}
			}

			// Volume filter.
			if ( $ok && ! empty( $params['vol_min'] ) ) {
				$ok = (int) $row['volume'] >= (int) $params['vol_min'];
			}

			if ( $ok ) {
				$out[] = $row;
			}
		}

		// Breakout strategy: keep only stocks within 5% of their 52-week high.
		if ( 'breakout' === (string) ( $params['strategy'] ?? '' ) ) {
			$out = array_values(
				array_filter(
					$out,
					static function ( array $row ): bool {
						$high = (float) ( $row['week52_high'] ?? 0 );
						return $high > 0 && (float) $row['price'] >= 0.95 * $high;
					}
				)
			);
		}

		$order_by = sanitize_key( (string) ( $params['order_by'] ?? 'market_cap' ) );
		$order    = 'asc' === strtolower( (string) ( $params['order'] ?? 'desc' ) ) ? 1 : -1;

		usort(
			$out,
			static function ( array $a, array $b ) use ( $order_by, $order ): int {
				$av = (float) ( $a[ $order_by ] ?? 0 );
				$bv = (float) ( $b[ $order_by ] ?? 0 );
				return ( $av <=> $bv ) * $order;
			}
		);

		$page     = max( 1, (int) ( $params['page'] ?? 1 ) );
		$pageSize = (int) ISM_Helpers::setting( 'screener_page_size', 25 );
		$total    = count( $out );

		return rest_ensure_response(
			array(
				'rows'       => array_slice( $out, ( $page - 1 ) * $pageSize, $pageSize ),
				'total'      => $total,
				'page'       => $page,
				'page_size'  => $pageSize,
				'sectors'    => ISM_Repository::sectors(),
				'strategies' => self::strategies(),
			)
		);
	}

	/**
	 * Predefined strategies exposed to the UI.
	 *
	 * @return array
	 */
	public static function strategies(): array {
		return array(
			'fundamentally_strong' => __( 'Fundamentally Strong Stocks', 'indian-stock-market-live-dashboard' ),
			'undervalued'          => __( 'Undervalued Stocks', 'indian-stock-market-live-dashboard' ),
			'high_dividend'        => __( 'High Dividend Stocks', 'indian-stock-market-live-dashboard' ),
			'momentum'             => __( 'Momentum Stocks', 'indian-stock-market-live-dashboard' ),
			'breakout'             => __( 'Breakout Stocks (near 52w high)', 'indian-stock-market-live-dashboard' ),
			'low_debt_note'        => __( 'Low Debt (requires fundamentals provider)', 'indian-stock-market-live-dashboard' ),
			'small_cap'            => __( 'Small Cap Stocks', 'indian-stock-market-live-dashboard' ),
			'mid_cap'              => __( 'Mid Cap Stocks', 'indian-stock-market-live-dashboard' ),
			'large_cap'            => __( 'Large Cap Stocks', 'indian-stock-market-live-dashboard' ),
		);
	}

	/**
	 * Strategies list endpoint.
	 *
	 * @return WP_REST_Response
	 */
	public static function screener_strategies(): WP_REST_Response {
		return rest_ensure_response( array( 'strategies' => self::strategies() ) );
	}

	/**
	 * Map a strategy key to repository query args.
	 *
	 * @param string $strategy Strategy key.
	 * @return array
	 */
	private static function strategy_args( string $strategy ): array {
		return match ( $strategy ) {
			'fundamentally_strong' => array( 'order_by' => 'market_cap', 'order' => 'desc' ), // Refined by UI filters.
			'undervalued'          => array( 'order_by' => 'pe', 'order' => 'asc' ),
			'high_dividend'        => array( 'order_by' => 'div_yield', 'order' => 'desc' ),
			'momentum'             => array( 'order_by' => 'change_pct', 'order' => 'desc' ),
			'breakout'             => array( 'order_by' => 'price', 'order' => 'desc' ),
			'small_cap'            => array( 'order_by' => 'market_cap', 'order' => 'asc' ),
			'mid_cap'              => array( 'order_by' => 'market_cap', 'order' => 'desc' ),
			'large_cap'            => array( 'order_by' => 'market_cap', 'order' => 'desc' ),
			default                => array(),
		};
	}

	/**
	 * Stock comparison (2–5 symbols).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function compare( WP_REST_Request $req ): WP_REST_Response {
		$symbols = array_filter( array_map( array( ISM_Helpers::class, 'clean_symbol' ), explode( ',', (string) $req->get_param( 'symbols' ) ) ) );
		$symbols = array_slice( array_values( array_unique( $symbols ) ), 0, 5 );

		if ( count( $symbols ) < 2 ) {
			return new WP_REST_Response(
				array( 'error' => 'symbols', 'message' => __( 'Select between 2 and 5 stocks to compare.', 'indian-stock-market-live-dashboard' ) ),
				400
			);
		}

		$quotes = ISM_Provider_Registry::quotes( $symbols )['quotes'] ?? array();
		$metrics = array();
		$performance = array();

		foreach ( $quotes as $q ) {
			$metrics[ $q['symbol'] ] = array(
				'name'       => $q['name'] ?? $q['symbol'],
				'price'      => $q['price'] ?? null,
				'market_cap' => $q['market_cap'] ?? null,
				'pe'         => $q['pe'] ?? null,
				'pb'         => $q['pb'] ?? null,
				'eps'        => $q['eps'] ?? null,
				'div_yield'  => $q['div_yield'] ?? null,
			);
		}

		foreach ( $symbols as $symbol ) {
			$history = ISM_Provider_Registry::history( $symbol, '1d', '5Y' );
			$closes  = array_map( static fn ( array $c ): float => (float) $c['close'], $history['candles'] ?? array() );

			$performance[ $symbol ] = array(
				'1M'  => ISM_Indicators::perf( $closes, 21 ),
				'1Y'  => ISM_Indicators::perf( $closes, 252 ),
				'5Y'  => ISM_Indicators::perf( $closes, 1260 ),
				'series' => $history['candles'],
			);
		}

		return rest_ensure_response(
			array(
				'symbols'     => $symbols,
				'metrics'     => $metrics,
				'performance' => $performance,
				'is_demo'     => 'demo' === (string) ( $quotes[0]['source'] ?? '' ),
			)
		);
	}

	/**
	 * News list.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function news( WP_REST_Request $req ): WP_REST_Response {
		$symbol = (string) $req->get_param( 'symbol' );

		return rest_ensure_response(
			array(
				'items'      => ISM_Provider_Registry::news( '' !== $symbol ? $symbol : null ),
				'categories' => ISM_News::categories(),
			)
		);
	}

	/**
	 * Watchlist read.
	 *
	 * @return WP_REST_Response
	 */
	public static function watchlist_get(): WP_REST_Response {
		$user_id = get_current_user_id();
		$wl      = ISM_Repository::ensure_watchlist( $user_id );

		return rest_ensure_response(
			array(
				'watchlist' => $wl,
				'quotes'    => array_values( ISM_Provider_Registry::quotes( $wl['symbols'] ?? array() )['quotes'] ?? array() ),
				'alerts'    => ISM_Repository::alerts( $user_id ),
			)
		);
	}

	/**
	 * Watchlist update.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function watchlist_set( WP_REST_Request $req ): WP_REST_Response {
		$user_id = get_current_user_id();
		$action  = sanitize_key( (string) ( $req->get_param( 'action' ) ?? 'set' ) );
		$symbol  = ISM_Helpers::clean_symbol( (string) ( $req->get_param( 'symbol' ) ?? '' ) );

		$wl      = ISM_Repository::ensure_watchlist( $user_id );
		$symbols = $wl['symbols'] ?? array();

		if ( 'add' === $action && '' !== $symbol && ! in_array( $symbol, $symbols, true ) ) {
			$symbols[] = $symbol;
		} elseif ( 'remove' === $action ) {
			$symbols = array_values( array_diff( $symbols, array( $symbol ) ) );
		} elseif ( 'set' === $action ) {
			$symbols = array_map( 'strval', (array) $req->get_param( 'symbols' ) );
		}

		$ok = ISM_Repository::set_watchlist_symbols( $user_id, null, $symbols );

		return rest_ensure_response(
			array(
				'success' => $ok,
				'watchlist' => ISM_Repository::ensure_watchlist( $user_id ),
			)
		);
	}

	/**
	 * Alerts read.
	 *
	 * @return WP_REST_Response
	 */
	public static function alerts_get(): WP_REST_Response {
		return rest_ensure_response( array( 'alerts' => ISM_Repository::alerts( get_current_user_id() ) ) );
	}

	/**
	 * Alert add.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function alert_add( WP_REST_Request $req ): WP_REST_Response {
		$ok = ISM_Repository::add_alert(
			get_current_user_id(),
			(string) $req->get_param( 'symbol' ),
			(string) $req->get_param( 'type' ),
			(float) $req->get_param( 'value' )
		);

		return rest_ensure_response(
			array(
				'success' => $ok,
				'alerts'  => ISM_Repository::alerts( get_current_user_id() ),
			)
		);
	}

	/**
	 * Alert delete.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function alert_delete( WP_REST_Request $req ): WP_REST_Response {
		$ok = ISM_Repository::delete_alert( get_current_user_id(), (int) $req->get_param( 'id' ) );
		return rest_ensure_response( array( 'success' => $ok ) );
	}

	/**
	 * Market status endpoint.
	 *
	 * @return WP_REST_Response
	 */
	public static function status(): WP_REST_Response {
		return rest_ensure_response(
			array(
				'market'    => ISM_Helpers::market_status(),
				'last_sync' => ISM_Updater::last_syncs(),
			)
		);
	}

	/**
	 * Admin: test a provider connection.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function test_provider( WP_REST_Request $req ): WP_REST_Response {
		$provider = ISM_Provider_Registry::get( (string) $req->get_param( 'provider' ) );

		if ( ! $provider ) {
			return new WP_REST_Response( array( 'ok' => false, 'message' => __( 'Unknown provider.', 'indian-stock-market-live-dashboard' ) ), 400 );
		}

		return rest_ensure_response( $provider->test_connection() );
	}

	/**
	 * Admin: run a sync job now.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function admin_sync( WP_REST_Request $req ): WP_REST_Response {
		$job = (string) $req->get_param( 'job' );

		$count = match ( $job ) {
			'quotes'  => ISM_Updater::sync_quotes(),
			'history' => ISM_Updater::sync_history(),
			'news'    => ISM_Updater::sync_news(),
			default   => 0,
		};

		return rest_ensure_response(
			array(
				'success' => true,
				'items'   => $count,
				'last_sync' => ISM_Updater::last_syncs(),
			)
		);
	}
}
