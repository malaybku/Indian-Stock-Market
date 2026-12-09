<?php
/**
 * Technical indicators computed from OHLCV candle arrays.
 *
 * Pure functions; no external dependencies.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Indicator math.
 */
final class ISM_Indicators {

	/**
	 * Simple Moving Average series.
	 *
	 * @param float[] $values  Close prices.
	 * @param int     $period  Window.
	 * @return array<int,?float> Same length as input, null before warm-up.
	 */
	public static function sma( array $values, int $period ): array {
		$out = array_fill( 0, count( $values ), null );
		if ( $period < 1 || count( $values ) < $period ) {
			return $out;
		}

		$sum = 0.0;
		foreach ( $values as $i => $v ) {
			$sum += $v;
			if ( $i >= $period ) {
				$sum -= $values[ $i - $period ];
			}
			if ( $i >= $period - 1 ) {
				$out[ $i ] = round( $sum / $period, 4 );
			}
		}

		return $out;
	}

	/**
	 * Exponential Moving Average series.
	 *
	 * @param float[] $values Close prices.
	 * @param int     $period Window.
	 * @return array<int,?float>
	 */
	public static function ema( array $values, int $period ): array {
		$out = array_fill( 0, count( $values ), null );
		if ( $period < 1 || count( $values ) < $period ) {
			return $out;
		}

		$k       = 2 / ( $period + 1 );
		$sum     = 0.0;
		$prevEma = null;

		foreach ( $values as $i => $v ) {
			if ( $i < $period - 1 ) {
				$sum += $v;
				continue;
			}
			if ( null === $prevEma ) {
				$sum     += $v;
				$prevEma  = $sum / $period;
			} else {
				$prevEma = $v * $k + $prevEma * ( 1 - $k );
			}
			$out[ $i ] = round( $prevEma, 4 );
		}

		return $out;
	}

	/**
	 * RSI (Wilder).
	 *
	 * @param float[] $values Close prices.
	 * @param int     $period Window (default 14).
	 * @return array<int,?float>
	 */
	public static function rsi( array $values, int $period = 14 ): array {
		$out = array_fill( 0, count( $values ), null );
		if ( count( $values ) <= $period ) {
			return $out;
		}

		$avgGain = 0.0;
		$avgLoss = 0.0;

		for ( $i = 1; $i <= $period; $i++ ) {
			$diff = $values[ $i ] - $values[ $i - 1 ];
			$avgGain += max( 0, $diff );
			$avgLoss += max( 0, -$diff );
		}

		$avgGain /= $period;
		$avgLoss /= $period;

		$out[ $period ] = self::rsi_value( $avgGain, $avgLoss );

		for ( $i = $period + 1; $i < count( $values ); $i++ ) {
			$diff = $values[ $i ] - $values[ $i - 1 ];
			$avgGain = ( $avgGain * ( $period - 1 ) + max( 0, $diff ) ) / $period;
			$avgLoss = ( $avgLoss * ( $period - 1 ) + max( 0, -$diff ) ) / $period;
			$out[ $i ] = self::rsi_value( $avgGain, $avgLoss );
		}

		return $out;
	}

	/**
	 * RSI math from smoothed averages.
	 *
	 * @param float $avgGain Avg gain.
	 * @param float $avgLoss Avg loss.
	 * @return float
	 */
	private static function rsi_value( float $avgGain, float $avgLoss ): float {
		if ( 0.0 === $avgLoss ) {
			return 100.0;
		}
		$rs = $avgGain / $avgLoss;
		return round( 100 - ( 100 / ( 1 + $rs ) ), 2 );
	}

	/**
	 * MACD (12/26/9): line, signal and histogram series.
	 *
	 * @param float[] $values Close prices.
	 * @return array{macd:array<int,?float>,signal:array<int,?float>,hist:array<int,?float>}
	 */
	public static function macd( array $values ): array {
		$ema12  = self::ema( $values, 12 );
		$ema26  = self::ema( $values, 26 );
		$macd   = array_fill( 0, count( $values ), null );
		$clean  = array();
		$idxMap = array();

		foreach ( $macd as $i => $_ ) {
			if ( null !== $ema12[ $i ] && null !== $ema26[ $i ] ) {
				$macd[ $i ] = round( $ema12[ $i ] - $ema26[ $i ], 4 );
				$clean[]    = $macd[ $i ];
				$idxMap[]   = $i;
			}
		}

		$signalRaw = self::ema( $clean, 9 );
		$signal    = array_fill( 0, count( $values ), null );
		$hist      = array_fill( 0, count( $values ), null );

		foreach ( $signalRaw as $j => $s ) {
			if ( null === $s || ! isset( $idxMap[ $j ] ) ) {
				continue;
			}
			$i = $idxMap[ $j ];
			$signal[ $i ] = $s;
			$hist[ $i ]   = round( ( $macd[ $i ] ?? 0 ) - $s, 4 );
		}

		return array(
			'macd'   => $macd,
			'signal' => $signal,
			'hist'   => $hist,
		);
	}

	/**
	 * Bollinger Bands (20, 2).
	 *
	 * @param float[] $values Close prices.
	 * @param int     $period Window.
	 * @param float   $mult   Std-dev multiplier.
	 * @return array{upper:array<int,?float>,middle:array<int,?float>,lower:array<int,?float>}
	 */
	public static function bollinger( array $values, int $period = 20, float $mult = 2.0 ): array {
		$out = array(
			'upper'  => array_fill( 0, count( $values ), null ),
			'middle' => array_fill( 0, count( $values ), null ),
			'lower'  => array_fill( 0, count( $values ), null ),
		);

		if ( count( $values ) < $period ) {
			return $out;
		}

		for ( $i = $period - 1; $i < count( $values ); $i++ ) {
			$slice = array_slice( $values, $i - $period + 1, $period );
			$mean  = array_sum( $slice ) / $period;
			$var   = 0.0;

			foreach ( $slice as $v ) {
				$var += ( $v - $mean ) ** 2;
			}

			$sd = sqrt( $var / $period );

			$out['middle'][ $i ] = round( $mean, 4 );
			$out['upper'][ $i ]  = round( $mean + $mult * $sd, 4 );
			$out['lower'][ $i ]  = round( $mean - $mult * $sd, 4 );
		}

		return $out;
	}

	/**
	 * VWAP series (session-approximated with a rolling 20-bar window when
	 * true session anchors are unavailable).
	 *
	 * @param array[] $candles Candles with high, low, close, volume.
	 * @return array<int,?float>
	 */
	public static function vwap( array $candles ): array {
		$out = array_fill( 0, count( $candles ), null );

		$pv = 0.0;
		$vol = 0.0;
		$window = 20;

		foreach ( $candles as $i => $c ) {
			$typical = ( (float) $c['high'] + (float) $c['low'] + (float) $c['close'] ) / 3;
			$v       = max( 1, (int) $c['volume'] );

			$pv  += $typical * $v;
			$vol += $v;

			if ( $i >= $window ) {
				$old = $candles[ $i - $window ];
				$oldTypical = ( (float) $old['high'] + (float) $old['low'] + (float) $old['close'] ) / 3;
				$oldVol     = max( 1, (int) $old['volume'] );
				$pv  -= $oldTypical * $oldVol;
				$vol -= $oldVol;
			}

			if ( $vol > 0 ) {
				$out[ $i ] = round( $pv / $vol, 4 );
			}
		}

		return $out;
	}

	/**
	 * Stochastic Oscillator (%K, %D).
	 *
	 * @param array[] $candles Candles.
	 * @param int     $period  %K window.
	 * @param int     $smoothD %D smoothing.
	 * @return array{k:array<int,?float>,d:array<int,?float>}
	 */
	public static function stochastic( array $candles, int $period = 14, int $smoothD = 3 ): array {
		$kRaw = array_fill( 0, count( $candles ), null );

		foreach ( $candles as $i => $c ) {
			if ( $i < $period - 1 ) {
				continue;
			}
			$slice = array_slice( $candles, $i - $period + 1, $period );
			$hh = max( array_map( static fn ( array $x ): float => (float) $x['high'], $slice ) );
			$ll = min( array_map( static fn ( array $x ): float => (float) $x['low'], $slice ) );
			if ( $hh - $ll <= 0 ) {
				$kRaw[ $i ] = 50.0;
				continue;
			}
			$kRaw[ $i ] = round( ( ( (float) $c['close'] - $ll ) / ( $hh - $ll ) ) * 100, 2 );
		}

		$clean = array();
		$idx   = array();
		foreach ( $kRaw as $i => $v ) {
			if ( null !== $v ) {
				$clean[] = $v;
				$idx[]   = $i;
			}
		}

		$dSm  = self::sma( $clean, $smoothD );
		$k    = array_fill( 0, count( $candles ), null );
		$d    = array_fill( 0, count( $candles ), null );

		foreach ( $idx as $j => $i ) {
			$k[ $i ] = $kRaw[ $i ];
			if ( isset( $dSm[ $j ] ) && null !== $dSm[ $j ] ) {
				$d[ $i ] = $dSm[ $j ];
			}
		}

		return array(
			'k' => $k,
			'd' => $d,
		);
	}

	/**
	 * Latest non-null value of a series.
	 *
	 * @param array<int,?float> $series Series.
	 * @return float|null
	 */
	public static function last( array $series ): ?float {
		for ( $i = count( $series ) - 1; $i >= 0; $i-- ) {
			if ( null !== $series[ $i ] ) {
				return (float) $series[ $i ];
			}
		}
		return null;
	}

	/**
	 * Value N bars from the end.
	 *
	 * @param array<int,?float> $series Series.
	 * @param int               $back   Bars back.
	 * @return float|null
	 */
	public static function nth_from_last( array $series, int $back ): ?float {
		$idx = count( $series ) - 1 - $back;
		return ( $idx >= 0 && null !== $series[ $idx ] ) ? (float) $series[ $idx ] : null;
	}

	/**
	 * Performance over N most recent candles (percentage).
	 *
	 * @param float[] $closes Close prices.
	 * @param int     $bars   Bars back.
	 * @return float|null
	 */
	public static function perf( array $closes, int $bars ): ?float {
		$n = count( $closes );
		if ( $n <= $bars ) {
			return null;
		}
		$then = (float) $closes[ $n - 1 - $bars ];
		$now  = (float) $closes[ $n - 1 ];
		if ( $then <= 0 ) {
			return null;
		}
		return round( ( ( $now - $then ) / $then ) * 100, 2 );
	}
}
