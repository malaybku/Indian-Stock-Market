<?php
/**
 * Demo/Sandbox provider.
 *
 * Generates deterministic, clearly-labelled SIMULATED data so the dashboard,
 * charts, screener and research engine can be evaluated before a licensed
 * market-data provider is configured. Every response is stamped with
 * source "demo" and is never presented as live market data.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Simulated data provider (offline, deterministic).
 */
final class ISM_Provider_Demo extends ISM_Provider_Abstract {

	/**
	 * Base price for a symbol, derived deterministically from its name.
	 *
	 * @param string $symbol Symbol.
	 * @return float
	 */
	private function base_price( string $symbol ): float {
		$hash  = md5( 'ismd-base-' . $symbol );
		$seed  = hexdec( substr( $hash, 0, 6 ) );
		$price = 20 + ( $seed % 4000 );
		return round( $price, 2 );
	}

	/**
	 * Seeded RNG in [0,1).
	 *
	 * @param string $symbol Symbol.
	 * @param int    $step   Step counter.
	 * @return float
	 */
	private function rnd( string $symbol, int $step ): float {
		$hash = md5( $symbol . '|' . $step );
		return hexdec( substr( $hash, 0, 8 ) ) / 0xFFFFFFFF;
	}

	/**
	 * @inheritDoc
	 */
	public function id(): string {
		return 'demo';
	}

	/**
	 * @inheritDoc
	 */
	public function label(): string {
		return __( 'Demo (simulated data)', 'indian-stock-market-live-dashboard' );
	}

	/**
	 * @inheritDoc
	 */
	public function docs_url(): string {
		return '';
	}

	/**
	 * @inheritDoc
	 */
	public function is_configured(): bool {
		return true;
	}

	/**
	 * @inheritDoc
	 */
	public function capabilities(): array {
		return array(
			'quotes'       => true,
			'history'      => true,
			'intraday'     => true,
			'indices'      => true,
			'search'       => true,
			'news'         => false,
			'fundamentals' => false,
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
		return __( 'Demo data — simulated values for evaluation only, not real market prices', 'indian-stock-market-live-dashboard' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_quotes( array $symbols ): array {
		$out = array();

		foreach ( $symbols as $symbol ) {
			$symbol = ISM_Helpers::clean_symbol( $symbol );
			if ( '' === $symbol ) {
				continue;
			}

			$base = $this->base_price( $symbol );
			$step = (int) floor( time() / 300 );
			$drift = ( $this->rnd( $symbol, $step ) - 0.5 ) * 0.02;
			$price = round( $base * ( 1 + $drift ), 2 );
			$prev  = round( $base, 2 );
			$high  = round( max( $price, $prev ) * 1.004, 2 );
			$low   = round( min( $price, $prev ) * 0.996, 2 );

			$out[] = array(
				'symbol'       => $symbol,
				'name'         => $this->name_for( $symbol ),
				'price'        => $price,
				'change'       => round( $price - $prev, 2 ),
				'change_pct'   => $prev > 0 ? round( ( ( $price - $prev ) / $prev ) * 100, 2 ) : 0,
				'open'         => round( $prev * ( 1 + ( $this->rnd( $symbol, $step + 1 ) - 0.5 ) * 0.006 ), 2 ),
				'prev_close'   => $prev,
				'high'         => $high,
				'low'          => $low,
				'week52_high'  => round( $base * 1.35, 2 ),
				'week52_low'   => round( $base * 0.68, 2 ),
				'volume'       => (int) ( 100000 + $this->rnd( $symbol, $step + 2 ) * 4000000 ),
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
	 * Resolve display name from the bundled catalog.
	 *
	 * @param string $symbol Symbol.
	 * @return string
	 */
	private function name_for( string $symbol ): string {
		foreach ( ISM_Symbols::stocks() as $stk ) {
			if ( $stk['symbol'] === $symbol ) {
				return $stk['name'];
			}
		}
		foreach ( ISM_Symbols::indices() as $idx ) {
			if ( $idx['symbol'] === $symbol ) {
				return $idx['name'];
			}
		}
		return $symbol;
	}

	/**
	 * @inheritDoc
	 */
	public function get_history( string $symbol, string $interval, string $range ): array {
		$symbol = ISM_Helpers::clean_symbol( $symbol );
		$days   = ISM_Helpers::range_days( $range );
		$base   = $this->base_price( $symbol );
		$out    = array();

		$stepSeconds = match ( $interval ) {
			'1m'    => 60,
			'5m'    => 300,
			'15m'   => 900,
			'30m'   => 1800,
			'1h'    => 3600,
			'1w'    => 604800,
			'1M'    => 2592000,
			default => 86400,
		};

		$end = time();
		// Number of bars approximates the range; intraday intervals cap the bar count.
		$bars = min( 3000, max( 30, (int) ( $days * 86400 / $stepSeconds ) ) );

		if ( 86400 === $stepSeconds || $stepSeconds > 86400 ) {
			// Daily and above: skip weekends.
			$ts = $end;
			$dates = array();
			while ( count( $dates ) < $bars ) {
				$dow = (int) gmdate( 'N', $ts );
				if ( $dow <= 5 ) {
					$dates[] = mktime( 10, 0, 0, (int) gmdate( 'n', $ts ), (int) gmdate( 'j', $ts ), (int) gmdate( 'Y', $ts ) );
				}
				$ts -= 86400;
			}
			$dates = array_reverse( $dates );
		} else {
			$dates = array();
			for ( $i = $bars - 1; $i >= 0; $i-- ) {
				$dates[] = $end - $i * $stepSeconds;
			}
		}

		$level = $base;
		foreach ( $dates as $i => $ts ) {
			$noise = ( $this->rnd( $symbol . $interval, $i ) - 0.495 ) * 0.024;
			$level = max( 1, $level * ( 1 + $noise ) );
			$open  = $level * ( 1 + ( $this->rnd( $symbol . 'o' . $interval, $i ) - 0.5 ) * 0.008 );
			$close = $level;
			$high  = max( $open, $close ) * ( 1 + $this->rnd( $symbol . 'h' . $interval, $i ) * 0.01 );
			$low   = min( $open, $close ) * ( 1 - $this->rnd( $symbol . 'l' . $interval, $i ) * 0.01 );

			$out[] = array(
				'ts'     => $ts,
				'open'   => round( $open, 2 ),
				'high'   => round( $high, 2 ),
				'low'    => round( $low, 2 ),
				'close'  => round( $close, 2 ),
				'volume' => (int) ( 100000 + $this->rnd( $symbol . 'v' . $interval, $i ) * 3000000 ),
			);
		}

		return $out;
	}

	/**
	 * @inheritDoc
	 */
	public function get_indices(): array {
		$symbols = array_map( static fn ( array $i ): string => $i['symbol'], ISM_Symbols::indices() );
		$quotes  = array();

		foreach ( $symbols as $symbol ) {
			$base = 10000 + ( hexdec( substr( md5( $symbol ), 0, 4 ) ) % 45000 );
			$step = (int) floor( time() / 300 );
			$prev = round( $base, 2 );
			$price = round( $base * ( 1 + ( $this->rnd( $symbol, $step ) - 0.5 ) * 0.012 ), 2 );

			$quotes[] = array(
				'symbol'     => $symbol,
				'name'       => $symbol,
				'price'      => $price,
				'change'     => round( $price - $prev, 2 ),
				'change_pct' => round( ( ( $price - $prev ) / $prev ) * 100, 2 ),
				'open'       => round( $prev * 1.001, 2 ),
				'prev_close' => $prev,
				'high'       => round( max( $price, $prev ) * 1.003, 2 ),
				'low'        => round( min( $price, $prev ) * 0.997, 2 ),
				'volume'     => 0,
			);
		}

		return $quotes;
	}

	/**
	 * @inheritDoc
	 */
	public function search( string $query ): array {
		$query = strtolower( trim( $query ) );
		if ( '' === $query ) {
			return array();
		}

		$results = array();

		foreach ( ISM_Symbols::stocks() as $stk ) {
			if ( str_contains( strtolower( $stk['symbol'] ), $query ) || str_contains( strtolower( $stk['name'] ), $query ) ) {
				$results[] = array(
					'symbol'   => $stk['symbol'],
					'name'     => $stk['name'],
					'exchange' => 'NSE',
					'bse_code' => $stk['bse_code'],
				);
			}
			if ( count( $results ) >= 12 ) {
				break;
			}
		}

		foreach ( ISM_Symbols::indices() as $idx ) {
			if ( count( $results ) >= 15 ) {
				break;
			}
			if ( str_contains( strtolower( $idx['name'] ), $query ) || str_contains( strtolower( $idx['symbol'] ), $query ) ) {
				$results[] = array(
					'symbol'   => $idx['symbol'],
					'name'     => $idx['name'],
					'exchange' => $idx['exchange'],
					'bse_code' => $idx['bse_code'],
					'is_index' => true,
				);
			}
		}

		return $results;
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
		return null;
	}

	/**
	 * @inheritDoc
	 */
	public function test_connection(): array {
		return array(
			'ok'      => true,
			'message' => __( 'Demo provider active. Data is simulated and clearly labelled — configure a licensed market-data provider for real quotes.', 'indian-stock-market-live-dashboard' ),
		);
	}
}
