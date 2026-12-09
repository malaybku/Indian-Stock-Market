<?php
/**
 * Alpha Vantage provider adapter.
 *
 * Uses documented endpoints (https://www.alphavantage.co/documentation/).
 * Free keys are heavily rate-limited (roughly 25 requests/day) and Indian
 * coverage is limited; all failures are logged and surfaced, never masked.
 * Symbol suffix (.BSE / .NSE) is configurable in provider options.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Alpha Vantage adapter.
 */
final class ISM_Provider_AlphaVantage extends ISM_Provider_Abstract {

	private const BASE = 'https://www.alphavantage.co/query';

	/**
	 * @inheritDoc
	 */
	public function id(): string {
		return 'alphavantage';
	}

	/**
	 * @inheritDoc
	 */
	public function label(): string {
		return 'Alpha Vantage';
	}

	/**
	 * @inheritDoc
	 */
	public function docs_url(): string {
		return 'https://www.alphavantage.co/documentation/';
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
			'intraday'     => false,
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
		return false;
	}

	/**
	 * @inheritDoc
	 */
	public function attribution(): string {
		return __( 'Delayed / end-of-day data via Alpha Vantage', 'indian-stock-market-live-dashboard' );
	}

	/**
	 * @inheritDoc
	 */
	protected function to_provider_symbol( string $symbol ): string {
		$suffix = (string) ( $this->options()['symbol_suffix'] ?? '.BSE' );
		return $symbol . $suffix;
	}

	/**
	 * @inheritDoc
	 */
	public function get_quotes( array $symbols ): array {
		if ( ! $this->is_configured() || ! $symbols ) {
			return array();
		}

		$out = array();

		// One request per symbol — the free tier is tiny, so cap the batch.
		foreach ( array_slice( $symbols, 0, 5 ) as $symbol ) {
			$symbol = ISM_Helpers::clean_symbol( $symbol );
			if ( '' === $symbol ) {
				continue;
			}

			$data = $this->http_get(
				self::BASE,
				array(
					'function' => 'GLOBAL_QUOTE',
					'symbol'   => $this->to_provider_symbol( $symbol ),
					'apikey'   => $this->credentials()['key'],
				),
				'quote-' . $symbol
			);

			$q = is_array( $data ) ? ( $data['Global Quote'] ?? null ) : null;

			if ( ! is_array( $q ) || empty( $q['05. price'] ) ) {
				continue;
			}

			$out[] = array(
				'symbol'       => $symbol,
				'name'         => $symbol,
				'price'        => (float) $q['05. price'],
				'change'       => isset( $q['09. change'] ) ? (float) $q['09. change'] : null,
				'change_pct'   => isset( $q['10. change percent'] ) ? (float) str_replace( '%', '', (string) $q['10. change percent'] ) : null,
				'open'         => isset( $q['02. open'] ) ? (float) $q['02. open'] : null,
				'prev_close'   => isset( $q['08. previous close'] ) ? (float) $q['08. previous close'] : null,
				'high'         => isset( $q['03. high'] ) ? (float) $q['03. high'] : null,
				'low'          => isset( $q['04. low'] ) ? (float) $q['04. low'] : null,
				'volume'       => isset( $q['06. volume'] ) ? (int) $q['06. volume'] : 0,
				'week52_high'  => null,
				'week52_low'   => null,
				'market_cap'   => null,
				'pe'           => null,
				'pb'           => null,
				'eps'          => null,
				'div_yield'    => null,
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

		$function = 'TIME_SERIES_DAILY';
		$key      = 'Time Series (Daily)';

		if ( '1w' === $interval ) {
			$function = 'TIME_SERIES_WEEKLY';
			$key      = 'Weekly Time Series';
		} elseif ( '1M' === $interval ) {
			$function = 'TIME_SERIES_MONTHLY';
			$key      = 'Monthly Time Series';
		}

		$data = $this->http_get(
			self::BASE,
			array(
				'function'   => $function,
				'symbol'     => $this->to_provider_symbol( $symbol ),
				'outputsize' => $days > 100 ? 'full' : 'compact',
				'apikey'     => $this->credentials()['key'],
			),
			'history-' . $symbol
		);

		if ( ! is_array( $data ) || empty( $data[ $key ] ) ) {
			return array();
		}

		$since = time() - $days * DAY_IN_SECONDS;
		$out   = array();

		foreach ( $data[ $key ] as $date => $c ) {
			$ts = strtotime( (string) $date . ' UTC' );
			if ( ! $ts || $ts < $since ) {
				continue;
			}
			$out[] = array(
				'ts'     => $ts,
				'open'   => (float) $c['1. open'],
				'high'   => (float) $c['2. high'],
				'low'    => (float) $c['3. low'],
				'close'  => (float) $c['4. close'],
				'volume' => (int) ( $c['5. volume'] ?? 0 ),
			);
		}

		usort( $out, static fn ( array $a, array $b ): int => $a['ts'] <=> $b['ts'] );

		return $out;
	}

	/**
	 * @inheritDoc
	 */
	public function get_indices(): array {
		return array();
	}

	/**
	 * @inheritDoc
	 */
	public function search( string $query ): array {
		if ( ! $this->is_configured() || '' === trim( $query ) ) {
			return array();
		}

		$data = $this->http_get(
			self::BASE,
			array(
				'function' => 'SYMBOL_SEARCH',
				'keywords' => $query,
				'apikey'   => $this->credentials()['key'],
			),
			'search'
		);

		if ( ! is_array( $data ) || empty( $data['bestMatches'] ) ) {
			return array();
		}

		$out = array();
		foreach ( $data['bestMatches'] as $r ) {
			$symbol = (string) ( $r['1. symbol'] ?? '' );
			$out[]  = array(
				'symbol'   => preg_replace( '/\.(BSE|NSE)$/i', '', $symbol ) ?? $symbol,
				'name'     => (string) ( $r['2. name'] ?? '' ),
				'exchange' => (string) ( $r['4. region'] ?? '' ),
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
			'function' => 'NEWS_SENTIMENT',
			'apikey'   => $this->credentials()['key'],
		);

		if ( $symbol ) {
			$args['tickers'] = $this->to_provider_symbol( ISM_Helpers::clean_symbol( $symbol ) );
		} else {
			$args['topics'] = 'financial_markets';
		}

		$data = $this->http_get( self::BASE, $args, 'news' );

		if ( ! is_array( $data ) || empty( $data['feed'] ) ) {
			return array();
		}

		$out = array();
		foreach ( $data['feed'] as $n ) {
			$out[] = array(
				'symbol'       => $symbol,
				'title'        => (string) ( $n['title'] ?? '' ),
				'excerpt'      => (string) ( $n['summary'] ?? '' ),
				'url'          => (string) ( $n['url'] ?? '' ),
				'source'       => (string) ( $n['source'] ?? 'Alpha Vantage' ),
				'category'     => $symbol ? 'company' : 'markets',
				'published_at' => isset( $n['time_published'] ) ? strtotime( (string) $n['time_published'] ) : time(),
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

		$data = $this->http_get(
			self::BASE,
			array(
				'function' => 'OVERVIEW',
				'symbol'   => $this->to_provider_symbol( ISM_Helpers::clean_symbol( $symbol ) ),
				'apikey'   => $this->credentials()['key'],
			),
			'overview-' . $symbol
		);

		if ( ! is_array( $data ) || empty( $data['Symbol'] ) ) {
			return null;
		}

		return array(
			'provider' => 'alphavantage',
			'profile'  => array(
				'name'       => (string) ( $data['Name'] ?? '' ),
				'sector'     => (string) ( $data['Sector'] ?? '' ),
				'industry'   => (string) ( $data['Industry'] ?? '' ),
				'description'=> (string) ( $data['Description'] ?? '' ),
				'market_cap' => isset( $data['MarketCapitalization'] ) ? (float) $data['MarketCapitalization'] : null,
				'pe'         => isset( $data['PERatio'] ) ? (float) $data['PERatio'] : null,
				'pb'         => isset( $data['PriceToBookRatio'] ) ? (float) $data['PriceToBookRatio'] : null,
				'eps'        => isset( $data['EPS'] ) ? (float) $data['EPS'] : null,
				'div_yield'  => isset( $data['DividendYield'] ) ? (float) $data['DividendYield'] : null,
				'book_value' => isset( $data['BookValue'] ) ? (float) $data['BookValue'] : null,
				'face_value' => null,
			),
		);
	}

	/**
	 * @inheritDoc
	 */
	public function test_connection(): array {
		if ( ! $this->is_configured() ) {
			return array(
				'ok'      => false,
				'message' => __( 'No API key configured for Alpha Vantage.', 'indian-stock-market-live-dashboard' ),
			);
		}

		$data = $this->http_get(
			self::BASE,
			array(
				'function' => 'GLOBAL_QUOTE',
				'symbol'   => $this->to_provider_symbol( 'RELIANCE' ),
				'apikey'   => $this->credentials()['key'],
			),
			'test'
		);

		if ( ! is_array( $data ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Request failed. Check the API key, daily quota and symbol suffix option (see sync log).', 'indian-stock-market-live-dashboard' ),
			);
		}

		if ( isset( $data['Note'] ) || isset( $data['Information'] ) ) {
			$msg = (string) ( $data['Note'] ?? $data['Information'] );
			return array( 'ok' => false, 'message' => substr( $msg, 0, 300 ) );
		}

		return array(
			'ok'      => true,
			'message' => __( 'Connection OK. Alpha Vantage responded (verify Indian symbol coverage for your use case).', 'indian-stock-market-live-dashboard' ),
		);
	}
}
