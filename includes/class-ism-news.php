<?php
/**
 * Market news aggregation: provider API + optional RSS feeds (public
 * syndication feeds configured by the site admin), stored with source,
 * date and original link for attribution.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * News service.
 */
final class ISM_News {

	/**
	 * Sync news from the active provider and configured RSS feeds.
	 *
	 * @param string|null $symbol Company filter (provider path only).
	 * @return int Items stored.
	 */
	public static function sync( ?string $symbol = null ): int {
		$stored = 0;

		foreach ( ISM_Provider_Registry::chain() as $provider ) {
			if ( empty( $provider->capabilities()['news'] ) || 'demo' === $provider->id() ) {
				continue;
			}

			$items = $provider->get_news( $symbol );
			if ( $items ) {
				$stored += ISM_Repository::save_news( $items );
				break; // First provider with data wins; avoids duplicated items.
			}
		}

		$stored += self::sync_rss( $symbol );

		return $stored;
	}

	/**
	 * Pull configured RSS feeds (admin-supplied URLs of feeds intended for
	 * public syndication). Items keep their source and outbound link.
	 *
	 * @param string|null $symbol Optional symbol to tag items with.
	 * @return int
	 */
	public static function sync_rss( ?string $symbol = null ): int {
		$feeds = (string) ISM_Helpers::setting( 'news_rss_feeds', '' );

		if ( '' === trim( $feeds ) ) {
			return 0;
		}

		$stored = 0;

		foreach ( array_filter( array_map( 'trim', explode( "\n", $feeds ) ) ) as $feedUrl ) {
			$feedUrl = esc_url_raw( $feedUrl );
			if ( ! $feedUrl ) {
				continue;
			}

			$response = wp_remote_get(
				$feedUrl,
				array(
					'timeout'    => (int) ISM_Helpers::setting( 'request_timeout', 12 ),
					'user-agent' => 'ISMD/' . ISMD_VERSION . '; WordPress',
				)
			);

			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				ISM_Repository::log_sync( 'rss', $feedUrl, is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response ), is_wp_error( $response ) ? $response->get_error_message() : 'HTTP error' );
				continue;
			}

			$body = wp_remote_retrieve_body( $response );
			$xml  = simplexml_load_string( $body );

			if ( ! $xml ) {
				ISM_Repository::log_sync( 'rss', $feedUrl, 200, 'Invalid XML feed' );
				continue;
			}

			$items = array();
			$source = (string) ( $xml->channel->title ?? ( $xml->title ?? parse_url( $feedUrl, PHP_URL_HOST ) ) );

			foreach ( $xml->channel->item ?? array() as $item ) {
				$items[] = array(
					'symbol'       => $symbol,
					'title'        => (string) $item->title,
					'excerpt'      => wp_strip_all_tags( (string) ( $item->description ?? '' ) ),
					'url'          => (string) ( $item->link ?? '' ),
					'source'       => $source,
					'category'     => $symbol ? 'company' : 'markets',
					'published_at' => isset( $item->pubDate ) ? strtotime( (string) $item->pubDate ) : time(),
				);
			}

			// Atom fallback.
			if ( ! $items ) {
				foreach ( $xml->entry ?? array() as $entry ) {
					$link = '';
					foreach ( $entry->link ?? array() as $l ) {
						$href = (string) $l['href'];
						if ( $href ) {
							$link = $href;
							break;
						}
					}
					$items[] = array(
						'symbol'       => $symbol,
						'title'        => (string) $entry->title,
						'excerpt'      => wp_strip_all_tags( (string) ( $entry->summary ?? '' ) ),
						'url'          => $link,
						'source'       => $source,
						'category'     => $symbol ? 'company' : 'markets',
						'published_at' => isset( $entry->updated ) ? strtotime( (string) $entry->updated ) : time(),
					);
				}
			}

			$stored += ISM_Repository::save_news( $items );
			ISM_Repository::log_sync( 'rss', $feedUrl, 200, sprintf( 'Fetched %d items', count( $items ) ) );
		}

		return $stored;
	}

	/**
	 * News categories with labels.
	 *
	 * @return array
	 */
	public static function categories(): array {
		return array(
			'all'            => __( 'All News', 'indian-stock-market-live-dashboard' ),
			'markets'        => __( 'Market News', 'indian-stock-market-live-dashboard' ),
			'company'        => __( 'Company News', 'indian-stock-market-live-dashboard' ),
			'announcements'  => __( 'NSE/BSE Announcements', 'indian-stock-market-live-dashboard' ),
			'results'        => __( 'Quarterly Results', 'indian-stock-market-live-dashboard' ),
			'dividend'       => __( 'Dividends', 'indian-stock-market-live-dashboard' ),
			'corporate-action' => __( 'Bonus / Splits / M&A', 'indian-stock-market-live-dashboard' ),
			'ipo'            => __( 'IPO News', 'indian-stock-market-live-dashboard' ),
			'economy'        => __( 'Economy', 'indian-stock-market-live-dashboard' ),
		);
	}
}
