<?php
/**
 * Provider registry and unified data service (resolution, caching, fallback).
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the active provider, applies fallbacks and caches results.
 */
final class ISM_Provider_Registry {

	/**
	 * All registered provider instances.
	 *
	 * @return ISM_Provider_Interface[]
	 */
	public static function all(): array {
		return apply_filters(
			'ismd_providers',
			array(
				new ISM_Provider_Demo(),
				new ISM_Provider_FMP(),
				new ISM_Provider_TwelveData(),
				new ISM_Provider_AlphaVantage(),
			)
		);
	}

	/**
	 * One provider by id.
	 *
	 * @param string $id Provider id.
	 * @return ISM_Provider_Interface|null
	 */
	public static function get( string $id ): ?ISM_Provider_Interface {
		foreach ( self::all() as $provider ) {
			if ( $provider->id() === $id ) {
				return $provider;
			}
		}
		return null;
	}

	/**
	 * Active provider chain: configured provider first, then fallbacks.
	 *
	 * @return ISM_Provider_Interface[]
	 */
	public static function chain(): array {
		$active = (string) ISM_Helpers::setting( 'active_provider', 'demo' );
		$chain  = array();

		$first = self::get( $active );
		if ( $first && $first->is_configured() ) {
			$chain[] = $first;
		}

		foreach ( (array) ISM_Helpers::setting( 'fallback_providers', array( 'demo' ) ) as $fallbackId ) {
			$p = self::get( (string) $fallbackId );
			if ( $p && $p->is_configured() && ! in_array( $p, $chain, true ) ) {
				$chain[] = $p;
			}
		}

		if ( ! $chain ) {
			$chain[] = new ISM_Provider_Demo();
		}

		return $chain;
	}

	/**
	 * Quotes for symbols: try each provider in the chain, persist, cache.
	 *
	 * @param string[] $symbols Symbols.
	 * @param bool     $refresh Bypass cache.
	 * @return array{quotes:array[],source:string,is_realtime:bool,attribution:string,updated_at:string}
	 */
	public static function quotes( array $symbols, bool $refresh = false ): array {
		$symbols = array_values( array_filter( array_map( array( ISM_Helpers::class, 'clean_symbol' ), $symbols ) ) );

		if ( ! $symbols ) {
			return self::empty_response();
		}

		sort( $symbols );
		$cacheKey = 'quotes_' . implode( ',', $symbols );
		$ttl      = max( 5, (int) ISM_Helpers::setting( 'quotes_ttl', 30 ) );

		if ( ! $refresh ) {
			$cached = ISM_Cache::get( $cacheKey );
			if ( is_array( $cached ) ) {
				return $cached;
			}

			$rows = ISM_Repository::get_quotes( $symbols );
			if ( count( $rows ) === count( $symbols ) ) {
				$age = time() - strtotime( (string) ( reset( $rows )['updated_at'] ?? '' ) );
				if ( $age <= $ttl * 6 ) {
					return self::package( $rows );
				}
			}
		}

		$remaining = $symbols;
		$collected = array();
		$used      = null;

		foreach ( self::chain() as $provider ) {
			$capabilities = $provider->capabilities();

			if ( empty( $capabilities['quotes'] ) ) {
				continue;
			}

			$quotes = $provider->get_quotes( $remaining );

			if ( $quotes ) {
				$got = array();
				foreach ( $quotes as $q ) {
					$sym = ISM_Helpers::clean_symbol( (string) ( $q['symbol'] ?? '' ) );
					if ( '' !== $sym ) {
						$got[] = $sym;
						$q['symbol'] = $sym;
					}
				}
				$collected = array_merge( $collected, $quotes );
				$remaining = array_values( array_diff( $remaining, $got ) );
				$used      = $provider;

				if ( ! $remaining ) {
					break;
				}
			}
		}

		if ( $collected && $used instanceof ISM_Provider_Interface ) {
			ISM_Repository::save_quotes( $collected, $used->id(), $used->is_realtime() );
		}

		$rows = ISM_Repository::get_quotes( $symbols );
		$res  = $rows ? self::package( $rows, $used ) : self::empty_response();

		if ( $rows ) {
			ISM_Cache::set( $cacheKey, $res, $ttl );
		}

		return $res;
	}

	/**
	 * Index quotes with fallback to any provider that supports them.
	 *
	 * @param bool $refresh Bypass cache.
	 * @return array
	 */
	public static function indices( bool $refresh = false ): array {
		$indexSymbols = array_map( static fn ( array $i ): string => $i['symbol'], ISM_Symbols::indices() );

		$cacheKey = 'indices_all';
		$ttl      = max( 15, (int) ISM_Helpers::setting( 'quotes_ttl', 30 ) );

		if ( ! $refresh ) {
			$cached = ISM_Cache::get( $cacheKey );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$rows = ISM_Repository::get_quotes( $indexSymbols );
		$haveAll = count( $rows ) === count( $indexSymbols );
		$ageOk   = $rows && ( time() - strtotime( (string) ( reset( $rows )['updated_at'] ?? '' ) ) ) <= $ttl * 6;

		if ( ! $refresh && $haveAll && $ageOk ) {
			return self::package( $rows );
		}

		$collected = array();
		$used      = null;

		foreach ( self::chain() as $provider ) {
			if ( empty( $provider->capabilities()['indices'] ) ) {
				continue;
			}

			$quotes = $provider->get_indices();
			if ( $quotes ) {
				$collected = $quotes;
				$used      = $provider;
				break;
			}
		}

		if ( $collected && $used instanceof ISM_Provider_Interface ) {
			ISM_Repository::save_quotes( $collected, $used->id(), $used->is_realtime() );
			$rows = ISM_Repository::get_quotes( $indexSymbols );
		}

		$res = $rows ? self::package( $rows, $used ) : self::empty_response();

		if ( $rows ) {
			ISM_Cache::set( $cacheKey, $res, $ttl );
		}

		return $res;
	}

	/**
	 * History for a symbol: DB cache first, provider fetch on miss/staleness.
	 *
	 * @param string $symbol   Symbol.
	 * @param string $interval Interval.
	 * @param string $range    Range.
	 * @return array{candles:array[],source:string,attribution:string}
	 */
	public static function history( string $symbol, string $interval, string $range ): array {
		$symbol   = ISM_Helpers::clean_symbol( $symbol );
		$interval = preg_replace( '/[^a-z0-9]/', '', strtolower( $interval ) ) ?? '1d';
		$range    = strtoupper( substr( $range, 0, 4 ) );
		$ttl      = max( 60, (int) ISM_Helpers::setting( 'history_ttl', 900 ) );

		$empty = array(
			'candles'     => array(),
			'source'      => '',
			'attribution' => '',
		);

		if ( '' === $symbol ) {
			return $empty;
		}

		$cacheKey = 'hist_' . $symbol . '_' . $interval . '_' . $range;
		$cached   = ISM_Cache::get( $cacheKey );
		if ( is_array( $cached ) && ! empty( $cached['candles'] ) ) {
			return $cached;
		}

		$since = time() - ISM_Helpers::range_days( $range ) * DAY_IN_SECONDS;
		$candles = ISM_Repository::get_history( $symbol, $interval, $since );

		// Daily data stays usable for hours; intraday for minutes.
		$staleAfter = in_array( $interval, array( '1d', '1w', '1M' ), true ) ? 6 * HOUR_IN_SECONDS : $ttl;
		$lastTs     = $candles ? (int) end( $candles )['ts'] : 0;
		$isStale    = ( time() - $lastTs ) > $staleAfter;

		if ( $candles && ! $isStale ) {
			$res = array(
				'candles'     => $candles,
				'source'      => 'cache',
				'attribution' => __( 'Cached market data', 'indian-stock-market-live-dashboard' ),
			);
			ISM_Cache::set( $cacheKey, $res, $ttl );
			return $res;
		}

		foreach ( self::chain() as $provider ) {
			if ( empty( $provider->capabilities()['history'] ) ) {
				continue;
			}

			$fetched = $provider->get_history( $symbol, $interval, $range );

			if ( $fetched ) {
				ISM_Repository::save_history( $symbol, $interval, $fetched );
				$candles = ISM_Repository::get_history( $symbol, $interval, $since );
				$res     = array(
					'candles'     => $candles,
					'source'      => $provider->id(),
					'attribution' => $provider->attribution(),
				);
				ISM_Cache::set( $cacheKey, $res, $ttl );
				return $res;
			}
		}

		if ( $candles ) {
			$res = array(
				'candles'     => $candles,
				'source'      => 'cache',
				'attribution' => __( 'Cached market data (provider unavailable)', 'indian-stock-market-live-dashboard' ),
			);
			return $res;
		}

		return $empty;
	}

	/**
	 * Symbol search with catalog fallback.
	 *
	 * @param string $query Query.
	 * @return array[]
	 */
	public static function search( string $query ): array {
		$query = trim( $query );
		if ( '' === $query ) {
			return array();
		}

		$results = array();

		foreach ( self::chain() as $provider ) {
			if ( empty( $provider->capabilities()['search'] ) || 'demo' === $provider->id() ) {
				continue;
			}
			$results = $provider->search( $query );
			if ( $results ) {
				return $results;
			}
		}

		// Local catalog search always works offline.
		$demo = new ISM_Provider_Demo();
		return $demo->search( $query );
	}

	/**
	 * News: provider first, RSS sources as configured, then DB.
	 *
	 * @param string|null $symbol Company filter.
	 * @return array[]
	 */
	public static function news( ?string $symbol = null ): array {
		$rows = ISM_Repository::news(
			array(
				'symbol' => $symbol,
				'limit'  => (int) ISM_Helpers::setting( 'news_items', 15 ),
			)
		);

		if ( $rows ) {
			$age = time() - strtotime( (string) ( $rows[0]['published_at'] ?? '' ) );
			if ( $age < (int) ISM_Helpers::setting( 'news_ttl', 900 ) * 6 ) {
				return $rows;
			}
		}

		ISM_News::sync( $symbol );

		return ISM_Repository::news(
			array(
				'symbol' => $symbol,
				'limit'  => (int) ISM_Helpers::setting( 'news_items', 15 ),
			)
		);
	}

	/**
	 * Fundamentals: provider fetch + DB persistence.
	 *
	 * @param string $symbol Symbol.
	 * @return array|null
	 */
	public static function fundamentals( string $symbol ): ?array {
		$symbol = ISM_Helpers::clean_symbol( $symbol );
		if ( '' === $symbol ) {
			return null;
		}

		$stored = ISM_Repository::fundamentals( $symbol );
		if ( $stored && ( time() - strtotime( (string) $stored['updated_at'] ) ) < DAY_IN_SECONDS ) {
			return $stored['data'];
		}

		foreach ( self::chain() as $provider ) {
			if ( empty( $provider->capabilities()['fundamentals'] ) || 'demo' === $provider->id() ) {
				continue;
			}

			$data = $provider->get_fundamentals( $symbol );
			if ( $data ) {
				ISM_Repository::fundamentals( $symbol, $data );
				return $data;
			}
		}

		return $stored['data'] ?? null;
	}

	/**
	 * Package DB quote rows into a standard response.
	 *
	 * @param array[]                       $rows Quote rows.
	 * @param ISM_Provider_Interface|null   $used Provider used (for attribution).
	 * @return array
	 */
	private static function package( array $rows, ?ISM_Provider_Interface $used = null ): array {
		$chain  = self::chain();
		$source = $used ? $used->id() : (string) ( reset( $rows )['source'] ?? '' );
		$provider = $used ?? self::get( $source );

		$isRealtime = $provider ? $provider->is_realtime() : ( '1' === (string) ( reset( $rows )['is_realtime'] ?? '0' ) );
		$attribution = $provider ? $provider->attribution() : __( 'Market data', 'indian-stock-market-live-dashboard' );

		$isDemo = 'demo' === $source;

		return array(
			'quotes'      => array_values( $rows ),
			'source'      => $isDemo ? 'demo' : $source,
			'is_realtime' => $isRealtime && ! $isDemo,
			'attribution' => $attribution,
			'is_demo'     => $isDemo,
			'updated_at'  => (string) ( reset( $rows )['updated_at'] ?? '' ),
			'market'      => ISM_Helpers::market_status(),
		);
	}

	/**
	 * Empty response used when no data can be resolved.
	 *
	 * @return array
	 */
	private static function empty_response(): array {
		return array(
			'quotes'      => array(),
			'source'      => '',
			'is_realtime' => false,
			'attribution' => '',
			'is_demo'     => false,
			'updated_at'  => '',
			'market'      => ISM_Helpers::market_status(),
		);
	}
}
