<?php
/**
 * Twelve Data provider adapter.
 *
 * Uses documented endpoints (https://twelvedata.com/docs). Indian symbols are
 * requested with exchange=NSE. Quote/realtime availability depends on the
 * plan; quotes are treated as delayed unless the admin explicitly marks the
 * key as real-time enabled in provider options.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Twelve Data adapter.
 */
final class ISM_Provider_TwelveData extends ISM_Provider_Abstract {

	private const BASE = 'https://api.twelvedata.com';

	/**
	 * @inheritDoc
	 */
	public function id(): string {
		return 'twelvedata';
	}

	/**
	 * @inheritDoc
	 */
	public function label(): string {
		return 'Twelve Data';
	}

	/**
	 * @inheritDoc
	 */
	public function docs_url(): string {
		return 'https://twelvedata.com/docs';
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
			'news'         => false,
			'fundamentals' => true,
		);
	}

	/**
	 * @inheritDoc
	 */
	public function is_realtime(): bool {
		return 'yes' === ( $this->options()['realtime'] ?? 'no' );
	}

	/**
	 * @inheritDoc
	 */
	public function attribution(): string {
		return $this->is_realtime()
			? __( 'Real-time data via Twelve Data', 'indian-stock-market-live-dashboard' )
			: __( 'Delayed data via Twelve Data', 'indian-stock-market-live-dashboard' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_quotes( array $symbols ): array {
		if ( ! $this->is_configured() || ! $symbols ) {
			return array();
		}

		$out = array();

		foreach ( array_slice( $symbols, 0, 8 ) as $symbol ) {
			$symbol = ISM_Helpers::clean_symbol( $symbol );
			if ( '' === $symbol ) {
				continue;
			}

			$data = $this->http_get(
				self::BASE . '/quote',
				array(
					'symbol'   => $symbol,
					'exchange' => 'NSE',
					'apikey'   => $this->credentials()['key'],
				),
				'quote-' . $symbol
			);

			if ( ! is_array( $data ) || isset( $data['code'] ) || empty( $data['close'] ) ) {
				continue;
			}

			$out[] = array(
				'symbol'       => $symbol,
				'name'         => (string) ( $data['name'] ?? $symbol ),
				'price'        => (float) $data['close'],
				'change'       => isset( $data['change'] ) ? (float) $data['change'] : null,
				'change_pct'   => isset( $data['percent_change'] ) ? (float) $data['percent_change'] : null,
				'open'         => isset( $data['open'] ) ? (float) $data['open'] : null,
				'prev_close'   => isset( $data['previous_close'] ) ? (float) $data['previous_close'] : null,
				'high'         => isset( $data['high'] ) ? (float) $data['high'] : null,
				'low'          => isset( $data['low'] ) ? (float) $data['low'] : null,
				'week52_high'  => isset( $data['fifty_two_week']['high'] ) ? (float) $data['fifty_two_week']['high'] : null,
				'week52_low'   => isset( $data['fifty_two_week']['low'] ) ? (float) $data['fifty_two_week']['low'] : null,
				'volume'       => isset( $data['volume'] ) ? (int) $data['volume'] : 0,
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

		$intervalMap = array(
			'1m'  => '1min',
			'5m'  => '5min',
			'15m' => '15min',
			'30m' => '30min',
			'1h'  => '1h',
			'1d'  => '1day',
			'1w'  => '1week',
			'1M'  => '1month',
		);

		$tdInterval = $intervalMap[ $interval ] ?? '1day';
		$outputsize = min( 5000, max( 30, (int) ( $days * 86400 / $this->interval_seconds( $tdInterval ) ) ) );

		$data = $this->http_get(
			self::BASE . '/time_series',
			array(
				'symbol'     => $symbol,
				'exchange'   => 'NSE',
				'interval'   => $tdInterval,
				'outputsize' => $outputsize,
				'order'      => 'ASC',
				'apikey'     => $this->credentials()['key'],
			),
			'history-' . $tdInterval . '-' . $symbol
		);

		if ( ! is_array( $data ) || empty( $data['values'] ) || isset( $data['code'] ) ) {
			return array();
		}

		$out = array();
		foreach ( $data['values'] as $c ) {
			$ts = isset( $c['datetime'] ) ? strtotime( (string) $c['datetime'] . ' UTC' ) : 0;
			if ( ! $ts ) {
				continue;
			}
			$out[] = array(
				'ts'     => $ts,
				'open'   => (float) $c['open'],
				'high'   => (float) $c['high'],
				'low'    => (float) $c['low'],
				'close'  => (float) $c['close'],
				'volume' => (int) ( $c['volume'] ?? 0 ),
			);
		}

		return $out;
	}

	/**
	 * Approximate seconds per Twelve Data interval.
	 *
	 * @param string $interval Provider interval.
	 * @return int
	 */
	private function interval_seconds( string $interval ): int {
		return match ( $interval ) {
			'1min'   => 60,
			'5min'   => 300,
			'15min'  => 900,
			'30min'  => 1800,
			'1h'     => 3600,
			'1week'  => 604800,
			'1month' => 2592000,
			default  => 86400,
		};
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
			self::BASE . '/symbol_search',
			array(
				'symbol'   => $query,
				'exchange' => 'NSE',
				'apikey'   => $this->credentials()['key'],
			),
			'search'
		);

		if ( ! is_array( $data ) || empty( $data['data'] ) ) {
			return array();
		}

		$out = array();
		foreach ( $data['data'] as $r ) {
			$out[] = array(
				'symbol'   => (string) ( $r['symbol'] ?? '' ),
				'name'     => (string) ( $r['instrument_name'] ?? '' ),
				'exchange' => (string) ( $r['exchange'] ?? 'NSE' ),
				'bse_code' => '',
			);
		}

		return $out;
	}

	/**
	 * @inheritDoc
	 */
	public function get_news( ?string $symbol = null ): array {
		return array();
	}

	/**
	 * @inheritDoc
	 */
	public function get_fundamentals( string $symbol ): ?array {
		if ( ! $this->is_configured() ) {
			return null;
		}

		$data = $this->http_get(
			self::BASE . '/fundamentals',
			array(
				'symbol'   => ISM_Helpers::clean_symbol( $symbol ),
				'exchange' => 'NSE',
				'apikey'   => $this->credentials()['key'],
			),
			'fundamentals-' . $symbol
		);

		if ( ! is_array( $data ) || isset( $data['code'] ) ) {
			return null;
		}

		return array(
			'provider' => 'twelvedata',
			'raw'      => $data,
		);
	}

	/**
	 * @inheritDoc
	 */
	public function test_connection(): array {
		if ( ! $this->is_configured() ) {
			return array(
				'ok'      => false,
				'message' => __( 'No API key configured for Twelve Data.', 'indian-stock-market-live-dashboard' ),
			);
		}

		$data = $this->http_get(
			self::BASE . '/quote',
			array(
				'symbol'   => 'RELIANCE',
				'exchange' => 'NSE',
				'apikey'   => $this->credentials()['key'],
			),
			'test'
		);

		if ( ! is_array( $data ) || isset( $data['code'] ) ) {
			$message = __( 'Request failed. Verify the API key and that your Twelve Data plan covers NSE quotes (see sync log).', 'indian-stock-market-live-dashboard' );
			if ( is_array( $data ) && isset( $data['message'] ) ) {
				$message .= ' ' . (string) $data['message'];
			}
			return array( 'ok' => false, 'message' => $message );
		}

		return array(
			'ok'      => true,
			'message' => __( 'Connection OK. Twelve Data responded with NSE quote data.', 'indian-stock-market-live-dashboard' ),
		);
	}
}
