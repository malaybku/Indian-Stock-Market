<?php
/**
 * Rule-based research signal engine.
 *
 * IMPORTANT: These are transparent, deterministic, rule-based assessments of
 * the price/fundamental data available to the plugin. They are NOT stock
 * recommendations, NOT SEBI-registered investment advice and carry no promise
 * of performance. Every output includes its methodology, data timestamp and
 * the exact reasons that produced the verdict.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Research signal generator.
 */
final class ISM_Signals {

	/**
	 * Disclaimer appended to every signal payload.
	 *
	 * @return string
	 */
	public static function disclaimer(): string {
		return __( 'Automated, rule-based research output generated from the price and fundamental data configured in this plugin. It is not a recommendation to buy or sell, is not investment advice, and is not issued by a SEBI-registered investment adviser or research analyst. Market investments carry risk of loss. Consult a SEBI-registered adviser before acting.', 'indian-stock-market-live-dashboard' );
	}

	/**
	 * Methodology description (also shown in the UI).
	 *
	 * @return array
	 */
	public static function methodology(): array {
		return array(
			__( 'Trend (30%): price vs 20/50/200-day SMAs and their ordering.', 'indian-stock-market-live-dashboard' ),
			__( 'Momentum (25%): 1-month price performance and MACD line vs signal.', 'indian-stock-market-live-dashboard' ),
			__( 'Oscillators (25%): RSI(14) zone and Stochastic %K vs %D.', 'indian-stock-market-live-dashboard' ),
			__( 'Position & volume (20%): distance from 52-week high/low and volume vs recent average.', 'indian-stock-market-live-dashboard' ),
			__( 'The weighted score maps to: >= 60 Strong Buy bias, 20..60 Buy bias, -20..20 Hold, <= -20 Sell bias, <= -60 Strong Sell bias.', 'indian-stock-market-live-dashboard' ),
		);
	}

	/**
	 * Generate (or fetch cached) signal for a symbol.
	 *
	 * @param string $symbol Symbol.
	 * @param bool   $refresh Recompute.
	 * @return array|null
	 */
	public static function for_symbol( string $symbol, bool $refresh = false ): ?array {
		$symbol = ISM_Helpers::clean_symbol( $symbol );
		if ( '' === $symbol ) {
			return null;
		}

		if ( ! $refresh ) {
			$stored = ISM_Repository::get_signal( $symbol );
			if ( $stored && is_array( $stored['payload'] ) ) {
				return $stored['payload'];
			}
		}

		$signal = self::compute( $symbol );

		if ( $signal ) {
			ISM_Repository::save_signal( $symbol, $signal );
		}

		return $signal;
	}

	/**
	 * Compute the signal from actual data.
	 *
	 * @param string $symbol Symbol.
	 * @return array|null Null when there is not enough data — never a guess.
	 */
	public static function compute( string $symbol ): ?array {
		$quote = ISM_Provider_Registry::quotes( array( $symbol ) );
		$quote = $quote['quotes'][0] ?? null;

		if ( ! $quote || ! (float) $quote['price'] ) {
			return null;
		}

		$history = ISM_Provider_Registry::history( $symbol, '1d', '1Y' );
		$candles = $history['candles'] ?? array();

		if ( count( $candles ) < 60 ) {
			return null; // Require at least ~3 months of data for a defensible rule output.
		}

		$closes = array_map( static fn ( array $c ): float => (float) $c['close'], $candles );
		$price  = (float) $quote['price'];

		$sma20   = ISM_Indicators::last( ISM_Indicators::sma( $closes, 20 ) );
		$sma50   = ISM_Indicators::last( ISM_Indicators::sma( $closes, 50 ) );
		$sma200  = count( $closes ) >= 200 ? ISM_Indicators::last( ISM_Indicators::sma( $closes, 200 ) ) : null;
		$rsi14   = ISM_Indicators::last( ISM_Indicators::rsi( $closes, 14 ) );
		$macd    = ISM_Indicators::macd( $closes );
		$macdLine   = ISM_Indicators::last( $macd['macd'] );
		$macdSignal = ISM_Indicators::last( $macd['signal'] );
		$stoch   = ISM_Indicators::stochastic( $candles );
		$k       = ISM_Indicators::last( $stoch['k'] );
		$d       = ISM_Indicators::last( $stoch['d'] );

		$perf1m  = ISM_Indicators::perf( $closes, 21 );
		$perf3m  = ISM_Indicators::perf( $closes, 63 );

		$high52  = (float) ( $quote['week52_high'] ?? 0 );
		$low52   = (float) ( $quote['week52_low'] ?? 0 );

		if ( $high52 <= 0 && count( $candles ) >= 200 ) {
			$high52 = max( array_map( static fn ( array $c ): float => (float) $c['high'], array_slice( $candles, -250 ) ) );
			$low52  = min( array_map( static fn ( array $c ): float => (float) $c['low'], array_slice( $candles, -250 ) ) );
		}

		$weights = (array) ISM_Helpers::setting( 'signal_weights', array() );
		$wTrend  = (float) ( $weights['trend'] ?? 30 );
		$wMom    = (float) ( $weights['momentum'] ?? 25 );
		$wOsc    = (float) ( $weights['oscillators'] ?? 25 );
		$wPos    = (float) ( $weights['volume_52w'] ?? 20 );

		$reasons  = array();
		$support  = array();
		$resist   = array();

		// ---- Trend block ------------------------------------------------------
		$trendScore = 0.0;
		$trendParts = 0;

		if ( $sma20 ) {
			$trendParts++;
			$diff = ( ( $price - $sma20 ) / $sma20 ) * 100;
			$trendScore += ismd_clamp( $diff / 5, -1, 1 );
			$reasons[] = array(
				'label' => __( 'Price vs 20-day SMA', 'indian-stock-market-live-dashboard' ),
				'value' => sprintf( '%s vs %s (%+.1f%%)', ISM_Helpers::money( $price ), ISM_Helpers::money( $sma20 ), $diff ),
				'bias'  => $diff >= 0 ? 'bullish' : 'bearish',
			);
		}

		if ( $sma50 ) {
			$trendParts++;
			$diff = ( ( $price - $sma50 ) / $sma50 ) * 100;
			$trendScore += ismd_clamp( $diff / 8, -1, 1 );
			$reasons[] = array(
				'label' => __( 'Price vs 50-day SMA', 'indian-stock-market-live-dashboard' ),
				'value' => sprintf( '%s vs %s (%+.1f%%)', ISM_Helpers::money( $price ), ISM_Helpers::money( $sma50 ), $diff ),
				'bias'  => $diff >= 0 ? 'bullish' : 'bearish',
			);
		}

		if ( $sma200 ) {
			$trendParts++;
			$diff = ( ( $price - $sma200 ) / $sma200 ) * 100;
			$trendScore += ismd_clamp( $diff / 12, -1, 1 );
			$reasons[] = array(
				'label' => __( 'Price vs 200-day SMA', 'indian-stock-market-live-dashboard' ),
				'value' => sprintf( '%s vs %s (%+.1f%%)', ISM_Helpers::money( $price ), ISM_Helpers::money( $sma200 ), $diff ),
				'bias'  => $diff >= 0 ? 'bullish' : 'bearish',
			);
		}

		if ( $sma20 && $sma50 ) {
			$cross = $sma20 > $sma50;
			$trendScore += $cross ? 0.5 : -0.5;
			$reasons[] = array(
				'label' => __( 'SMA 20/50 crossover', 'indian-stock-market-live-dashboard' ),
				'value' => $cross ? __( '20-day SMA above 50-day SMA (golden configuration)', 'indian-stock-market-live-dashboard' ) : __( '20-day SMA below 50-day SMA (death configuration)', 'indian-stock-market-live-dashboard' ),
				'bias'  => $cross ? 'bullish' : 'bearish',
			);
		}

		$trendNorm = $trendParts ? $trendScore / $trendParts : 0.0;

		// ---- Momentum block ---------------------------------------------------
		$momScore = 0.0;
		$momParts = 0;

		if ( null !== $perf1m ) {
			$momParts++;
			$momScore += ismd_clamp( $perf1m / 10, -1, 1 );
			$reasons[] = array(
				'label' => __( '1-month performance', 'indian-stock-market-live-dashboard' ),
				'value' => sprintf( '%+.1f%%', $perf1m ),
				'bias'  => $perf1m >= 0 ? 'bullish' : 'bearish',
			);
		}

		if ( null !== $macdLine && null !== $macdSignal ) {
			$momParts++;
			$above = $macdLine > $macdSignal;
			$momScore += $above ? 1 : -1;
			$reasons[] = array(
				'label' => __( 'MACD (12,26,9)', 'indian-stock-market-live-dashboard' ),
				'value' => $above ? __( 'MACD above signal line', 'indian-stock-market-live-dashboard' ) : __( 'MACD below signal line', 'indian-stock-market-live-dashboard' ),
				'bias'  => $above ? 'bullish' : 'bearish',
			);
		}

		$momNorm = $momParts ? $momScore / $momParts : 0.0;

		// ---- Oscillator block -------------------------------------------------
		$oscScore = 0.0;
		$oscParts = 0;

		if ( null !== $rsi14 ) {
			$oscParts++;
			if ( $rsi14 <= 30 ) {
				$oscScore += 1; // Oversold — mean-reversion upside.
			} elseif ( $rsi14 >= 70 ) {
				$oscScore += -1; // Overbought — stretched.
			} else {
				$oscScore += ( $rsi14 - 50 ) / 40;
			}
			$reasons[] = array(
				'label' => __( 'RSI (14)', 'indian-stock-market-live-dashboard' ),
				'value' => sprintf( '%.1f — %s', $rsi14, $rsi14 <= 30 ? __( 'oversold zone', 'indian-stock-market-live-dashboard' ) : ( $rsi14 >= 70 ? __( 'overbought zone', 'indian-stock-market-live-dashboard' ) : __( 'neutral zone', 'indian-stock-market-live-dashboard' ) ) ),
				'bias'  => $rsi14 <= 30 ? 'bullish' : ( $rsi14 >= 70 ? 'bearish' : 'neutral' ),
			);
		}

		if ( null !== $k && null !== $d ) {
			$oscParts++;
			$above = $k > $d;
			$oscScore += $above ? 0.5 : -0.5;
			$reasons[] = array(
				'label' => __( 'Stochastic (14,3)', 'indian-stock-market-live-dashboard' ),
				'value' => sprintf( '%%K %.1f / %%D %.1f — %s', $k, $d, $above ? __( '%K above %D', 'indian-stock-market-live-dashboard' ) : __( '%K below %D', 'indian-stock-market-live-dashboard' ) ),
				'bias'  => $above ? 'bullish' : 'bearish',
			);
		}

		$oscNorm = $oscParts ? $oscScore / $oscParts : 0.0;

		// ---- Position / 52-week block ------------------------------------------
		$posScore = 0.0;
		$posParts = 0;

		if ( $high52 > 0 && $low52 > 0 && $high52 > $low52 ) {
			$posParts++;
			$pos = ( $price - $low52 ) / ( $high52 - $low52 );

			if ( $pos >= 0.95 ) {
				$posScore += -0.25; // Near high: momentum intact but limited headroom.
			} elseif ( $pos <= 0.15 ) {
				$posScore += -0.5; // Near low: persistent weakness.
			} else {
				$posScore += ( $pos - 0.5 ) * 0.8;
			}

			$reasons[] = array(
				'label' => __( '52-week range position', 'indian-stock-market-live-dashboard' ),
				'value' => sprintf( '%.0f%% of the 52w range (%s – %s)', $pos * 100, ISM_Helpers::money( $low52 ), ISM_Helpers::money( $high52 ) ),
				'bias'  => $pos > 0.6 ? 'bullish' : ( $pos < 0.4 ? 'bearish' : 'neutral' ),
			);

			$resist[] = round( $high52, 2 );
			$support[] = round( $low52, 2 );
		}

		$volumes = array_map( static fn ( array $c ): int => (int) $c['volume'], $candles );
		$recentVol = array_sum( array_slice( $volumes, -10 ) ) / max( 1, min( 10, count( $volumes ) ) );
		$avgVol    = array_sum( array_slice( $volumes, -60 ) ) / max( 1, min( 60, count( $volumes ) ) );

		if ( $avgVol > 0 ) {
			$posParts++;
			$volRatio = $recentVol / $avgVol;
			$posScore += ismd_clamp( ( $volRatio - 1 ) * 0.5, -0.5, 0.5 );
			$reasons[] = array(
				'label' => __( 'Volume vs 60-day average', 'indian-stock-market-live-dashboard' ),
				'value' => sprintf( '%.1fx recent 10-day vs 60-day average', $volRatio ),
				'bias'  => $volRatio > 1.2 ? 'bullish' : ( $volRatio < 0.7 ? 'bearish' : 'neutral' ),
			);
		}

		$posNorm = $posParts ? $posScore / $posParts : 0.0;

		// ---- Weighted score ----------------------------------------------------
		$score = $trendNorm * $wTrend + $momNorm * $wMom + $oscNorm * $wOsc + $posNorm * $wPos;

		$verdict = match ( true ) {
			$score >= 60  => 'STRONG_BUY',
			$score >= 20  => 'BUY',
			$score > -20  => 'HOLD',
			$score > -60  => 'SELL',
			default       => 'STRONG_SELL',
		};

		$trend = match ( true ) {
			$score >= 20  => 'bullish',
			$score > -20  => 'neutral',
			default       => 'bearish',
		};

		// Support/resistance from recent swing levels.
		$recentLows  = array_map( static fn ( array $c ): float => (float) $c['low'], array_slice( $candles, -20 ) );
		$recentHighs = array_map( static fn ( array $c ): float => (float) $c['high'], array_slice( $candles, -20 ) );
		$support[]   = round( min( $recentLows ), 2 );
		$resist[]    = round( max( $recentHighs ), 2 );
		$support     = array_values( array_unique( array_filter( $support, static fn ( float $v ): bool => $v < $price ) ) );
		$resist      = array_values( array_unique( array_filter( $resist, static fn ( float $v ): bool => $v > $price ) ) );
		sort( $support );
		sort( $resist );

		$risks = array();
		if ( null !== $rsi14 && $rsi14 >= 70 ) {
			$risks[] = __( 'RSI in overbought territory — short-term pullback risk.', 'indian-stock-market-live-dashboard' );
		}
		if ( null !== $rsi14 && $rsi14 <= 30 ) {
			$risks[] = __( 'RSI in oversold territory — falling-knife risk if the downtrend continues.', 'indian-stock-market-live-dashboard' );
		}
		if ( $sma200 && $price < $sma200 ) {
			$risks[] = __( 'Price below the 200-day SMA — long-term trend is weak.', 'indian-stock-market-live-dashboard' );
		}
		if ( $avgVol > 0 && ( $recentVol / $avgVol ) > 2.5 && $perf1m !== null && $perf1m < 0 ) {
			$risks[] = __( 'Unusually heavy volume on a declining price — distribution risk.', 'indian-stock-market-live-dashboard' );
		}
		if ( $low52 > 0 && $high52 > 0 && $price > 0 && ( ( $high52 - $price ) / $high52 ) < 0.05 ) {
			$risks[] = __( 'Trading within 5% of the 52-week high — limited short-term headroom.', 'indian-stock-market-live-dashboard' );
		}

		return array(
			'symbol'       => $symbol,
			'verdict'      => $verdict,
			'verdict_label' => self::verdict_label( $verdict ),
			'score'        => round( $score, 1 ),
			'score_min'    => -100,
			'score_max'    => 100,
			'trend'        => $trend,
			'price'        => $price,
			'reasons'      => $reasons,
			'support'      => $support,
			'resistance'   => $resist,
			'risks'        => $risks,
			'upside_scenario' => $resist ? sprintf( __( 'A move above %s (first resistance) would strengthen the bullish case.', 'indian-stock-market-live-dashboard' ), ISM_Helpers::money( $resist[0] ) ) : null,
			'downside_scenario' => $support ? sprintf( __( 'A close below %s (first support) would invalidate the bullish case.', 'indian-stock-market-live-dashboard' ), ISM_Helpers::money( $support[0] ) ) : null,
			'components'   => array(
				'trend'    => round( $trendNorm * 100, 1 ),
				'momentum' => round( $momNorm * 100, 1 ),
				'oscillators' => round( $oscNorm * 100, 1 ),
				'position' => round( $posNorm * 100, 1 ),
			),
			'methodology'  => self::methodology(),
			'data_source'  => $history['source'] ?? '',
			'data_attribution' => $history['attribution'] ?? '',
			'generated_at' => current_time( 'mysql' ),
			'disclaimer'   => self::disclaimer(),
		);
	}

	/**
	 * Verdict display label.
	 *
	 * @param string $verdict Verdict key.
	 * @return string
	 */
	public static function verdict_label( string $verdict ): string {
		return match ( $verdict ) {
			'STRONG_BUY' => __( 'Strong Buy (rule-based)', 'indian-stock-market-live-dashboard' ),
			'BUY'        => __( 'Buy (rule-based)', 'indian-stock-market-live-dashboard' ),
			'SELL'       => __( 'Sell (rule-based)', 'indian-stock-market-live-dashboard' ),
			'STRONG_SELL' => __( 'Strong Sell (rule-based)', 'indian-stock-market-live-dashboard' ),
			default      => __( 'Hold (rule-based)', 'indian-stock-market-live-dashboard' ),
		};
	}
}

if ( ! function_exists( 'ismd_clamp' ) ) {
	/**
	 * Clamp helper.
	 *
	 * @param float $v   Value.
	 * @param float $min Minimum.
	 * @param float $max Maximum.
	 * @return float
	 */
	function ismd_clamp( float $v, float $min, float $max ): float {
		return max( $min, min( $max, $v ) );
	}
}
