<?php
/**
 * Activation, database schema and upgrade routines.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Handles table creation via dbDelta, seed data and cron scheduling.
 */
final class ISM_Install {

	/**
	 * Plugin activation.
	 */
	public static function activate(): void {
		self::create_tables();
		self::seed();
		update_option( 'ismd_db_version', ISMD_DB_VERSION, false );

		if ( ! get_option( 'ismd_settings' ) ) {
			update_option( 'ismd_settings', ISM_Helpers::default_settings(), false );
		}

		wp_schedule_event( time() + 60, 'ismd_1min', 'ismd_quotes_sync' );
		wp_schedule_event( time() + 300, 'hourly', 'ismd_history_sync' );
		wp_schedule_event( time() + 420, 'ismd_30min', 'ismd_news_sync' );

		self::create_pages();
	}

	/**
	 * Create the dashboard and stock detail pages once.
	 */
	public static function create_pages(): void {
		$pages = array(
			'ismd_dashboard_page_id' => array(
				'title'   => __( 'Market Dashboard', 'indian-stock-market-live-dashboard' ),
				'content' => '[ism_market_dashboard]',
			),
			'ismd_stock_page_id'     => array(
				'title'   => __( 'Stock Details', 'indian-stock-market-live-dashboard' ),
				'content' => '[ism_stock_details]',
			),
		);

		foreach ( $pages as $option => $page ) {
			$existing = (int) get_option( $option, 0 );

			if ( $existing && get_post( $existing ) ) {
				continue;
			}

			$page_id = wp_insert_post(
				array(
					'post_title'   => $page['title'],
					'post_content' => $page['content'],
					'post_status'  => 'publish',
					'post_type'    => 'page',
				),
				true
			);

			if ( ! is_wp_error( $page_id ) ) {
				update_option( $option, $page_id, false );
			}
		}
	}

	/**
	 * Plugin deactivation: clear scheduled events only (keep cached data).
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'ismd_quotes_sync' );
		wp_clear_scheduled_hook( 'ismd_history_sync' );
		wp_clear_scheduled_hook( 'ismd_news_sync' );
	}

	/**
	 * Run upgrades when the stored DB version lags behind.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'ismd_db_version' ) !== ISMD_DB_VERSION ) {
			self::create_tables();
			update_option( 'ismd_db_version', ISMD_DB_VERSION, false );
		}
	}

	/**
	 * Create all plugin tables (idempotent).
	 */
	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;
		$sql     = array();

		$sql[] = "CREATE TABLE {$p}ism_exchanges (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			code VARCHAR(10) NOT NULL,
			name VARCHAR(100) NOT NULL,
			country VARCHAR(10) NOT NULL DEFAULT 'IN',
			timezone VARCHAR(50) NOT NULL DEFAULT 'Asia/Kolkata',
			PRIMARY KEY (id),
			UNIQUE KEY code (code)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}ism_stocks (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			symbol VARCHAR(20) NOT NULL,
			exchange VARCHAR(10) NOT NULL DEFAULT 'NSE',
			bse_code VARCHAR(20) DEFAULT '',
			name VARCHAR(150) NOT NULL,
			sector VARCHAR(100) DEFAULT '',
			industry VARCHAR(150) DEFAULT '',
			is_index TINYINT(1) NOT NULL DEFAULT 0,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			track TINYINT(1) NOT NULL DEFAULT 0,
			meta LONGTEXT NULL,
			updated_at DATETIME NULL,
			PRIMARY KEY (id),
			UNIQUE KEY symbol_exchange (symbol, exchange),
			KEY is_index (is_index),
			KEY sector (sector),
			KEY track (track)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}ism_quotes (
			symbol VARCHAR(20) NOT NULL,
			price DECIMAL(18,4) NOT NULL DEFAULT 0,
			change_abs DECIMAL(18,4) NOT NULL DEFAULT 0,
			change_pct DECIMAL(10,4) NOT NULL DEFAULT 0,
			open DECIMAL(18,4) NULL,
			prev_close DECIMAL(18,4) NULL,
			day_high DECIMAL(18,4) NULL,
			day_low DECIMAL(18,4) NULL,
			week52_high DECIMAL(18,4) NULL,
			week52_low DECIMAL(18,4) NULL,
			volume BIGINT UNSIGNED NOT NULL DEFAULT 0,
			market_cap DECIMAL(24,2) NULL,
			pe DECIMAL(12,2) NULL,
			pb DECIMAL(12,2) NULL,
			eps DECIMAL(12,2) NULL,
			div_yield DECIMAL(8,3) NULL,
			face_value DECIMAL(10,2) NULL,
			book_value DECIMAL(14,2) NULL,
			source VARCHAR(40) NOT NULL DEFAULT '',
			is_realtime TINYINT(1) NOT NULL DEFAULT 0,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY (symbol),
			KEY updated_at (updated_at),
			KEY change_pct (change_pct),
			KEY volume (volume)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}ism_history (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			symbol VARCHAR(20) NOT NULL,
			interval_key VARCHAR(10) NOT NULL DEFAULT '1d',
			ts BIGINT UNSIGNED NOT NULL,
			open DECIMAL(18,4) NOT NULL,
			high DECIMAL(18,4) NOT NULL,
			low DECIMAL(18,4) NOT NULL,
			close DECIMAL(18,4) NOT NULL,
			volume BIGINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (id),
			UNIQUE KEY symbol_interval_ts (symbol, interval_key, ts),
			KEY ts (ts)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}ism_fundamentals (
			symbol VARCHAR(20) NOT NULL,
			payload LONGTEXT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY (symbol),
			KEY updated_at (updated_at)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}ism_announcements (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			symbol VARCHAR(20) NULL,
			title TEXT NOT NULL,
			category VARCHAR(60) NOT NULL DEFAULT 'general',
			url TEXT NULL,
			source VARCHAR(80) NOT NULL DEFAULT '',
			published_at DATETIME NULL,
			PRIMARY KEY (id),
			KEY symbol (symbol),
			KEY published_at (published_at)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}ism_news (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			symbol VARCHAR(20) NULL,
			title TEXT NOT NULL,
			excerpt TEXT NULL,
			url TEXT NULL,
			source VARCHAR(120) NOT NULL DEFAULT '',
			category VARCHAR(60) NOT NULL DEFAULT 'markets',
			published_at DATETIME NULL,
			PRIMARY KEY (id),
			KEY symbol (symbol),
			KEY published_at (published_at),
			KEY category (category)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}ism_watchlists (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL,
			name VARCHAR(120) NOT NULL DEFAULT 'My Watchlist',
			symbols TEXT NOT NULL DEFAULT '',
			updated_at DATETIME NULL,
			PRIMARY KEY (id),
			KEY user_id (user_id)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}ism_alerts (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL,
			symbol VARCHAR(20) NOT NULL,
			alert_type VARCHAR(20) NOT NULL,
			compare_value DECIMAL(18,4) NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			triggered_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY user_symbol (user_id, symbol),
			KEY status (status)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}ism_signals (
			symbol VARCHAR(20) NOT NULL,
			verdict VARCHAR(10) NOT NULL,
			score DECIMAL(6,2) NOT NULL DEFAULT 0,
			trend VARCHAR(20) NOT NULL DEFAULT 'neutral',
			reasons LONGTEXT NULL,
			payload LONGTEXT NULL,
			generated_at DATETIME NOT NULL,
			PRIMARY KEY (symbol),
			KEY verdict (verdict)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}ism_sync_log (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			provider VARCHAR(40) NOT NULL DEFAULT '',
			endpoint VARCHAR(190) NOT NULL DEFAULT '',
			status_code INT NOT NULL DEFAULT 0,
			message TEXT NULL,
			duration_ms INT NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY provider (provider),
			KEY created_at (created_at)
		) {$charset};";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}

	/**
	 * Seed exchanges, the symbol universe and default indices.
	 */
	public static function seed(): void {
		global $wpdb;

		$exchanges = $wpdb->prefix . 'ism_exchanges';

		foreach ( array(
			array( 'NSE', 'National Stock Exchange of India' ),
			array( 'BSE', 'BSE Ltd. (Bombay Stock Exchange)' ),
		) as $ex ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$exchanges} (code, name) VALUES (%s, %s)",
					$ex[0],
					$ex[1]
				)
			);
		}

		$stocks = $wpdb->prefix . 'ism_stocks';
		$now    = current_time( 'mysql' );

		foreach ( ISM_Symbols::indices() as $idx ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$stocks} (symbol, exchange, bse_code, name, sector, is_index, is_active, track, updated_at)
					VALUES (%s, %s, %s, %s, %s, 1, 1, 1, %s)",
					$idx['symbol'],
					$idx['exchange'],
					$idx['bse_code'],
					$idx['name'],
					'Index',
					$now
				)
			);
		}

		foreach ( ISM_Symbols::stocks() as $stk ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$stocks} (symbol, exchange, bse_code, name, sector, industry, is_index, is_active, track, updated_at)
					VALUES (%s, 'NSE', %s, %s, %s, %s, 0, 1, %d, %s)",
					$stk['symbol'],
					$stk['bse_code'],
					$stk['name'],
					$stk['sector'],
					$stk['industry'],
					(int) ( in_array( $stk['symbol'], ISM_Symbols::tracked_defaults(), true ) ? 1 : 0 ),
					$now
				)
			);
		}
	}
}
