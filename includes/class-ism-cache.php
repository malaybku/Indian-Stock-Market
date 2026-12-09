<?php
/**
 * Transient/object cache layer with configurable TTLs and stats.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Cache wrapper. Uses object cache when available, transients otherwise.
 */
final class ISM_Cache {

	/**
	 * Cache group/prefix.
	 */
	public const PREFIX = 'ismd_';

	/**
	 * Cache transient key.
	 *
	 * @param string $key Cache key.
	 * @return string
	 */
	private static function key( string $key ): string {
		return self::PREFIX . md5( $key );
	}

	/**
	 * Read a cached value.
	 *
	 * @param string $key Cache key.
	 * @return mixed|null Null when not found.
	 */
	public static function get( string $key ) {
		$found = false;
		$value = wp_cache_get( self::key( $key ), self::PREFIX, false, $found );
		if ( $found ) {
			return $value;
		}
		$value = get_transient( self::key( $key ) );
		return false === $value ? null : $value;
	}

	/**
	 * Store a value with a TTL in seconds.
	 *
	 * @param string $key   Cache key.
	 * @param mixed  $value Value.
	 * @param int    $ttl   Seconds.
	 */
	public static function set( string $key, $value, int $ttl ): void {
		$ttl = max( 5, $ttl );
		wp_cache_set( self::key( $key ), $value, self::PREFIX, $ttl );
		set_transient( self::key( $key ), $value, $ttl );
	}

	/**
	 * Get-or-compute helper.
	 *
	 * @param string   $key      Cache key.
	 * @param int      $ttl      Seconds.
	 * @param callable $callback Value producer.
	 * @return mixed
	 */
	public static function remember( string $key, int $ttl, callable $callback ) {
		$existing = self::get( $key );
		if ( null !== $existing ) {
			return $existing;
		}
		$value = $callback();
		if ( null !== $value ) {
			self::set( $key, $value, $ttl );
		}
		return $value;
	}

	/**
	 * Delete one key.
	 *
	 * @param string $key Cache key.
	 */
	public static function forget( string $key ): void {
		wp_cache_delete( self::key( $key ), self::PREFIX );
		delete_transient( self::key( $key ) );
	}

	/**
	 * Delete every plugin cache entry.
	 *
	 * @return int Rows cleared.
	 */
	public static function flush(): int {
		global $wpdb;

		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( self::PREFIX );
		}

		$like = $wpdb->esc_like( '_transient_' . self::PREFIX ) . '%';
		$like_timeout = $wpdb->esc_like( '_transient_timeout_' . self::PREFIX ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$like,
				$like_timeout
			)
		);
	}

	/**
	 * Count of active cache rows (for the admin screen).
	 *
	 * @return int
	 */
	public static function count(): int {
		global $wpdb;
		$like = $wpdb->esc_like( '_transient_' . self::PREFIX ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
				$like
			)
		);
	}
}
