<?php
/**
 * Plugin Name:       Indian Stock Market Live Dashboard
 * Plugin URI:        https://malayphotography.in
 * Description:       A professional Indian stock market information and analysis platform for WordPress. NSE & BSE indices, live/delayed quotes, interactive charts, screeners, fundamentals, research signals, watchlists and market news — powered by a pluggable market-data provider system.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Malay Karmakar
 * Author URI:        https://malayphotography.in
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       indian-stock-market-live-dashboard
 * Domain Path:       /languages
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

define( 'ISMD_VERSION', '1.0.0' );
define( 'ISMD_DB_VERSION', '1' );
define( 'ISMD_PLUGIN_FILE', __FILE__ );
define( 'ISMD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ISMD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ISMD_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once ISMD_PLUGIN_DIR . 'includes/class-ism-cache.php';
require_once ISMD_PLUGIN_DIR . 'includes/class-ism-helpers.php';
require_once ISMD_PLUGIN_DIR . 'includes/class-ism-symbols.php';
require_once ISMD_PLUGIN_DIR . 'includes/class-ism-install.php';
require_once ISMD_PLUGIN_DIR . 'includes/class-ism-repository.php';
require_once ISMD_PLUGIN_DIR . 'includes/providers/class-ism-provider-interface.php';
require_once ISMD_PLUGIN_DIR . 'includes/providers/class-ism-provider-abstract.php';
require_once ISMD_PLUGIN_DIR . 'includes/providers/class-ism-provider-demo.php';
require_once ISMD_PLUGIN_DIR . 'includes/providers/class-ism-provider-fmp.php';
require_once ISMD_PLUGIN_DIR . 'includes/providers/class-ism-provider-twelvedata.php';
require_once ISMD_PLUGIN_DIR . 'includes/providers/class-ism-provider-alphavantage.php';
require_once ISMD_PLUGIN_DIR . 'includes/providers/class-ism-provider-registry.php';
require_once ISMD_PLUGIN_DIR . 'includes/class-ism-indicators.php';
require_once ISMD_PLUGIN_DIR . 'includes/class-ism-signals.php';
require_once ISMD_PLUGIN_DIR . 'includes/class-ism-news.php';
require_once ISMD_PLUGIN_DIR . 'includes/class-ism-updater.php';
require_once ISMD_PLUGIN_DIR . 'includes/class-ism-rest.php';
require_once ISMD_PLUGIN_DIR . 'includes/class-ism-shortcodes.php';
require_once ISMD_PLUGIN_DIR . 'includes/class-ism-blocks.php';
require_once ISMD_PLUGIN_DIR . 'includes/class-ism-admin.php';
require_once ISMD_PLUGIN_DIR . 'includes/class-ism-plugin.php';

register_activation_hook( __FILE__, array( 'ISM_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ISM_Install', 'deactivate' ) );

/**
 * Main plugin instance accessor.
 *
 * @return ISM_Plugin
 */
function ismd(): ISM_Plugin {
	return ISM_Plugin::instance();
}

add_action( 'plugins_loaded', array( ISM_Plugin::class, 'instance' ) );
