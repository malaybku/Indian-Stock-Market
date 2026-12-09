<?php
/**
 * Plugin orchestrator: hooks, assets, textdomain.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
final class ISM_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var ISM_Plugin|null
	 */
	private static ?ISM_Plugin $instance = null;

	/**
	 * Bootstrapped?
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Instance accessor.
	 *
	 * @return ISM_Plugin
	 */
	public static function instance(): ISM_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire everything up.
	 */
	private function __construct() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'init', array( $this, 'init' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );

		ISM_Install::maybe_upgrade();
	}

	/**
	 * Init components.
	 */
	public function init(): void {
		load_plugin_textdomain( 'indian-stock-market-live-dashboard', false, dirname( ISMD_PLUGIN_BASENAME ) . '/languages' );

		ISM_Updater::init();
		ISM_REST::init();
		ISM_Shortcodes::init();
		ISM_Blocks::init();

		if ( is_admin() ) {
			ISM_Admin::init();
		}
	}

	/**
	 * Frontend assets (loaded only when a plugin shortcode/block is present).
	 */
	public function assets(): void {
		wp_register_style(
			'ismd-frontend',
			ISMD_PLUGIN_URL . 'assets/css/ism-frontend.css',
			array(),
			ISMD_VERSION
		);

		wp_register_script(
			'lightweight-charts',
			'https://unpkg.com/lightweight-charts@4.1.3/dist/lightweight-charts.standalone.production.js',
			array(),
			'4.1.3',
			true
		);

		wp_register_script(
			'ismd-frontend',
			ISMD_PLUGIN_URL . 'assets/js/ism-frontend.js',
			array( 'wp-api-fetch', 'lightweight-charts' ),
			ISMD_VERSION,
			true
		);

		wp_localize_script(
			'ismd-frontend',
			'ISMD',
			array(
				'restUrl'   => esc_url_raw( rest_url( ISM_REST::NS ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'loggedIn'  => is_user_logged_in(),
				'poll'      => (int) ISM_Helpers::setting( 'quotes_refresh_frontend', 30 ),
				'theme'     => (string) ISM_Helpers::setting( 'frontend_theme', 'auto' ),
				'stockBase' => ISM_Helpers::stock_url( 'SYMBOL' ),
				'i18n'      => array(
					'loading'      => __( 'Loading…', 'indian-stock-market-live-dashboard' ),
					'noData'       => __( 'No data available yet. Data appears once a provider sync has run (see WP Admin → ISM Dashboard).', 'indian-stock-market-live-dashboard' ),
					'demo'         => __( 'Demo data', 'indian-stock-market-live-dashboard' ),
					'realtime'     => __( 'Live', 'indian-stock-market-live-dashboard' ),
					'delayed'      => __( 'Delayed / EOD', 'indian-stock-market-live-dashboard' ),
					'open'         => __( 'Market Open', 'indian-stock-market-live-dashboard' ),
					'closed'       => __( 'Market Closed', 'indian-stock-market-live-dashboard' ),
					'addToWatch'   => __( 'Add to watchlist', 'indian-stock-market-live-dashboard' ),
					'removeWatch'  => __( 'Remove from watchlist', 'indian-stock-market-live-dashboard' ),
					'loginFirst'   => __( 'Log in to use watchlists and alerts.', 'indian-stock-market-live-dashboard' ),
					'error'        => __( 'Something went wrong. Please try again.', 'indian-stock-market-live-dashboard' ),
				),
			)
		);
	}

	/**
	 * Admin assets.
	 *
	 * @param string $hook Current admin page.
	 */
	public function admin_assets( string $hook ): void {
		if ( ! str_contains( $hook, 'ism-dashboard' ) ) {
			return;
		}

		wp_enqueue_style( 'ismd-admin', ISMD_PLUGIN_URL . 'assets/css/ism-admin.css', array(), ISMD_VERSION );
		wp_enqueue_script( 'ismd-admin', ISMD_PLUGIN_URL . 'assets/js/ism-admin.js', array( 'wp-api-fetch' ), ISMD_VERSION, true );

		wp_localize_script(
			'ismd-admin',
			'ISMDAdmin',
			array(
				'restUrl' => esc_url_raw( rest_url( ISM_REST::NS ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'testing'  => __( 'Testing connection…', 'indian-stock-market-live-dashboard' ),
					'running'  => __( 'Running…', 'indian-stock-market-live-dashboard' ),
					'ok'       => __( 'Success', 'indian-stock-market-live-dashboard' ),
					'fail'     => __( 'Failed', 'indian-stock-market-live-dashboard' ),
				),
			)
		);
	}
}
