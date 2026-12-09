<?php
/**
 * Market data provider contract.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Every data source must implement this contract so new APIs can be added
 * without touching the rest of the plugin.
 */
interface ISM_Provider_Interface {

	/**
	 * Provider identifier (slug).
	 */
	public function id(): string;

	/**
	 * Human label.
	 */
	public function label(): string;

	/**
	 * Home/documentation URL shown in admin.
	 */
	public function docs_url(): string;

	/**
	 * Whether required credentials are configured.
	 */
	public function is_configured(): bool;

	/**
	 * Capability flags: quotes, history, indices, search, news, fundamentals, intraday.
	 *
	 * @return array<string,bool>
	 */
	public function capabilities(): array;

	/**
	 * Whether quotes from this provider are real-time. If false, the UI must
	 * present the data as delayed / EOD — never as live.
	 */
	public function is_realtime(): bool;

	/**
	 * Data attribution label (e.g. "Demo data (simulated)").
	 */
	public function attribution(): string;

	/**
	 * Latest quotes for symbols.
	 *
	 * @param string[] $symbols Symbols.
	 * @return array[]
	 */
	public function get_quotes( array $symbols ): array;

	/**
	 * OHLCV history.
	 *
	 * @param string $symbol   Symbol.
	 * @param string $interval 1m|5m|15m|30m|1h|1d|1w|1M.
	 * @param string $range    1D|5D|1M|3M|6M|1Y|3Y|5Y|MAX.
	 * @return array[]
	 */
	public function get_history( string $symbol, string $interval, string $range ): array;

	/**
	 * Index quotes.
	 *
	 * @return array[]
	 */
	public function get_indices(): array;

	/**
	 * Symbol search.
	 *
	 * @param string $query Query.
	 * @return array[]
	 */
	public function search( string $query ): array;

	/**
	 * Market news items.
	 *
	 * @param string|null $symbol Optional company filter.
	 * @return array[]
	 */
	public function get_news( ?string $symbol = null ): array;

	/**
	 * Fundamentals payload for a symbol.
	 *
	 * @param string $symbol Symbol.
	 * @return array|null
	 */
	public function get_fundamentals( string $symbol ): ?array;

	/**
	 * Connectivity test.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public function test_connection(): array;
}
