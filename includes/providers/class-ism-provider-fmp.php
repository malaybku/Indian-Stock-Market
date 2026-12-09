<?php
/**
 * Financial Modeling Prep provider adapter.
 *
 * Uses documented endpoints (https://site.financialmodelingprep.com/developer/docs).
 * Indian equities use the ".NSE" suffix on FMP (e.g. RELIANCE.NSE). Coverage of
 * NSE instruments varies by plan; failed lookups are logged, never fabricated.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * FMP adapter.
 */
final class ISM_Provider_FMP extends ISM_Provider_Abstract {

	private const BASE = 'https://financialmodelingprep.com/api/v3';

	/**
	 * @inheritDoc
	 */
	public function id(): string {
		return 'fmp';
	}

	/**
	 * @inheritDoc
	 */
	public function label(): string {
		return 'Financial Modeling Prep';
	}

	/**
	 * @inheritDoc
	 */
	public function docs_url(): string {
		return 'https://site.financialmodelingprep.com/developer/docs';
	}

	/**
	 * @inheritDoc
	 */
	public function is_configured(): bool {
		return '' !== $this->credentials()['key'];
	}

	/**
	 * @inheritDoc
	 */
	public function capabilities(): array {
		return array(
			'quotes'       => true,
			'history'      => true,
			'intraday'     => true,
			'indices'      => false,
			'search'       => true,
			'news'         => true,
			'fundamentals' => true,
		);
	}

	/**
	 * @inheritDoc
	 */
	public function is_realtime(): bool {
		return false; // FMP NSE quotes are delayed/EOD depending on plan — never present as live.
	}

	/**
	 * @inheritDoc
	 */
	public function attribution(): string {
		return __( 'Delayed / end-of-day data via Financial Modeling Prep', 'indian-stock-market-live-dashboard' );
	}

	/**
	 * @inheritDoc
	 */
	protected function to_provider_symbol( string $symbol ): string {
		if ( in_array( $symbol, array_map( static fn ( array $i ): string => $i['symbol'], ISM_Symbols::indices() ), true ) ) {
			return $symbol;
		}
		return $symbol . '.NSE';
	}

	/**
	 * @inheritDoc
	 */
	public function get_quotes( array $symbols ): array {
		if ( ! $this->is_configured() || ! $symbols ) {
			return array();
		}

		$remote = array_map( array( $this, 'to_provider_symbol' ), $symbols );
		$url    = self::BASE . '/quote/' . rawurlencode( implode( ',', $remote ) );

		$data = $this->http_get( $url, array( 'apikey' => $this->credentials()['key'] ), 'quote' );
		if ( ! is_array( $data ) ) {
			return array();
		}

		$out = array();
		foreach ( $data as $q ) {
			$out[] = array(
				'symbol'       => (string) ( $q['symbol'] ?? '' ),
				'name'         => (string) ( $q['name'] ?? '' ),
				'price'        => isset( $q['price'] ) ? (float) $q['price'] : null,
				'change'       => isset( $q['change'] ) ? (float) $q['change'] : null,
				'change_pct'   => isset( $q['changesPercentage'] ) ? (float) $q['changesPercentage'] : null,
				'open'         => isset( $q['open'] ) ? (float) $q['open'] : null,
				'prev_close'   => isset( $q['previousClose'] ) ? (float) $q['previousClose'] : null,
				'high'         => isset( $q['dayHigh'] ) ? (float) $q['dayHigh'] : null,
				'low'          => isset( $q['dayLow'] ) ? (float) $q['dayLow'] : null,
				'week52_high'  => isset( $q['yearHigh'] ) ? (float) $q['yearHigh'] : null,
				'week52_low'   => isset( $q['yearLow'] ) ? (float) $q['yearLow'] : null,
				'volume'       => isset( $q['volume'] ) ? (int) $q['volume'] : 0,
				'market_cap'   => isset( $q['marketCap'] ) ? (float) $q['marketCap'] : null,
				'pe'           => isset( $q['pe'] ) ? (float) $q['pe'] : null,
				'eps'          => isset( $q['eps'] ) ? (float) $q['eps'] : null,
				'div_yield'    => isset( $q['dividendYield'] ) ? (float) $q['dividendYield'] : null,
			);
		}

		return $out;
	}

	/**
	 * @inheritDoc
	 */
	public function get_history( string $symbol, string $interval, string $range ): array {
		if ( ! $this->is_configured() ) {
			return array();
		}

		$symbol = ISM_Helpers::clean_symbol( $symbol );
		$days   = ISM_Helpers::range_days( $range );

		$intraday = in_array( $interval, array( '1m', '5m', '15m', '30m', '1h' ), true );

		if ( $intraday ) {
			$fmpInterval = match ( $interval ) {
				'1m'    => '1min',
				'5m'    => '5min',
				'15m'   => '15min',
				'30m'   => '30min',
				default => '1hour',
			};
			$url      = self::BASE . '/historical-chart/' . $fmpInterval . '/' . rawurlencode( $this->to_provider_symbol( $symbol ) );
			$fromDate = gmdate( 'Y-m-d', time() - min( 30, $days ) * DAY_IN_SECONDS );
			$data     = $this->http_get( $url, array( 'from' => $fromDate, 'apikey' => $this->credentials()['key'] ), 'history-' . $fmpInterval );
		} else {
			$timeseries = match ( $interval ) {
				'1w'    => (int) ceil( $days / 7 ),
				default => $days,
			};
			$url  = self::BASE . '/historical-price-full/' . rawurlencode( $this->to_provider_symbol( $symbol ) );
			$data = $this->http_get(
				$url,
				array(
					'serietype' => 'candle',
					'timeseries' => min( 5000, $timeseries ),
					'apikey'    => $this->credentials()['key'],
				),
				'history-daily'
			);
			$data = is_array( $data ) && isset( $data['historical'] ) ? $data['historical'] : null;
		}

		if ( ! is_array( $data ) ) {
			return array();
		}

		$out = array();
		foreach ( $data as $c ) {
			$ts = isset( $c['date'] ) ? strtotime( (string) $c['date'] . ( $intraday ? ' UTC' : ' UTC' ) ) : 0;
			if ( ! $ts ) {
				continue;
			}
			$out[] = array(
				'ts'     => $ts,
				'open'   => isset( $c['open'] ) ? (float) $c['open'] : (float) $c['close'],
				'high'   => isset( $c['high'] ) ? (float) $c['high'] : (float) $c['close'],
				'low'    => isset( $c['low'] ) ? (float) $c['low'] : (float) $c['close'],
				'close'  => (float) $c['close'],
				'volume' => (int) ( $c['volume'] ?? 0 ),
			);
		}

		return $out;
	}

	/**
	 * @inheritDoc
	 */
	public function get_indices(): array {
		return array(); // Not covered — the registry falls back; indices stay unavailable rather than invented.
	}

	/**
	 * @inheritDoc
	 */
	public function search( string $query ): array {
		if ( ! $this->is_configured() || '' === trim( $query ) ) {
			return array();
		}

		$data = $this->http_get(
			self::BASE . '/search',
			array(
				'query'  => $query,
				'limit'  => 12,
				'exchange' => 'NSE',
				'apikey' => $this->credentials()['key'],
			),
			'search'
		);

		if ( ! is_array( $data ) ) {
			return array();
		}

		$out = array();
		foreach ( $data as $r ) {
			$out[] = array(
				'symbol'   => str_replace( '.NSE', '', (string) ( $r['symbol'] ?? '' ) ),
				'name'     => (string) ( $r['name'] ?? '' ),
				'exchange' => (string) ( $r['exchangeShortName'] ?? 'NSE' ),
				'bse_code' => '',
			);
		}

		return $out;
	}

	/**
	 * @inheritDoc
	 */
	public function get_news( ?string $symbol = null ): array {
		if ( ! $this->is_configured() ) {
			return array();
		}

		$args = array(
			'limit'  => (int) ISM_Helpers::setting( 'news_items', 15 ),
			'apikey' => $this->credentials()['key'],
		);

		if ( $symbol ) {
			$args['tickers'] = $this->to_provider_symbol( ISM_Helpers::clean_symbol( $symbol ) );
		}

		$data = $this->http_get( self::BASE . '/stock_news', $args, 'news' );
		if ( ! is_array( $data ) ) {
			return array();
		}

		$out = array();
		foreach ( $data as $n ) {
			$out[] = array(
				'symbol'       => $symbol,
				'title'        => (string) ( $n['title'] ?? '' ),
				'excerpt'      => (string) ( $n['text'] ?? '' ),
				'url'          => (string) ( $n['url'] ?? '' ),
				'source'       => (string) ( $n['site'] ?? 'FMP' ),
				'category'     => $symbol ? 'company' : 'markets',
				'published_at' => isset( $n['publishedDate'] ) ? strtotime( (string) $n['publishedDate'] ) : time(),
			);
		}

		return $out;
	}

	/**
	 * @inheritDoc
	 */
	public function get_fundamentals( string $symbol ): ?array {
		if ( ! $this->is_configured() ) {
			return null;
		}

		$remote  = $this->to_provider_symbol( ISM_Helpers::clean_symbol( $symbol ) );
		$profile = $this->http_get( self::BASE . '/profile/' . rawurlencode( $remote ), array( 'apikey' => $this->credentials()['key'] ), 'profile' );
		$income  = $this->http_get( self::BASE . '/income-statement/' . rawurlencode( $remote ), array( 'period' => 'quarter', 'limit' => 8, 'apikey' => $this->credentials()['key'] ), 'income-quarter' );
		$annual  = $this->http_get( self::BASE . '/income-statement/' . rawurlencode( $remote ), array( 'limit' => 5, 'apikey' => $this->credentials()['key'] ), 'income-annual' );

		if ( ! is_array( $profile ) || empty( $profile[0] ) ) {
			return null;
		}

		$p = $profile[0];

		return array(
			'provider'   => 'fmp',
			'profile'    => array(
				'name'        => (string) ( $p['companyName'] ?? '' ),
				'sector'      => (string) ( $p['sector'] ?? '' ),
				'industry'    => (string) ( $p['industry'] ?? '' ),
				'description' => (string) ( $p['description'] ?? '' ),
				'ceo'         => (string) ( $p['ceo'] ?? '' ),
				'website'     => (string) ( $p['website'] ?? '' ),
				'market_cap'  => isset( $p['mktCap'] ) ? (float) $p['mktCap'] : null,
				'pe'          => isset( $p['pe'] ) ? (float) $p['pe'] : null,
				'pb'          => null,
				'eps'         => null,
				'div_yield'   => null,
				'book_value'  => null,
				'face_value'  => null,
			),
			'quarterly'  => $this->map_income( $income ),
			'annual'     => $this->map_income( $annual ),
		);
	}

	/**
	 * Map FMP income statements.
	 *
	 * @param array|null $rows Rows.
	 * @return array[]
	 */
	private function map_income( ?array $rows ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'period'          => (string) ( $r['date'] ?? '' ),
				'revenue'         => isset( $r['revenue'] ) ? (float) $r['revenue'] : null,
				'operating_profit'=> isset( $r['operatingIncome'] ) ? (float) $r['operatingIncome'] : null,
				'net_profit'      => isset( $r['netIncome'] ) ? (float) $r['netIncome'] : null,
				'eps'             => isset( $r['eps'] ) ? (float) $r['eps'] : null,
				'debt'            => isset( $r['totalDebt'] ) ? (float) $r['totalDebt'] : null,
			);
		}

		return $out;
	}

	/**
	 * @inheritDoc
	 */
	public function test_connection(): array {
		if ( ! $this->is_configured() ) {
			return array(
				'ok'      => false,
				'message' => __( 'No API key configured for Financial Modeling Prep.', 'indian-stock-market-live-dashboard' ),
			);
		}

		$data = $this->http_get( self::BASE . '/quote/RELIANCE.NSE', array( 'apikey' => $this->credentials()['key'] ), 'test' );

		if ( ! is_array( $data ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Request failed. Check the API key, plan coverage for NSE symbols and the sync log.', 'indian-stock-market-live-dashboard' ),
			);
		}

		return array(
			'ok'      => true,
			'message' => __( 'Connection OK. FMP responded with quote data.', 'indian-stock-market-live-dashboard' ),
		);
	}
}
