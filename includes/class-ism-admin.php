<?php
/**
 * WordPress admin dashboard.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens.
 */
final class ISM_Admin {

	/**
	 * Boot admin hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'handle_actions' ) );
		add_filter( 'plugin_action_links_' . ISMD_PLUGIN_BASENAME, array( self::class, 'action_links' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( array $links ): array {
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=ism-dashboard' ) ) . '">' . esc_html__( 'Dashboard', 'indian-stock-market-live-dashboard' ) . '</a>';
		return $links;
	}

	/**
	 * Menu registration.
	 */
	public static function menu(): void {
		add_menu_page(
			__( 'ISM Dashboard', 'indian-stock-market-live-dashboard' ),
			__( 'ISM Dashboard', 'indian-stock-market-live-dashboard' ),
			'manage_options',
			'ism-dashboard',
			array( self::class, 'page_overview' ),
			'dashicons-chart-line',
			58
		);

		add_submenu_page(
			'ism-dashboard',
			__( 'Market Overview', 'indian-stock-market-live-dashboard' ),
			__( 'Market Overview', 'indian-stock-market-live-dashboard' ),
			'manage_options',
			'ism-dashboard',
			array( self::class, 'page_overview' )
		);

		add_submenu_page(
			'ism-dashboard',
			__( 'Data Providers', 'indian-stock-market-live-dashboard' ),
			__( 'Data Providers', 'indian-stock-market-live-dashboard' ),
			'manage_options',
			'ism-dashboard-providers',
			array( self::class, 'page_providers' )
		);

		add_submenu_page(
			'ism-dashboard',
			__( 'Data & Updates', 'indian-stock-market-live-dashboard' ),
			__( 'Data & Updates', 'indian-stock-market-live-dashboard' ),
			'manage_options',
			'ism-dashboard-data',
			array( self::class, 'page_data' )
		);

		add_submenu_page(
			'ism-dashboard',
			__( 'Signals & Screener', 'indian-stock-market-live-dashboard' ),
			__( 'Signals & Screener', 'indian-stock-market-live-dashboard' ),
			'manage_options',
			'ism-dashboard-signals',
			array( self::class, 'page_signals' )
		);

		add_submenu_page(
			'ism-dashboard',
			__( 'Cache & Logs', 'indian-stock-market-live-dashboard' ),
			__( 'Cache & Logs', 'indian-stock-market-live-dashboard' ),
			'manage_options',
			'ism-dashboard-cache',
			array( self::class, 'page_cache' )
		);

		add_submenu_page(
			'ism-dashboard',
			__( 'Documentation', 'indian-stock-market-live-dashboard' ),
			__( 'Documentation', 'indian-stock-market-live-dashboard' ),
			'manage_options',
			'ism-dashboard-docs',
			array( self::class, 'page_docs' )
		);
	}

	/**
	 * Verify nonce + capability for POSTed settings.
	 */
	public static function handle_actions(): void {
		if ( ! isset( $_POST['ismd_action'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'indian-stock-market-live-dashboard' ) );
		}

		check_admin_referer( 'ismd_settings', 'ismd_nonce' );

		$action = sanitize_key( wp_unslash( (string) $_POST['ismd_action'] ) );

		switch ( $action ) {
			case 'save_general':
				ISM_Helpers::save_settings(
					array(
						'frontend_theme'           => in_array( $_POST['frontend_theme'] ?? '', array( 'auto', 'light', 'dark' ), true ) ? sanitize_key( wp_unslash( (string) $_POST['frontend_theme'] ) ) : 'auto',
						'show_data_badge'          => isset( $_POST['show_data_badge'] ) ? 'yes' : 'no',
						'remove_data_on_uninstall' => isset( $_POST['remove_data_on_uninstall'] ) ? 'yes' : 'no',
					)
				);
				self::notice( __( 'General settings saved.', 'indian-stock-market-live-dashboard' ) );
				break;

			case 'save_updates':
				ISM_Helpers::save_settings(
					array(
						'quotes_refresh_frontend' => max( 5, (int) ( $_POST['quotes_refresh_frontend'] ?? 30 ) ),
						'quotes_ttl'              => max( 5, (int) ( $_POST['quotes_ttl'] ?? 30 ) ),
						'history_ttl'             => max( 60, (int) ( $_POST['history_ttl'] ?? 900 ) ),
						'news_ttl'                => max( 60, (int) ( $_POST['news_ttl'] ?? 900 ) ),
						'cron_quotes'             => sanitize_key( (string) ( $_POST['cron_quotes'] ?? 'ismd_1min' ) ),
						'cron_history'            => sanitize_key( (string) ( $_POST['cron_history'] ?? 'hourly' ) ),
						'cron_news'               => sanitize_key( (string) ( $_POST['cron_news'] ?? 'ismd_30min' ) ),
						'retry_attempts'          => max( 1, min( 5, (int) ( $_POST['retry_attempts'] ?? 2 ) ) ),
						'request_timeout'         => max( 3, min( 60, (int) ( $_POST['request_timeout'] ?? 12 ) ) ),
						'http_rate_limit'         => max( 10, (int) ( $_POST['http_rate_limit'] ?? 60 ) ),
					)
				);
				ISM_Updater::reschedule();
				self::notice( __( 'Update settings saved and cron rescheduled.', 'indian-stock-market-live-dashboard' ) );
				break;

			case 'save_providers':
				$active = sanitize_key( (string) ( $_POST['active_provider'] ?? 'demo' ) );
				ISM_Helpers::save_settings( array( 'active_provider' => $active ) );

				$fallbacks = array();
				foreach ( (array) ( $_POST['fallback_providers'] ?? array() ) as $fb ) {
					$fb = sanitize_key( (string) $fb );
					if ( '' !== $fb && $fb !== $active ) {
						$fallbacks[] = $fb;
					}
				}
				ISM_Helpers::save_settings( array( 'fallback_providers' => $fallbacks ) );

				$keys = array();
				foreach ( array( 'fmp', 'twelvedata', 'alphavantage' ) as $pid ) {
					$keys[ $pid ] = array(
						'key'    => sanitize_text_field( (string) ( $_POST[ 'api_key_' . $pid ] ?? '' ) ),
						'secret' => sanitize_text_field( (string) ( $_POST[ 'api_secret_' . $pid ] ?? '' ) ),
					);
				}
				ISM_Helpers::save_settings( array( 'provider_api_keys' => $keys ) );

				ISM_Helpers::save_settings(
					array(
						'provider_options' => array(
							'twelvedata'  => array( 'realtime' => isset( $_POST['td_realtime'] ) ? 'yes' : 'no' ),
							'alphavantage' => array( 'symbol_suffix' => in_array( $_POST['av_suffix'] ?? '', array( '.BSE', '.NSE', '' ), true ) ? sanitize_text_field( wp_unslash( (string) $_POST['av_suffix'] ) ) : '.BSE' ),
						),
					)
				);

				ISM_Cache::flush();
				self::notice( __( 'Provider settings saved and data cache flushed.', 'indian-stock-market-live-dashboard' ) );
				break;

			case 'save_signals':
				ISM_Helpers::save_settings(
					array(
						'signal_weights' => array(
							'trend'       => max( 0, min( 100, (int) ( $_POST['w_trend'] ?? 30 ) ) ),
							'momentum'    => max( 0, min( 100, (int) ( $_POST['w_momentum'] ?? 25 ) ) ),
							'oscillators' => max( 0, min( 100, (int) ( $_POST['w_oscillators'] ?? 25 ) ) ),
							'volume_52w'  => max( 0, min( 100, (int) ( $_POST['w_position'] ?? 20 ) ) ),
						),
						'signal_cache_hours' => max( 1, min( 72, (int) ( $_POST['signal_cache_hours'] ?? 6 ) ) ),
						'screener_page_size' => max( 5, min( 100, (int) ( $_POST['screener_page_size'] ?? 25 ) ) ),
					)
				);
				self::notice( __( 'Signal & screener configuration saved.', 'indian-stock-market-live-dashboard' ) );
				break;

			case 'save_news':
				ISM_Helpers::save_settings(
					array(
						'news_items'     => max( 5, min( 50, (int) ( $_POST['news_items'] ?? 15 ) ) ),
						'news_rss_feeds' => sanitize_textarea_field( (string) ( $_POST['news_rss_feeds'] ?? '' ) ),
					)
				);
				self::notice( __( 'News settings saved. Use “Sync now” to pull fresh items.', 'indian-stock-market-live-dashboard' ) );
				break;

			case 'flush_cache':
				ISM_Cache::flush();
				self::notice( __( 'Plugin cache flushed.', 'indian-stock-market-live-dashboard' ) );
				break;

			case 'reseed_symbols':
				ISM_Install::seed();
				self::notice( __( 'Symbol catalog re-seeded from the bundled NSE/BSE reference list.', 'indian-stock-market-live-dashboard' ) );
				break;
		}
	}

	/**
	 * Admin notice helper.
	 *
	 * @param string $message Message.
	 */
	private static function notice( string $message ): void {
		add_action(
			'admin_notices',
			static function () use ( $message ): void {
				printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $message ) );
			}
		);
	}

	/**
	 * Wrap page content. Pages provide their own <form> elements.
	 *
	 * @param string $title Title.
	 * @param string $inner Content.
	 */
	private static function layout( string $title, string $inner ): void {
		echo '<div class="wrap ismd-admin-wrap"><h1>' . esc_html( $title ) . '</h1>';
		echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaped fragments above.
		echo '</div>';
	}

	/**
	 * Overview page.
	 */
	public static function page_overview(): void {
		$chain    = ISM_Provider_Registry::chain();
		$active   = $chain[0] ?? null;
		$lastSync = ISM_Updater::last_syncs();
		$market   = ISM_Helpers::market_status();
		$stats    = array(
			__( 'Stocks cataloged', 'indian-stock-market-live-dashboard' )   => count( ISM_Repository::stocks( array( 'is_index' => 0, 'limit' => 500 ) ) ),
			__( 'Indices tracked', 'indian-stock-market-live-dashboard' )   => count( ISM_Symbols::indices() ),
			__( 'Cached entries', 'indian-stock-market-live-dashboard' )    => ISM_Cache::count(),
			__( 'Quotes stored', 'indian-stock-market-live-dashboard' )     => count( ISM_Repository::stocks( array( 'is_index' => 0, 'limit' => 500, 'order_by' => 'volume' ) ) ),
		);

		ob_start();
		?>
		<div class="ismd-admin-grid">
			<div class="ismd-admin-card">
				<h2><?php esc_html_e( 'Market status', 'indian-stock-market-live-dashboard' ); ?></h2>
				<p><span class="ismd-pill <?php echo $market['open'] ? 'ismd-pill-up' : 'ismd-pill-down'; ?>"><?php echo esc_html( $market['label'] ); ?></span></p>
				<p><?php esc_html_e( 'IST', 'indian-stock-market-live-dashboard' ); ?>: <strong><?php echo esc_html( $market['ist_time'] ); ?></strong> — <?php echo esc_html( $market['ist_date'] ); ?></p>
			</div>
			<div class="ismd-admin-card">
				<h2><?php esc_html_e( 'Active data provider', 'indian-stock-market-live-dashboard' ); ?></h2>
				<p><strong><?php echo esc_html( $active ? $active->label() : __( 'None', 'indian-stock-market-live-dashboard' ) ); ?></strong></p>
				<p class="description"><?php echo esc_html( $active ? $active->attribution() : '' ); ?></p>
				<p>
					<?php if ( $active && 'demo' === $active->id() ) : ?>
						<span class="ismd-pill ismd-pill-warn"><?php esc_html_e( 'Demo mode: prices are simulated', 'indian-stock-market-live-dashboard' ); ?></span>
					<?php endif; ?>
				</p>
			</div>
			<div class="ismd-admin-card">
				<h2><?php esc_html_e( 'Last successful sync', 'indian-stock-market-live-dashboard' ); ?></h2>
				<ul>
					<li><?php esc_html_e( 'Quotes', 'indian-stock-market-live-dashboard' ); ?>: <strong><?php echo esc_html( $lastSync['quotes'] ?: '—' ); ?></strong></li>
					<li><?php esc_html_e( 'History', 'indian-stock-market-live-dashboard' ); ?>: <strong><?php echo esc_html( $lastSync['history'] ?: '—' ); ?></strong></li>
					<li><?php esc_html_e( 'News', 'indian-stock-market-live-dashboard' ); ?>: <strong><?php echo esc_html( $lastSync['news'] ?: '—' ); ?></strong></li>
				</ul>
				<div class="ismd-admin-actions">
					<button class="button" data-ismd-sync="quotes"><?php esc_html_e( 'Sync quotes now', 'indian-stock-market-live-dashboard' ); ?></button>
					<button class="button" data-ismd-sync="history"><?php esc_html_e( 'Sync history now', 'indian-stock-market-live-dashboard' ); ?></button>
					<button class="button" data-ismd-sync="news"><?php esc_html_e( 'Sync news now', 'indian-stock-market-live-dashboard' ); ?></button>
				</div>
			</div>
			<div class="ismd-admin-card">
				<h2><?php esc_html_e( 'Catalog', 'indian-stock-market-live-dashboard' ); ?></h2>
				<ul>
					<?php foreach ( $stats as $label => $value ) : ?>
						<li><?php echo esc_html( $label ); ?>: <strong><?php echo esc_html( (string) $value ); ?></strong></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
		<?php
		$inner = ob_get_clean();

		self::layout( __( 'ISM Dashboard — Market Overview', 'indian-stock-market-live-dashboard' ), $inner );
	}

	/**
	 * Providers page.
	 */
	public static function page_providers(): void {
		$settings = ISM_Helpers::settings();
		$keys     = (array) $settings['provider_api_keys'];
		$options  = (array) $settings['provider_options'];

		ob_start();
		echo '<form method="post">';
		wp_nonce_field( 'ismd_settings', 'ismd_nonce' );
		?>
		<input type="hidden" name="ismd_action" value="save_providers" />
		<p class="description"><?php esc_html_e( 'Choose where market data comes from and which providers act as fallbacks. Each adapter only calls its documented API endpoints — the plugin never scrapes NSE/BSE websites. Verify that your plan/license covers the Indian instruments you need.', 'indian-stock-market-live-dashboard' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="active_provider"><?php esc_html_e( 'Primary provider', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td>
					<select id="active_provider" name="active_provider">
						<?php foreach ( ISM_Provider_Registry::all() as $p ) : ?>
							<option value="<?php echo esc_attr( $p->id() ); ?>" <?php selected( $settings['active_provider'], $p->id() ); ?>>
								<?php echo esc_html( $p->label() . ( $p->is_configured() ? '' : ' — ' . __( 'not configured', 'indian-stock-market-live-dashboard' ) ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Fallback providers', 'indian-stock-market-live-dashboard' ); ?></th>
				<td>
					<?php foreach ( ISM_Provider_Registry::all() as $p ) : ?>
						<label style="margin-right:1em;">
							<input type="checkbox" name="fallback_providers[]" value="<?php echo esc_attr( $p->id() ); ?>"
								<?php checked( in_array( $p->id(), (array) $settings['fallback_providers'], true ) ); ?> />
							<?php echo esc_html( $p->label() ); ?>
						</label>
					<?php endforeach; ?>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'API credentials', 'indian-stock-market-live-dashboard' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Credentials are stored in the options table with autoload disabled. They are never printed to the frontend or included in REST responses.', 'indian-stock-market-live-dashboard' ); ?></p>

		<?php foreach ( array( 'fmp', 'twelvedata', 'alphavantage' ) as $pid ) :
			$provider = ISM_Provider_Registry::get( $pid );
			if ( ! $provider ) {
				continue;
			}
			$key    = (string) ( $keys[ $pid ]['key'] ?? '' );
			$secret = (string) ( $keys[ $pid ]['secret'] ?? '' );
			?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html( $provider->label() ); ?><br />
						<a class="button button-small ismd-test-btn" data-ismd-provider="<?php echo esc_attr( $pid ); ?>"><?php esc_html_e( 'Test connection', 'indian-stock-market-live-dashboard' ); ?></a>
						<span class="ismd-test-result" data-ismd-test-result="<?php echo esc_attr( $pid ); ?>"></span>
					</th>
					<td>
						<p>
							<label><?php esc_html_e( 'API key', 'indian-stock-market-live-dashboard' ); ?><br />
							<input type="password" class="regular-text" autocomplete="off" name="api_key_<?php echo esc_attr( $pid ); ?>" value="<?php echo esc_attr( $key ); ?>" /></label>
						</p>
						<p>
							<label><?php esc_html_e( 'API secret (if required)', 'indian-stock-market-live-dashboard' ); ?><br />
							<input type="password" class="regular-text" autocomplete="off" name="api_secret_<?php echo esc_attr( $pid ); ?>" value="<?php echo esc_attr( $secret ); ?>" /></label>
						</p>
						<?php if ( 'twelvedata' === $pid ) : ?>
							<p><label><input type="checkbox" name="td_realtime" <?php checked( 'yes', (string) ( $options['twelvedata']['realtime'] ?? 'no' ) ); ?> />
							<?php esc_html_e( 'My plan provides real-time NSE quotes (otherwise data is labeled delayed)', 'indian-stock-market-live-dashboard' ); ?></label></p>
						<?php endif; ?>
						<?php if ( 'alphavantage' === $pid ) : ?>
							<p><label><?php esc_html_e( 'Symbol suffix', 'indian-stock-market-live-dashboard' ); ?>
								<select name="av_suffix">
									<option value=".BSE" <?php selected( '.BSE', (string) ( $options['alphavantage']['symbol_suffix'] ?? '.BSE' ) ); ?>>.BSE</option>
									<option value=".NSE" <?php selected( '.NSE', (string) ( $options['alphavantage']['symbol_suffix'] ?? '' ) ); ?>>.NSE</option>
									<option value="" <?php selected( '', (string) ( $options['alphavantage']['symbol_suffix'] ?? '' ) ); ?>><?php esc_html_e( 'none', 'indian-stock-market-live-dashboard' ); ?></option>
								</select></label></p>
						<?php endif; ?>
						<p class="description">
							<a href="<?php echo esc_url( $provider->docs_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Provider documentation', 'indian-stock-market-live-dashboard' ); ?></a>
							— <?php esc_html_e( 'capabilities:', 'indian-stock-market-live-dashboard' ); ?>
							<?php
							$caps = array_filter( $provider->capabilities() );
							echo esc_html( implode( ', ', array_keys( $caps ) ) );
							?>
						</p>
					</td>
				</tr>
			</table>
		<?php endforeach; ?>

		<?php submit_button( __( 'Save Provider Settings', 'indian-stock-market-live-dashboard' ) ); ?>
		<?php echo '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$inner = ob_get_clean();

		self::layout( __( 'ISM Dashboard — Data Providers', 'indian-stock-market-live-dashboard' ), $inner );
	}

	/**
	 * Data & updates page.
	 */
	public static function page_data(): void {
		$s = ISM_Helpers::settings();

		ob_start();
		echo '<form method="post">';
		wp_nonce_field( 'ismd_settings', 'ismd_nonce' );
		?>
		<input type="hidden" name="ismd_action" value="save_updates" />
		<table class="form-table" role="presentation">
			<tr><th><label for="qrf"><?php esc_html_e( 'Frontend refresh (seconds)', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><input id="qrf" name="quotes_refresh_frontend" type="number" min="5" value="<?php echo esc_attr( (string) $s['quotes_refresh_frontend'] ); ?>" class="small-text" />
				<p class="description"><?php esc_html_e( 'How often the frontend polls for updated quotes while the market is open.', 'indian-stock-market-live-dashboard' ); ?></p></td></tr>
			<tr><th><label for="qttl"><?php esc_html_e( 'Quotes cache TTL (seconds)', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><input id="qttl" name="quotes_ttl" type="number" min="5" value="<?php echo esc_attr( (string) $s['quotes_ttl'] ); ?>" class="small-text" /></td></tr>
			<tr><th><label for="httl"><?php esc_html_e( 'History cache TTL (seconds)', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><input id="httl" name="history_ttl" type="number" min="60" value="<?php echo esc_attr( (string) $s['history_ttl'] ); ?>" class="small-text" /></td></tr>
			<tr><th><label for="nttl"><?php esc_html_e( 'News cache TTL (seconds)', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><input id="nttl" name="news_ttl" type="number" min="60" value="<?php echo esc_attr( (string) $s['news_ttl'] ); ?>" class="small-text" /></td></tr>
			<tr><th><label for="cronq"><?php esc_html_e( 'Quotes cron schedule', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><select id="cronq" name="cron_quotes">
					<?php foreach ( array( 'ismd_1min' => 'Every minute', 'ismd_5min' => 'Every 5 minutes', 'ismd_15min' => 'Every 15 minutes' ) as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['cron_quotes'], $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
			<tr><th><label for="cronh"><?php esc_html_e( 'History cron schedule', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><select id="cronh" name="cron_history">
					<?php foreach ( array( 'hourly' => 'Hourly', 'ismd_30min' => 'Every 30 minutes', 'twicedaily' => 'Twice daily', 'daily' => 'Daily' ) as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['cron_history'], $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
			<tr><th><label for="cronn"><?php esc_html_e( 'News cron schedule', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><select id="cronn" name="cron_news">
					<?php foreach ( array( 'ismd_30min' => 'Every 30 minutes', 'hourly' => 'Hourly', 'ismd_15min' => 'Every 15 minutes' ) as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['cron_news'], $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
			<tr><th><label for="retry"><?php esc_html_e( 'Retry attempts on API failure', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><input id="retry" name="retry_attempts" type="number" min="1" max="5" value="<?php echo esc_attr( (string) $s['retry_attempts'] ); ?>" class="small-text" /></td></tr>
			<tr><th><label for="rto"><?php esc_html_e( 'Request timeout (seconds)', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><input id="rto" name="request_timeout" type="number" min="3" max="60" value="<?php echo esc_attr( (string) $s['request_timeout'] ); ?>" class="small-text" /></td></tr>
			<tr><th><label for="rl"><?php esc_html_e( 'Outgoing request limit (per minute)', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><input id="rl" name="http_rate_limit" type="number" min="10" value="<?php echo esc_attr( (string) $s['http_rate_limit'] ); ?>" class="small-text" />
				<p class="description"><?php esc_html_e( 'Local throttle applied to both provider calls and public REST endpoints so you never exceed provider quotas.', 'indian-stock-market-live-dashboard' ); ?></p></td></tr>
		</table>
		<?php submit_button( __( 'Save Update Settings', 'indian-stock-market-live-dashboard' ) ); ?>
		<?php echo '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$inner = ob_get_clean();

		self::layout( __( 'ISM Dashboard — Data & Updates', 'indian-stock-market-live-dashboard' ), $inner );
	}

	/**
	 * Signals & screener page.
	 */
	public static function page_signals(): void {
		$s = ISM_Helpers::settings();
		$w = (array) $s['signal_weights'];

		ob_start();
		echo '<form method="post">';
		wp_nonce_field( 'ismd_settings', 'ismd_nonce' );
		?>
		<input type="hidden" name="ismd_action" value="save_signals" />
		<p class="description"><?php esc_html_e( 'Research signals are deterministic rule outputs from actual stored data. Weights must total 100; every signal displays its methodology, data timestamp and disclaimers. Signals are not investment advice.', 'indian-stock-market-live-dashboard' ); ?></p>
		<table class="form-table" role="presentation">
			<tr><th><label for="wt"><?php esc_html_e( 'Trend weight (%)', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><input id="wt" name="w_trend" type="number" min="0" max="100" value="<?php echo esc_attr( (string) ( $w['trend'] ?? 30 ) ); ?>" class="small-text" /></td></tr>
			<tr><th><label for="wm"><?php esc_html_e( 'Momentum weight (%)', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><input id="wm" name="w_momentum" type="number" min="0" max="100" value="<?php echo esc_attr( (string) ( $w['momentum'] ?? 25 ) ); ?>" class="small-text" /></td></tr>
			<tr><th><label for="wo"><?php esc_html_e( 'Oscillators weight (%)', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><input id="wo" name="w_oscillators" type="number" min="0" max="100" value="<?php echo esc_attr( (string) ( $w['oscillators'] ?? 25 ) ); ?>" class="small-text" /></td></tr>
			<tr><th><label for="wp"><?php esc_html_e( 'Position/volume weight (%)', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><input id="wp" name="w_position" type="number" min="0" max="100" value="<?php echo esc_attr( (string) ( $w['volume_52w'] ?? 20 ) ); ?>" class="small-text" /></td></tr>
			<tr><th><label for="sch"><?php esc_html_e( 'Signal cache (hours)', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><input id="sch" name="signal_cache_hours" type="number" min="1" max="72" value="<?php echo esc_attr( (string) $s['signal_cache_hours'] ); ?>" class="small-text" /></td></tr>
			<tr><th><label for="sps"><?php esc_html_e( 'Screener page size', 'indian-stock-market-live-dashboard' ); ?></label></th>
				<td><input id="sps" name="screener_page_size" type="number" min="5" max="100" value="<?php echo esc_attr( (string) $s['screener_page_size'] ); ?>" class="small-text" /></td></tr>
		</table>
		<?php submit_button( __( 'Save Signal Settings', 'indian-stock-market-live-dashboard' ) ); ?>
		<?php echo '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		echo '<h2>' . esc_html__( 'News sources', 'indian-stock-market-live-dashboard' ) . '</h2>';
		echo '<form method="post">';
		?>
		<?php wp_nonce_field( 'ismd_settings', 'ismd_nonce' ); ?>
			<input type="hidden" name="ismd_action" value="save_news" />
			<table class="form-table" role="presentation">
				<tr><th><label for="ni"><?php esc_html_e( 'News items shown', 'indian-stock-market-live-dashboard' ); ?></label></th>
					<td><input id="ni" name="news_items" type="number" min="5" max="50" value="<?php echo esc_attr( (string) $s['news_items'] ); ?>" class="small-text" /></td></tr>
				<tr><th><label for="nrss"><?php esc_html_e( 'RSS feed URLs (one per line)', 'indian-stock-market-live-dashboard' ); ?></label></th>
					<td><textarea id="nrss" name="news_rss_feeds" rows="4" class="large-text code"><?php echo esc_textarea( (string) $s['news_rss_feeds'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Optional. Add RSS feeds you are licensed to syndicate (public newsroom/financial feeds). Every item keeps its original source, date and outbound link.', 'indian-stock-market-live-dashboard' ); ?></p></td></tr>
			</table>
			<?php submit_button( __( 'Save News Settings', 'indian-stock-market-live-dashboard' ) ); ?>
		</form>
		<?php
		$inner = ob_get_clean();

		self::layout( __( 'ISM Dashboard — Signals, Screener & News', 'indian-stock-market-live-dashboard' ), $inner );
	}

	/**
	 * Cache & logs page.
	 */
	public static function page_cache(): void {
		ob_start();
		echo '<form method="post">';
		wp_nonce_field( 'ismd_settings', 'ismd_nonce' );
		?>
		<input type="hidden" name="ismd_action" value="flush_cache" />
		<p><?php esc_html_e( 'Cached entries right now:', 'indian-stock-market-live-dashboard' ); ?> <strong><?php echo esc_html( (string) ISM_Cache::count() ); ?></strong></p>
		<?php submit_button( __( 'Flush Plugin Cache', 'indian-stock-market-live-dashboard' ) ); ?>
		</form>
		<form method="post">
			<?php wp_nonce_field( 'ismd_settings', 'ismd_nonce' ); ?>
			<input type="hidden" name="ismd_action" value="reseed_symbols" />
			<h2><?php esc_html_e( 'Maintenance', 'indian-stock-market-live-dashboard' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Re-import the bundled NSE/BSE symbol catalog (new symbols added in plugin updates).', 'indian-stock-market-live-dashboard' ); ?></p>
			<?php submit_button( __( 'Re-seed Symbol Catalog', 'indian-stock-market-live-dashboard' ) ); ?>
		</form>

		<h2><?php esc_html_e( 'Recent sync log', 'indian-stock-market-live-dashboard' ); ?></h2>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Time', 'indian-stock-market-live-dashboard' ); ?></th>
				<th><?php esc_html_e( 'Provider', 'indian-stock-market-live-dashboard' ); ?></th>
				<th><?php esc_html_e( 'Endpoint', 'indian-stock-market-live-dashboard' ); ?></th>
				<th><?php esc_html_e( 'HTTP', 'indian-stock-market-live-dashboard' ); ?></th>
				<th><?php esc_html_e( 'Duration', 'indian-stock-market-live-dashboard' ); ?></th>
				<th><?php esc_html_e( 'Message', 'indian-stock-market-live-dashboard' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( ISM_Repository::recent_logs( 50 ) as $row ) : ?>
				<tr>
					<td><?php echo esc_html( (string) $row['created_at'] ); ?></td>
					<td><?php echo esc_html( (string) $row['provider'] ); ?></td>
					<td><span class="ismd-mono"><?php echo esc_html( mb_strimwidth( (string) $row['endpoint'], 0, 60, '…' ) ); ?></span></td>
					<td><?php echo esc_html( (string) $row['status_code'] ); ?></td>
					<td><?php echo esc_html( (string) $row['duration_ms'] ); ?> ms</td>
					<td><?php echo esc_html( mb_strimwidth( (string) $row['message'], 0, 90, '…' ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! ISM_Repository::recent_logs( 1 ) ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No API activity logged yet.', 'indian-stock-market-live-dashboard' ); ?></td></tr>
			<?php endif; ?>
			</tbody>
		</table>
		<?php
		$inner = ob_get_clean();

		self::layout( __( 'ISM Dashboard — Cache & Logs', 'indian-stock-market-live-dashboard' ), $inner );
	}

	/**
	 * Docs page.
	 */
	public static function page_docs(): void {
		$docsDir = ISMD_PLUGIN_DIR . 'docs/';
		$files   = array(
			'installation.md'       => __( 'Installation', 'indian-stock-market-live-dashboard' ),
			'api-configuration.md'  => __( 'API Configuration', 'indian-stock-market-live-dashboard' ),
			'shortcodes.md'         => __( 'Shortcodes & Blocks', 'indian-stock-market-live-dashboard' ),
			'developer.md'          => __( 'Developer Guide', 'indian-stock-market-live-dashboard' ),
		);

		ob_start();
		echo '<div class="ismd-docs">';
		foreach ( $files as $file => $label ) {
			echo '<details ' . ( 'installation.md' === $file ? 'open' : '' ) . '><summary><strong>' . esc_html( $label ) . '</strong></summary><div class="ismd-doc-body">';
			$path = $docsDir . $file;
			if ( file_exists( $path ) ) {
				$markdown = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				echo wp_kses_post( wpautop( esc_html( $markdown ) ) );
			} else {
				echo '<p>' . esc_html__( 'Documentation file not found.', 'indian-stock-market-live-dashboard' ) . '</p>';
			}
			echo '</div></details>';
		}
		echo '</div>';

		$inner = ob_get_clean();

		self::layout( __( 'ISM Dashboard — Documentation', 'indian-stock-market-live-dashboard' ), $inner );
	}
}
