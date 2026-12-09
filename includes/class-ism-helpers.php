<?php
/**
 * Shared helpers: settings, formatting, market status (IST), rate limiting.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Utility helpers used across the plugin.
 */
final class ISM_Helpers {

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function default_settings(): array {
		return array(
			'active_provider'         => 'demo',
			'fallback_providers'      => array( 'demo' ),
			'quotes_refresh_frontend' => 30,
			'quotes_ttl'              => 30,
			'history_ttl'             => 900,
			'news_ttl'                => 900,
			'frontend_theme'          => 'auto',
			'show_data_badge'         => 'yes',
			'remove_data_on_uninstall'=> 'no',
			'cron_quotes'             => 'ismd_1min',
			'cron_history'            => 'hourly',
			'cron_news'               => 'ismd_30min',
			'retry_attempts'          => 2,
			'request_timeout'         => 12,
			'http_rate_limit'         => 60,
			'provider_api_keys'       => array(),
			'provider_options'        => array(),
			'signal_weights'          => array(
				'trend'          => 30,
				'momentum'       => 25,
				'oscillators'    => 25,
				'volume_52w'     => 20,
			),
			'signal_cache_hours'      => 6,
			'news_items'              => 15,
			'news_rss_feeds'          => '',
			'screener_page_size'      => 25,
		);
	}

	/**
	 * All settings merged over defaults.
	 *
	 * @return array
	 */
	public static function settings(): array {
		$saved = get_option( 'ismd_settings', array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_replace_recursive( self::default_settings(), $saved );
	}

	/**
	 * Single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function setting( string $key, $default = null ) {
		$settings = self::settings();
		return $settings[ $key ] ?? $default;
	}

	/**
	 * Persist settings (partial merge).
	 *
	 * @param array $partial Values to save.
	 */
	public static function save_settings( array $partial ): void {
		$merged = array_replace_recursive( self::settings(), $partial );
		update_option( 'ismd_settings', $merged, false );
	}

	/**
	 * Number of days/rows for a history range label.
	 *
	 * @param string $range Range key (1D, 5D, 1M, 3M, 6M, 1Y, 3Y, 5Y, MAX).
	 * @return int Days.
	 */
	public static function range_days( string $range ): int {
		return match ( strtoupper( $range ) ) {
			'1D'    => 1,
			'5D'    => 5,
			'1M'    => 30,
			'3M'    => 92,
			'6M'    => 183,
			'1Y'    => 365,
			'3Y'    => 365 * 3,
			'5Y'    => 365 * 5,
			'MAX'   => 365 * 20,
			default => 92,
		};
	}

	/**
	 * Default interval for a range.
	 *
	 * @param string $range Range key.
	 * @return string
	 */
	public static function range_interval( string $range ): string {
		return match ( strtoupper( $range ) ) {
			'1D'    => '5m',
			'5D'    => '15m',
			'1M'    => '1d',
			default => '1d',
		};
	}

	/**
	 * Is the Indian market currently open (regular session)?
	 *
	 * @return array{open:bool,phase:string,label:string,next_change:string}
	 */
	public static function market_status(): array {
		$ist = new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Kolkata' ) );
		$dow = (int) $ist->format( 'N' );
		$t   = (int) $ist->format( 'Hi' );

		$open = false;
		$phase = 'closed';
		$label = __( 'Market Closed', 'indian-stock-market-live-dashboard' );

		if ( $dow <= 5 ) {
			if ( $t >= 900 && $t < 915 ) {
				$phase = 'preopen';
				$label = __( 'Pre-Open Session', 'indian-stock-market-live-dashboard' );
			} elseif ( $t >= 915 && $t <= 1530 ) {
				$open   = true;
				$phase  = 'open';
				$label  = __( 'Market Open', 'indian-stock-market-live-dashboard' );
			} elseif ( $t > 1530 && $t <= 1600 ) {
				$phase = 'closing';
				$label = __( 'Post-Close Session', 'indian-stock-market-live-dashboard' );
			}
		}

		return array(
			'open'        => $open,
			'phase'       => $phase,
			'label'       => $label,
			'ist_time'    => $ist->format( 'H:i:s' ),
			'ist_date'    => $ist->format( 'D, d M Y' ),
			'next_change' => $open ? '15:30 IST' : '09:15 IST',
			'timestamp'   => time(),
		);
	}

	/**
	 * Public rate limiting keyed by IP.
	 *
	 * @param string $bucket Bucket name.
	 * @param int    $limit  Requests per minute.
	 * @return bool True when allowed.
	 */
	public static function rate_ok( string $bucket, int $limit = 60 ): bool {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
		$key = 'rl_' . $bucket . '_' . md5( $ip );
		$now = time();
		$win = (array) ( get_transient( $key ) ?: array( 'start' => $now, 'count' => 0 ) );

		if ( $now - (int) $win['start'] >= 60 ) {
			$win = array( 'start' => $now, 'count' => 0 );
		}

		if ( (int) $win['count'] >= $limit ) {
			return false;
		}

		$win['count']++;
		set_transient( $key, $win, 120 );

		return true;
	}

	/**
	 * Format INR price with Indian digit grouping.
	 *
	 * @param float|null $value      Value.
	 * @param int        $decimals   Decimals.
	 * @return string
	 */
	public static function money( ?float $value, int $decimals = 2 ): string {
		if ( null === $value ) {
			return '—';
		}
		return '₹' . number_format( $value, $decimals, '.', ',' );
	}

	/**
	 * Format large numbers in Indian units (K / L / Cr).
	 *
	 * @param float|null $value Value.
	 * @return string
	 */
	public static function compact( ?float $value ): string {
		if ( null === $value ) {
			return '—';
		}
		$abs = abs( $value );
		if ( $abs >= 1e7 ) {
			return number_format( $value / 1e7, 2 ) . ' Cr';
		}
		if ( $abs >= 1e5 ) {
			return number_format( $value / 1e5, 2 ) . ' L';
		}
		if ( $abs >= 1e3 ) {
			return number_format( $value / 1e3, 1 ) . ' K';
		}
		return (string) round( $value );
	}

	/**
	 * Sign class for CSS.
	 *
	 * @param float $change Change value.
	 * @return string up|down|flat
	 */
	public static function sign_class( float $change ): string {
		if ( $change > 0.0001 ) {
			return 'up';
		}
		if ( $change < -0.0001 ) {
			return 'down';
		}
		return 'flat';
	}

	/**
	 * Sanitized symbol key (uppercase, exchange-safe characters).
	 *
	 * @param string $symbol Raw symbol.
	 * @return string
	 */
	public static function clean_symbol( string $symbol ): string {
		$symbol = strtoupper( trim( $symbol ) );
		return preg_replace( '/[^A-Z0-9\-& .]/', '', $symbol ) ?? '';
	}

	/**
	 * Stock page permalink (detail page set in settings; falls back to query var).
	 *
	 * @param string $symbol Symbol.
	 * @return string
	 */
	public static function stock_url( string $symbol ): string {
		$page_id = (int) get_option( 'ismd_stock_page_id', 0 );
		if ( $page_id && get_post( $page_id ) ) {
			return add_query_arg( 'symbol', rawurlencode( $symbol ), get_permalink( $page_id ) );
		}
		return add_query_arg( array( 'ism_stock' => rawurlencode( $symbol ) ), home_url( '/' ) );
	}

	/**
	 * Current symbol requested on a stock detail page.
	 *
	 * @return string
	 */
	public static function current_symbol(): string {
		$symbol = isset( $_GET['symbol'] ) ? sanitize_text_field( wp_unslash( $_GET['symbol'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $symbol && isset( $_GET['ism_stock'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$symbol = sanitize_text_field( wp_unslash( $_GET['ism_stock'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		return self::clean_symbol( $symbol );
	}

	/**
	 * Company logo (letter-mark fallback). Providers rarely supply logos for NSE.
	 *
	 * @param string $symbol Symbol.
	 * @param string $name   Company name.
	 * @return string HTML.
	 */
	public static function logo_html( string $symbol, string $name ): string {
		$letter   = mb_substr( trim( $name ) !== '' ? trim( $name ) : $symbol, 0, 1 );
		return '<span class="ismd-logo" aria-hidden="true">' . esc_html( strtoupper( $letter ) ) . '</span>';
	}
}
