<?php
/**
 * Background synchronization: WP Cron jobs for quotes, history and news.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Cron-driven data sync.
 */
final class ISM_Updater {

	/**
	 * Register cron schedules and hooks.
	 */
	public static function init(): void {
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) );

		add_action( 'ismd_quotes_sync', array( self::class, 'sync_quotes' ) );
		add_action( 'ismd_history_sync', array( self::class, 'sync_history' ) );
		add_action( 'ismd_news_sync', array( self::class, 'sync_news' ) );
	}

	/**
	 * Custom schedules.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function schedules( array $schedules ): array {
		$schedules['ismd_1min']  = array(
			'interval' => MINUTE_IN_SECONDS,
			'display'  => __( 'Every minute (ISM Dashboard)', 'indian-stock-market-live-dashboard' ),
		);
		$schedules['ismd_5min']  = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 5 minutes (ISM Dashboard)', 'indian-stock-market-live-dashboard' ),
		);
		$schedules['ismd_15min'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes (ISM Dashboard)', 'indian-stock-market-live-dashboard' ),
		);
		$schedules['ismd_30min'] = array(
			'interval' => 30 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 30 minutes (ISM Dashboard)', 'indian-stock-market-live-dashboard' ),
		);

		return $schedules;
	}

	/**
	 * Symbols that should always be refreshed: tracked + all watchlist symbols.
	 *
	 * @return string[]
	 */
	public static function tracked_symbols(): array {
		global $wpdb;

		$symbols = array();

		foreach ( ISM_Repository::stocks( array( 'track' => true, 'limit' => 500 ) ) as $row ) {
			$symbols[] = $row['symbol'];
		}

		$table = $wpdb->prefix . 'ism_watchlists';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows  = $wpdb->get_col( "SELECT symbols FROM {$table} LIMIT 500" );

		foreach ( $rows ?: array() as $list ) {
			foreach ( explode( ',', (string) $list ) as $sym ) {
				$clean = ISM_Helpers::clean_symbol( $sym );
				if ( '' !== $clean ) {
					$symbols[] = $clean;
				}
			}
		}

		$alerts = $wpdb->prefix . 'ism_alerts';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows   = $wpdb->get_col( "SELECT DISTINCT symbol FROM {$alerts} WHERE status = 'active' LIMIT 500" );

		foreach ( $rows ?: array() as $sym ) {
			$clean = ISM_Helpers::clean_symbol( $sym );
			if ( '' !== $clean ) {
				$symbols[] = $clean;
			}
		}

		return array_values( array_unique( array_filter( $symbols ) ) );
	}

	/**
	 * Refresh quotes for tracked symbols (cron + manual).
	 *
	 * @return int Rows updated.
	 */
	public static function sync_quotes(): int {
		$symbols = self::tracked_symbols();

		if ( ! $symbols ) {
			return 0;
		}

		$res = ISM_Provider_Registry::quotes( $symbols, true );

		if ( ! empty( $res['quotes'] ) ) {
			ISM_Repository::evaluate_alerts();
		}

		return count( $res['quotes'] );
	}

	/**
	 * Refresh daily history for tracked symbols (chunked per run).
	 *
	 * @return int Symbols processed.
	 */
	public static function sync_history(): int {
		$offset  = (int) get_option( 'ismd_history_cursor', 0 );
		$symbols = self::tracked_symbols();

		if ( ! $symbols ) {
			return 0;
		}

		if ( $offset >= count( $symbols ) ) {
			$offset = 0;
		}

		$batch = array_slice( $symbols, $offset, 5 );

		foreach ( $batch as $symbol ) {
			ISM_Provider_Registry::history( $symbol, '1d', '1Y' );
		}

		update_option( 'ismd_history_cursor', $offset + count( $batch ), false );
		update_option( 'ismd_last_history_sync', current_time( 'mysql' ), false );

		return count( $batch );
	}

	/**
	 * Refresh market news.
	 *
	 * @return int Items stored.
	 */
	public static function sync_news(): int {
		$items = ISM_News::sync( null );
		ISM_Repository::trim_logs();
		return $items;
	}

	/**
	 * Reschedule cron events to match settings.
	 */
	public static function reschedule(): void {
		wp_clear_scheduled_hook( 'ismd_quotes_sync' );
		wp_clear_scheduled_hook( 'ismd_history_sync' );
		wp_clear_scheduled_hook( 'ismd_news_sync' );

		$quotes  = (string) ISM_Helpers::setting( 'cron_quotes', 'ismd_1min' );
		$history = (string) ISM_Helpers::setting( 'cron_history', 'hourly' );
		$news    = (string) ISM_Helpers::setting( 'cron_news', 'ismd_30min' );

		wp_schedule_event( time() + 30, $quotes, 'ismd_quotes_sync' );
		wp_schedule_event( time() + 120, $history, 'ismd_history_sync' );
		wp_schedule_event( time() + 180, $news, 'ismd_news_sync' );
	}

	/**
	 * Last successful update timestamps.
	 *
	 * @return array
	 */
	public static function last_syncs(): array {
		return array(
			'quotes'  => (string) get_option( 'ismd_last_quotes_sync', '' ),
			'history' => (string) get_option( 'ismd_last_history_sync', '' ),
			'news'    => (string) get_option( 'ismd_last_news_sync', '' ),
		);
	}
}
