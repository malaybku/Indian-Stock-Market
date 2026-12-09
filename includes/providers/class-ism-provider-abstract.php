<?php
/**
 * Shared provider plumbing: HTTP client, retries, rate limiting, logging.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Abstract provider with credential handling and request accounting.
 */
abstract class ISM_Provider_Abstract implements ISM_Provider_Interface {

	/**
	 * HTTP GET with retry, timeout, rate limiting and sync logging.
	 *
	 * @param string $url   Endpoint URL.
	 * @param array  $args  Optional query args (appended as query string).
	 * @param string $label Human endpoint label for logs.
	 * @return array|null Decoded JSON or null on failure.
	 */
	protected function http_get( string $url, array $args = array(), string $label = '' ): ?array {
		if ( ! empty( $args ) ) {
			$url = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), $url );
		}

		$limit = (int) ISM_Helpers::setting( 'http_rate_limit', 60 );
		if ( ! ISM_Helpers::rate_ok( 'provider_' . $this->id(), max( 5, $limit ) ) ) {
			ISM_Repository::log_sync( $this->id(), $label ?: $url, 429, 'Local rate limit reached; request skipped', 0 );
			return null;
		}

		$timeout  = (int) ISM_Helpers::setting( 'request_timeout', 12 );
		$attempts = max( 1, (int) ISM_Helpers::setting( 'retry_attempts', 2 ) );
		$attempt  = 0;
		$response = null;
		$status   = 0;
		$error    = '';
		$started  = microtime( true );

		while ( $attempt < $attempts ) {
			$attempt++;
			$tryStart = microtime( true );

			$response = wp_remote_get(
				$url,
				array(
					'timeout'    => $timeout,
					'user-agent' => 'ISMD/' . ISMD_VERSION . '; WordPress',
					'headers'    => $this->headers(),
				)
			);

			if ( is_wp_error( $response ) ) {
				$error  = $response->get_error_message();
				$status = 0;
			} else {
				$status = (int) wp_remote_retrieve_response_code( $response );
				$error  = '';
				if ( $status >= 200 && $status < 300 ) {
					break;
				}
			}

			ISM_Repository::log_sync(
				$this->id(),
				$label ?: $url,
				$status,
				'' !== $error ? $error : sprintf( 'HTTP %d on attempt %d', $status, $attempt ),
				(int) ( ( microtime( true ) - $tryStart ) * 1000 )
			);

			// Retry only on transient failures.
			if ( 0 === $status || 429 === $status || $status >= 500 ) {
				sleep( 1 );
				continue;
			}
			break;
		}

		$duration = (int) ( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) || $status < 200 || $status >= 300 ) {
			$this->track_health( false );
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		ISM_Repository::log_sync( $this->id(), $label ?: $url, $status, 'OK', $duration );
		$this->track_health( true );

		return is_array( $body ) ? $body : null;
	}

	/**
	 * Extra headers (auth) — override per provider.
	 *
	 * @return array
	 */
	protected function headers(): array {
		return array();
	}

	/**
	 * Configured API credentials.
	 *
	 * @return array{key:string,secret:string}
	 */
	protected function credentials(): array {
		$keys = (array) ISM_Helpers::setting( 'provider_api_keys', array() );
		$mine = (array) ( $keys[ $this->id() ] ?? array() );

		return array(
			'key'    => trim( (string) ( $mine['key'] ?? '' ) ),
			'secret' => trim( (string) ( $mine['secret'] ?? '' ) ),
		);
	}

	/**
	 * Provider-specific options.
	 *
	 * @return array
	 */
	protected function options(): array {
		$all = (array) ISM_Helpers::setting( 'provider_options', array() );
		return (array) ( $all[ $this->id() ] ?? array() );
	}

	/**
	 * Rolling health signal stored for the admin dashboard.
	 *
	 * @param bool $ok Last request succeeded?
	 */
	protected function track_health( bool $ok ): void {
		$health = (array) get_option( 'ismd_provider_health', array() );
		$mine   = (array) ( $health[ $this->id() ] ?? array( 'ok' => 0, 'fail' => 0, 'last_ok' => 0, 'last_fail' => 0 ) );

		if ( $ok ) {
			$mine['ok']      = (int) $mine['ok'] + 1;
			$mine['last_ok'] = time();
		} else {
			$mine['fail']      = (int) $mine['fail'] + 1;
			$mine['last_fail'] = time();
		}

		if ( ( (int) $mine['ok'] + (int) $mine['fail'] ) > 1000 ) {
			$mine['ok']   = (int) floor( ( (int) $mine['ok'] ) / 2 );
			$mine['fail'] = (int) floor( ( (int) $mine['fail'] ) / 2 );
		}

		$health[ $this->id() ] = $mine;
		update_option( 'ismd_provider_health', $health, false );
	}

	/**
	 * Map an NSE symbol to this provider's symbol convention.
	 * Default: SYMBOL.NSE — override when a provider differs.
	 *
	 * @param string $symbol NSE symbol.
	 * @return string
	 */
	protected function to_provider_symbol( string $symbol ): string {
		return $symbol . '.NSE';
	}

	/**
	 * Interval to provider interval. Default passthrough.
	 *
	 * @param string $interval Interval key.
	 * @return string
	 */
	protected function to_provider_interval( string $interval ): string {
		return $interval;
	}
}
