<?php
/**
 * Data access layer for quotes, history, stocks, watchlists, alerts and signals.
 *
 * All statements use $wpdb->prepare against dbDelta-managed tables.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * MySQL-backed repository.
 */
final class ISM_Repository {

	/**
	 * Table name helper.
	 *
	 * @param string $name Short table key.
	 * @return string
	 */
	private static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'ism_' . $name;
	}

	/**
	 * Upsert quotes from a provider response.
	 *
	 * @param array[] $quotes      Normalized quotes.
	 * @param string  $source      Provider id.
	 * @param bool    $is_realtime Provider realtime flag.
	 * @return int Rows written.
	 */
	public static function save_quotes( array $quotes, string $source, bool $is_realtime ): int {
		global $wpdb;

		$table = self::table( 'quotes' );
		$now   = current_time( 'mysql' );
		$count = 0;

		foreach ( $quotes as $q ) {
			$symbol = ISM_Helpers::clean_symbol( (string) ( $q['symbol'] ?? '' ) );
			if ( '' === $symbol || ! isset( $q['price'] ) ) {
				continue;
			}

			$price     = (float) $q['price'];
			$prev      = isset( $q['prev_close'] ) && (float) $q['prev_close'] > 0 ? (float) $q['prev_close'] : null;
			$change    = (float) ( $q['change'] ?? ( null !== $prev ? $price - $prev : 0 ) );
			$changePct = (float) ( $q['change_pct'] ?? ( $prev ? ( $change / $prev ) * 100 : 0 ) );

			$row = array(
				'symbol'      => $symbol,
				'price'       => $price,
				'change_abs'  => $change,
				'change_pct'  => $changePct,
				'open'        => isset( $q['open'] ) ? (float) $q['open'] : null,
				'prev_close'  => $prev,
				'day_high'    => isset( $q['high'] ) ? (float) $q['high'] : null,
				'day_low'     => isset( $q['low'] ) ? (float) $q['low'] : null,
				'week52_high' => isset( $q['week52_high'] ) ? (float) $q['week52_high'] : null,
				'week52_low'  => isset( $q['week52_low'] ) ? (float) $q['week52_low'] : null,
				'volume'      => (int) ( $q['volume'] ?? 0 ),
				'market_cap'  => isset( $q['market_cap'] ) ? (float) $q['market_cap'] : null,
				'pe'          => isset( $q['pe'] ) ? (float) $q['pe'] : null,
				'pb'          => isset( $q['pb'] ) ? (float) $q['pb'] : null,
				'eps'         => isset( $q['eps'] ) ? (float) $q['eps'] : null,
				'div_yield'   => isset( $q['div_yield'] ) ? (float) $q['div_yield'] : null,
				'face_value'  => isset( $q['face_value'] ) ? (float) $q['face_value'] : null,
				'book_value'  => isset( $q['book_value'] ) ? (float) $q['book_value'] : null,
				'source'      => $source,
				'is_realtime' => $is_realtime ? 1 : 0,
				'updated_at'  => $now,
			);

			$columns = implode( ', ', array_keys( $row ) );
			$holders = implode( ', ', array_fill( 0, count( $row ), '%s' ) );
			$update  = 'price=VALUES(price), change_abs=VALUES(change_abs), change_pct=VALUES(change_pct), open=VALUES(open),
				prev_close=VALUES(prev_close), day_high=VALUES(day_high), day_low=VALUES(day_low),
				week52_high=VALUES(week52_high), week52_low=VALUES(week52_low), volume=VALUES(volume),
				market_cap=VALUES(market_cap), pe=VALUES(pe), pb=VALUES(pb), eps=VALUES(eps), div_yield=VALUES(div_yield),
				face_value=VALUES(face_value), book_value=VALUES(book_value), source=VALUES(source),
				is_realtime=VALUES(is_realtime), updated_at=VALUES(updated_at)';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$res = $wpdb->query(
				$wpdb->prepare( "REPLACE INTO {$table} ({$columns}) VALUES ({$holders})", array_values( $row ) )
			);

			if ( false !== $res ) {
				$count++;
			}
		}

		update_option( 'ismd_last_quotes_sync', current_time( 'mysql' ), false );

		return $count;
	}

	/**
	 * Get one quote row.
	 *
	 * @param string $symbol Symbol.
	 * @return array|null
	 */
	public static function get_quote( string $symbol ): ?array {
		global $wpdb;
		$table = self::table( 'quotes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE symbol = %s", $symbol ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Get many quotes.
	 *
	 * @param string[] $symbols Symbols.
	 * @return array[] Keyed by symbol.
	 */
	public static function get_quotes( array $symbols ): array {
		global $wpdb;

		$symbols = array_values( array_filter( array_map( array( ISM_Helpers::class, 'clean_symbol' ), $symbols ) ) );
		if ( ! $symbols ) {
			return array();
		}

		$table        = self::table( 'quotes' );
		$placeholders = implode( ', ', array_fill( 0, count( $symbols ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE symbol IN ({$placeholders})", $symbols ),
			ARRAY_A
		);

		$out = array();
		foreach ( $rows ?: array() as $row ) {
			$out[ $row['symbol'] ] = $row;
		}

		return $out;
	}

	/**
	 * Save OHLCV candles.
	 *
	 * @param string $symbol   Symbol.
	 * @param string $interval Interval key.
	 * @param array  $candles  Candles: ts, open, high, low, close, volume.
	 * @return int Rows written.
	 */
	public static function save_history( string $symbol, string $interval, array $candles ): int {
		global $wpdb;

		$table = self::table( 'history' );
		$count = 0;

		foreach ( $candles as $c ) {
			if ( ! isset( $c['ts'], $c['close'] ) ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$res = $wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$table} (symbol, interval_key, ts, open, high, low, close, volume)
					VALUES (%s, %s, %d, %f, %f, %f, %f, %d)",
					$symbol,
					$interval,
					(int) $c['ts'],
					(float) ( $c['open'] ?? $c['close'] ),
					(float) ( $c['high'] ?? $c['close'] ),
					(float) ( $c['low'] ?? $c['close'] ),
					(float) $c['close'],
					(int) ( $c['volume'] ?? 0 )
				)
			);

			if ( false !== $res ) {
				$count++;
			}
		}

		return $count;
	}

	/**
	 * Read cached candles from DB.
	 *
	 * @param string   $symbol   Symbol.
	 * @param string   $interval Interval key.
	 * @param int|null $since    Unix timestamp lower bound.
	 * @param int      $limit    Max rows.
	 * @return array[]
	 */
	public static function get_history( string $symbol, string $interval, ?int $since = null, int $limit = 3000 ): array {
		global $wpdb;

		$table = self::table( 'history' );
		$since = $since ?? 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ts, open, high, low, close, volume FROM {$table}
				 WHERE symbol = %s AND interval_key = %s AND ts >= %d
				 ORDER BY ts ASC LIMIT %d",
				$symbol,
				$interval,
				$since,
				$limit
			),
			ARRAY_A
		);

		return array_map(
			static fn ( array $r ): array => array(
				'ts'     => (int) $r['ts'],
				'open'   => (float) $r['open'],
				'high'   => (float) $r['high'],
				'low'    => (float) $r['low'],
				'close'  => (float) $r['close'],
				'volume' => (int) $r['volume'],
			),
			$rows ?: array()
		);
	}

	/**
	 * Stock universe joined with quotes (screener backbone).
	 *
	 * @param array $args symbol_in, sector, exchange, is_index, track, search, limit, offset, order_by, order.
	 * @return array[]
	 */
	public static function stocks( array $args = array() ): array {
		global $wpdb;

		$stocks = self::table( 'stocks' );
		$quotes = self::table( 'quotes' );

		$where  = array( 's.is_active = 1' );
		$params = array();

		if ( ! empty( $args['symbol_in'] ) ) {
			$syms    = array_values( array_filter( array_map( array( ISM_Helpers::class, 'clean_symbol' ), (array) $args['symbol_in'] ) ) );
			$where[] = 's.symbol IN (' . implode( ', ', array_fill( 0, max( 1, count( $syms ) ), '%s' ) ) . ')';
			$params  = array_merge( $params, $syms ?: array( '' ) );
		}

		if ( ! empty( $args['sector'] ) ) {
			$where[]  = 's.sector = %s';
			$params[] = $args['sector'];
		}

		if ( ! empty( $args['exchange'] ) ) {
			$where[]  = 's.exchange = %s';
			$params[] = $args['exchange'];
		}

		if ( isset( $args['is_index'] ) ) {
			$where[]  = 's.is_index = %d';
			$params[] = (int) $args['is_index'];
		}

		if ( ! empty( $args['track'] ) ) {
			$where[] = 's.track = 1';
		}

		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(s.symbol LIKE %s OR s.name LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		$allowed = array( 'symbol', 'name', 'price', 'change_pct', 'volume', 'market_cap', 'pe', 'div_yield' );
		$order_by = in_array( (string) ( $args['order_by'] ?? '' ), $allowed, true ) ? (string) $args['order_by'] : 'symbol';
		$order    = 'desc' === strtolower( (string) ( $args['order'] ?? 'asc' ) ) ? 'DESC' : 'ASC';
		$limit    = min( 500, max( 1, (int) ( $args['limit'] ?? 100 ) ) );
		$offset   = max( 0, (int) ( $args['offset'] ?? 0 ) );

		$join = "LEFT JOIN {$quotes} q ON q.symbol = s.symbol AND s.is_index = 0";

		$sql = "SELECT s.symbol, s.name, s.sector, s.industry, s.bse_code, s.exchange, s.is_index,
				q.price, q.change_abs, q.change_pct, q.open, q.prev_close, q.day_high, q.day_low,
				q.week52_high, q.week52_low, q.volume, q.market_cap, q.pe, q.pb, q.eps, q.div_yield,
				q.source, q.is_realtime, q.updated_at
			FROM {$stocks} s {$join}
			WHERE " . implode( ' AND ', $where ) . '
			ORDER BY ' . ( in_array( $order_by, array( 'price', 'change_pct', 'volume', 'market_cap', 'pe', 'div_yield' ), true ) ? "q.{$order_by}" : "s.{$order_by}" ) . " {$order}
			LIMIT %d OFFSET %d";

		$params[] = $limit;
		$params[] = $offset;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		return $rows ?: array();
	}

	/**
	 * Distinct sectors for screener filters.
	 *
	 * @return string[]
	 */
	public static function sectors(): array {
		global $wpdb;
		$stocks = self::table( 'stocks' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_col( "SELECT DISTINCT sector FROM {$stocks} WHERE sector <> '' AND is_index = 0 ORDER BY sector" );
		return array_values( array_filter( $rows ?: array() ) );
	}

	/**
	 * Single stock metadata.
	 *
	 * @param string $symbol Symbol.
	 * @return array|null
	 */
	public static function stock( string $symbol ): ?array {
		global $wpdb;
		$stocks = self::table( 'stocks' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$stocks} WHERE symbol = %s AND is_active = 1", $symbol ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Fundamentals payload read/write.
	 *
	 * @param string     $symbol Symbol.
	 * @param array|null $data   When provided, persist.
	 * @return array|null
	 */
	public static function fundamentals( string $symbol, ?array $data = null ): ?array {
		global $wpdb;

		$table = self::table( 'fundamentals' );

		if ( null !== $data ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (symbol, payload, updated_at) VALUES (%s, %s, %s)
					 ON DUPLICATE KEY UPDATE payload = VALUES(payload), updated_at = VALUES(updated_at)",
					$symbol,
					wp_json_encode( $data ),
					current_time( 'mysql' )
				)
			);
			return $data;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT payload, updated_at FROM {$table} WHERE symbol = %s", $symbol ), ARRAY_A );
		if ( ! $row || ! $row['payload'] ) {
			return null;
		}

		$decoded = json_decode( (string) $row['payload'], true );

		return is_array( $decoded ) ? array( 'data' => $decoded, 'updated_at' => $row['updated_at'] ) : null;
	}

	/**
	 * Read a user's watchlist (default when no id given).
	 *
	 * @param int      $user_id User.
	 * @param int|null $id      Watchlist id.
	 * @return array|null
	 */
	public static function get_watchlist( int $user_id, ?int $id = null ): ?array {
		global $wpdb;
		$table = self::table( 'watchlists' );

		if ( null !== $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND user_id = %d", $id, $user_id ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT 1", $user_id ), ARRAY_A );
		}

		if ( ! $row ) {
			return null;
		}

		$row['symbols'] = array_values( array_filter( array_map( array( ISM_Helpers::class, 'clean_symbol' ), explode( ',', (string) $row['symbols'] ) ) ) );

		return $row;
	}

	/**
	 * Create the default watchlist for a user if missing.
	 *
	 * @param int $user_id User.
	 * @return array
	 */
	public static function ensure_watchlist( int $user_id ): array {
		$existing = self::get_watchlist( $user_id );
		if ( $existing ) {
			return $existing;
		}

		global $wpdb;
		$table = self::table( 'watchlists' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (user_id, name, symbols, updated_at) VALUES (%d, %s, %s, %s)",
				$user_id,
				'My Watchlist',
				'RELIANCE,TCS,HDFCBANK,INFY',
				current_time( 'mysql' )
			)
		);

		return (array) self::get_watchlist( $user_id );
	}

	/**
	 * Set watchlist symbols.
	 *
	 * @param int      $user_id User.
	 * @param int|null $id      Watchlist id.
	 * @param string[] $symbols Symbols.
	 * @return bool
	 */
	public static function set_watchlist_symbols( int $user_id, ?int $id, array $symbols ): bool {
		global $wpdb;

		$wl      = self::get_watchlist( $user_id, $id );
		$table   = self::table( 'watchlists' );
		$symbols = array_slice( array_values( array_unique( array_filter( array_map( array( ISM_Helpers::class, 'clean_symbol' ), $symbols ) ) ) ), 0, 100 );

		if ( ! $wl ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$res = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (user_id, name, symbols, updated_at) VALUES (%d, %s, %s, %s)",
					$user_id,
					'My Watchlist',
					implode( ',', $symbols ),
					current_time( 'mysql' )
				)
			);
			return false !== $res;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$res = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET symbols = %s, updated_at = %s WHERE id = %d AND user_id = %d",
				implode( ',', $symbols ),
				current_time( 'mysql' ),
				(int) $wl['id'],
				$user_id
			)
		);

		return false !== $res;
	}

	/**
	 * Price alerts for a user.
	 *
	 * @param int $user_id User.
	 * @return array[]
	 */
	public static function alerts( int $user_id ): array {
		global $wpdb;
		$table = self::table( 'alerts' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY id DESC LIMIT 100", $user_id ), ARRAY_A );
		return $rows ?: array();
	}

	/**
	 * Add an alert.
	 *
	 * @param int    $user_id User.
	 * @param string $symbol  Symbol.
	 * @param string $type    price_above|price_below|pct_up|pct_down.
	 * @param float  $value   Threshold.
	 * @return bool
	 */
	public static function add_alert( int $user_id, string $symbol, string $type, float $value ): bool {
		global $wpdb;

		if ( ! in_array( $type, array( 'price_above', 'price_below', 'pct_up', 'pct_down' ), true ) || '' === $symbol ) {
			return false;
		}

		$table = self::table( 'alerts' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$res = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (user_id, symbol, alert_type, compare_value, status, created_at) VALUES (%d, %s, %s, %f, 'active', %s)",
				$user_id,
				ISM_Helpers::clean_symbol( $symbol ),
				$type,
				$value,
				current_time( 'mysql' )
			)
		);

		return false !== $res;
	}

	/**
	 * Delete an alert owned by a user.
	 *
	 * @param int $user_id  User.
	 * @param int $alert_id Alert id.
	 * @return bool
	 */
	public static function delete_alert( int $user_id, int $alert_id ): bool {
		global $wpdb;
		$table = self::table( 'alerts' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$res = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id = %d AND user_id = %d", $alert_id, $user_id ) );
		return (int) $res > 0;
	}

	/**
	 * Evaluate active alerts against current quotes.
	 *
	 * @return int Number of triggered alerts.
	 */
	public static function evaluate_alerts(): int {
		global $wpdb;

		$table     = self::table( 'alerts' );
		$actives   = self::alerts_active();
		$triggered = 0;

		foreach ( $actives as $alert ) {
			$quote = self::get_quote( (string) $alert['symbol'] );
			if ( ! $quote ) {
				continue;
			}

			$price     = (float) $quote['price'];
			$changePct = (float) $quote['change_pct'];
			$target    = (float) $alert['compare_value'];

			$hit = match ( $alert['alert_type'] ) {
				'price_above' => $price >= $target,
				'price_below' => $price <= $target,
				'pct_up'      => $changePct >= $target,
				'pct_down'    => $changePct <= -$target,
				default       => false,
			};

			if ( $hit ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table} SET status = 'triggered', triggered_at = %s WHERE id = %d",
						current_time( 'mysql' ),
						(int) $alert['id']
					)
				);
				do_action( 'ismd_alert_triggered', $alert, $price );
				$triggered++;
			}
		}

		return $triggered;
	}

	/**
	 * Active alerts.
	 *
	 * @return array[]
	 */
	private static function alerts_active(): array {
		global $wpdb;
		$table = self::table( 'alerts' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE status = 'active' LIMIT 1000", ARRAY_A );
		return $rows ?: array();
	}

	/**
	 * Save a research signal.
	 *
	 * @param string $symbol Symbol.
	 * @param array  $signal Signal payload with verdict/score/trend/reasons.
	 */
	public static function save_signal( string $symbol, array $signal ): void {
		global $wpdb;

		$table = self::table( 'signals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (symbol, verdict, score, trend, reasons, payload, generated_at)
				 VALUES (%s, %s, %f, %s, %s, %s, %s)
				 ON DUPLICATE KEY UPDATE verdict = VALUES(verdict), score = VALUES(score), trend = VALUES(trend),
				 reasons = VALUES(reasons), payload = VALUES(payload), generated_at = VALUES(generated_at)",
				$symbol,
				(string) $signal['verdict'],
				(float) $signal['score'],
				(string) $signal['trend'],
				wp_json_encode( $signal['reasons'] ?? array() ),
				wp_json_encode( $signal ),
				current_time( 'mysql' )
			)
		);
	}

	/**
	 * Read stored signal if fresh enough.
	 *
	 * @param string $symbol Symbol.
	 * @return array|null
	 */
	public static function get_signal( string $symbol ): ?array {
		global $wpdb;

		$table = self::table( 'signals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE symbol = %s", $symbol ), ARRAY_A );

		if ( ! $row ) {
			return null;
		}

		$maxAge = (int) ISM_Helpers::setting( 'signal_cache_hours', 6 ) * HOUR_IN_SECONDS;
		$ts     = strtotime( (string) $row['generated_at'] );

		if ( ! $ts || ( time() - $ts ) > $maxAge ) {
			return null;
		}

		$row['payload']          = json_decode( (string) $row['payload'], true );
		$row['reasons']          = json_decode( (string) $row['reasons'], true );
		$row['generated_at_raw'] = $ts;

		return $row;
	}

	/**
	 * Log a provider/API event.
	 *
	 * @param string $provider    Provider id.
	 * @param string $endpoint    Endpoint.
	 * @param int    $status_code HTTP status (0 = transport error).
	 * @param string $message     Message.
	 * @param int    $duration_ms Duration.
	 */
	public static function log_sync( string $provider, string $endpoint, int $status_code, string $message = '', int $duration_ms = 0 ): void {
		global $wpdb;

		$table = self::table( 'sync_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (provider, endpoint, status_code, message, duration_ms, created_at) VALUES (%s, %s, %d, %s, %d, %s)",
				substr( $provider, 0, 40 ),
				substr( $endpoint, 0, 190 ),
				$status_code,
				substr( $message, 0, 2000 ),
				$duration_ms,
				current_time( 'mysql' )
			)
		);
	}

	/**
	 * Recent sync log rows.
	 *
	 * @param int $limit Rows.
	 * @return array[]
	 */
	public static function recent_logs( int $limit = 100 ): array {
		global $wpdb;
		$table = self::table( 'sync_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", min( 500, $limit ) ), ARRAY_A );
		return $rows ?: array();
	}

	/**
	 * Trim the sync log to a bounded size.
	 */
	public static function trim_logs(): void {
		global $wpdb;
		$table = self::table( 'sync_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$table} WHERE id NOT IN (SELECT id FROM (SELECT id FROM {$table} ORDER BY id DESC LIMIT 5000) t)" );
	}

	/**
	 * News rows.
	 *
	 * @param array $args symbol, category, limit, offset.
	 * @return array[]
	 */
	public static function news( array $args = array() ): array {
		global $wpdb;

		$table  = self::table( 'news' );
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['symbol'] ) ) {
			$where[]  = '(symbol = %s OR symbol IS NULL OR symbol = "")';
			$params[] = ISM_Helpers::clean_symbol( $args['symbol'] );
		}

		if ( ! empty( $args['category'] ) && 'all' !== $args['category'] ) {
			$where[]  = 'category = %s';
			$params[] = $args['category'];
		}

		$limit  = min( 100, max( 1, (int) ( $args['limit'] ?? 15 ) ) );
		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );

		$sql      = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY published_at DESC LIMIT %d OFFSET %d';
		$params[] = $limit;
		$params[] = $offset;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		return $rows ?: array();
	}

	/**
	 * Upsert news rows (dedupe by title+url).
	 *
	 * @param array[] $items News items.
	 * @return int Inserted count.
	 */
	public static function save_news( array $items ): int {
		global $wpdb;

		$table    = self::table( 'news' );
		$inserted = 0;

		foreach ( $items as $item ) {
			if ( empty( $item['title'] ) ) {
				continue;
			}

			$url  = esc_url_raw( (string) ( $item['url'] ?? '' ) );
			$hash = md5( $url . (string) $item['title'] );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$exists = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE MD5(CONCAT(COALESCE(url,''), title)) = %s LIMIT 1",
					$hash
				)
			);

			if ( $exists ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$res = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (symbol, title, excerpt, url, source, category, published_at)
					 VALUES (%s, %s, %s, %s, %s, %s, %s)",
					isset( $item['symbol'] ) ? ISM_Helpers::clean_symbol( (string) $item['symbol'] ) : null,
					wp_strip_all_tags( (string) $item['title'] ),
					wp_strip_all_tags( (string) ( $item['excerpt'] ?? '' ) ),
					$url,
					sanitize_text_field( (string) ( $item['source'] ?? '' ) ),
					sanitize_key( (string) ( $item['category'] ?? 'markets' ) ),
					isset( $item['published_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $item['published_at'] ) : current_time( 'mysql' )
				)
			);

			if ( false !== $res ) {
				$inserted++;
			}
		}

		update_option( 'ismd_last_news_sync', current_time( 'mysql' ), false );

		return $inserted;
	}

	/**
	 * Announcements rows.
	 *
	 * @param array $args symbol, limit.
	 * @return array[]
	 */
	public static function announcements( array $args = array() ): array {
		global $wpdb;

		$table  = self::table( 'announcements' );
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['symbol'] ) ) {
			$where[]  = 'symbol = %s';
			$params[] = ISM_Helpers::clean_symbol( $args['symbol'] );
		}

		$limit    = min( 100, max( 1, (int) ( $args['limit'] ?? 20 ) ) );
		$sql      = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY published_at DESC LIMIT %d';
		$params[] = $limit;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		return $rows ?: array();
	}

	/**
	 * Save announcements (dedupe by title).
	 *
	 * @param array[] $items Items.
	 * @return int
	 */
	public static function save_announcements( array $items ): int {
		global $wpdb;

		$table    = self::table( 'announcements' );
		$inserted = 0;

		foreach ( $items as $item ) {
			if ( empty( $item['title'] ) ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$exists = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$table} WHERE title = %s LIMIT 1", (string) $item['title'] )
			);

			if ( $exists ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$res = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (symbol, title, category, url, source, published_at) VALUES (%s, %s, %s, %s, %s, %s)",
					isset( $item['symbol'] ) ? ISM_Helpers::clean_symbol( (string) $item['symbol'] ) : null,
					wp_strip_all_tags( (string) $item['title'] ),
					sanitize_key( (string) ( $item['category'] ?? 'general' ) ),
					esc_url_raw( (string) ( $item['url'] ?? '' ) ),
					sanitize_text_field( (string) ( $item['source'] ?? '' ) ),
					isset( $item['published_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $item['published_at'] ) : current_time( 'mysql' )
				)
			);

			if ( false !== $res ) {
				$inserted++;
			}
		}

		return $inserted;
	}
}
