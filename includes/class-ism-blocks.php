<?php
/**
 * Gutenberg block: "ISM Dashboard" with component variations.
 * Server-rendered (dynamic) blocks that delegate to the shortcode handlers,
 * so blocks and shortcodes always behave identically.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Block registration (no build step required).
 */
final class ISM_Blocks {

	/**
	 * Register block + assets.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ), 20 );
	}

	/**
	 * Register the dynamic block.
	 */
	public static function register(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'ismd-blocks',
			ISMD_PLUGIN_URL . 'assets/js/ism-blocks.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element' ),
			ISMD_VERSION,
			true
		);

		register_block_type(
			'ismd/dashboard-component',
			array(
				'api_version'     => 2,
				'editor_script'   => 'ismd-blocks',
				'render_callback' => array( self::class, 'render' ),
				'attributes'      => array(
					'component' => array(
						'type'    => 'string',
						'default' => 'market_dashboard',
					),
					'symbol'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'limit'     => array(
						'type'    => 'number',
						'default' => 10,
					),
				),
			)
		);
	}

	/**
	 * Render callback mapping component -> shortcode.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render( array $attributes ): string {
		$component = (string) ( $attributes['component'] ?? 'market_dashboard' );
		$symbol    = ISM_Helpers::clean_symbol( (string) ( $attributes['symbol'] ?? '' ) );
		$limit     = max( 1, (int) ( $attributes['limit'] ?? 10 ) );

		$shortcodes = ISM_Shortcodes::class;

		return match ( $component ) {
			'market_indices'   => $shortcodes::market_indices( array( 'limit' => $limit ) ),
			'top_gainers'      => $shortcodes::top_gainers( array( 'limit' => $limit ) ),
			'top_losers'       => $shortcodes::top_losers( array( 'limit' => $limit ) ),
			'most_active'      => $shortcodes::most_active( array( 'limit' => $limit ) ),
			'screener'         => $shortcodes::screener(),
			'stock_chart'      => $shortcodes::stock_chart( array( 'symbol' => $symbol ) ),
			'stock_details'    => $shortcodes::stock_details( array( 'symbol' => $symbol ) ),
			'market_news'      => $shortcodes::market_news( array( 'limit' => $limit ) ),
			'stock_comparison' => $shortcodes::stock_comparison(),
			'user_watchlist'   => $shortcodes::user_watchlist(),
			default            => $shortcodes::market_dashboard(),
		};
	}
}
