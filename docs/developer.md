# Developer Guide

## Folder structure

```
indian-stock-market-live-dashboard/
├── indian-stock-market-live-dashboard.php   # Bootstrap: constants, includes, activation hooks
├── uninstall.php                            # Conditional data removal
├── includes/
│   ├── class-ism-install.php                # dbDelta schema, seeding, upgrades, starter pages
│   ├── class-ism-symbols.php                # Index + stock catalog (NSE/BSE)
│   ├── class-ism-cache.php                  # Object-cache/transient wrapper (prefix ismd_)
│   ├── class-ism-helpers.php                # Settings, market status, formatting, rate limiter
│   ├── class-ism-repository.php             # All SQL (prepared statements only)
│   ├── class-ism-updater.php                # WP-Cron scheduling + sync jobs
│   ├── class-ism-indicators.php             # SMA/EMA/RSI/MACD/Bollinger/VWAP/Stochastic (pure math)
│   ├── class-ism-signals.php                # Rule-based signal engine + methodology/disclaimers
│   ├── class-ism-news.php                   # Provider news + RSS/Atom sync
│   ├── class-ism-rest.php                   # REST API (namespace ism/v1)
│   ├── class-ism-plugin.php                 # Orchestrator: assets, i18n, ISMD localization
│   ├── class-ism-shortcodes.php             # 11 shortcodes
│   ├── class-ism-blocks.php                 # Dynamic Gutenberg block
│   ├── class-ism-admin.php                  # 6 admin pages + form handling
│   └── providers/
│       ├── class-ism-provider-interface.php
│       ├── class-ism-provider-abstract.php  # HTTP retry/rate-limit/health/logging
│       ├── class-ism-provider-demo.php
│       ├── class-ism-provider-fmp.php
│       ├── class-ism-provider-twelvedata.php
│       ├── class-ism-provider-alphavantage.php
│       └── class-ism-provider-registry.php  # Resolution chain + caching + persistence
├── assets/ (css + js, no build step)
├── docs/
└── languages/
```

All PHP files declare `strict_types=1` and guard with `defined( 'ABSPATH' ) || exit;`.
Conventions: constants `ISMD_*`, classes `ISM_*`, options/transients `ismd_*`, hooks `ismd_*`, tables `{$wpdb->prefix}ism_*`, text domain `indian-stock-market-live-dashboard`.

## Database schema (11 tables, created via dbDelta)

| Table | Purpose | Key columns / indexes |
|---|---|---|
| `ism_exchanges` | NSE, BSE | `code` UNIQUE |
| `ism_stocks` | Symbol catalog | `symbol` UNIQUE, `is_index`, `sector`, `exchange`, `bse_code`, `track` |
| `ism_quotes` | Latest snapshot per symbol | `symbol` UNIQUE |
| `ism_history` | OHLCV candles | UNIQUE(`symbol`,`interval_key`,`ts`) |
| `ism_fundamentals` | Provider fundamentals payloads | `symbol` UNIQUE, JSON `payload` |
| `ism_announcements` | Corporate announcements | `symbol`, `ts` |
| `ism_news` | News items | `url(191)` UNIQUE, `symbol`, `published_at` |
| `ism_watchlists` | Per-user watchlist | `user_id` UNIQUE, `symbols` JSON |
| `ism_alerts` | Price/percent alerts | `user_id`, `symbol`, `alert_type`, `status` |
| `ism_signals` | Cached computed signals | `symbol` UNIQUE, `verdict`, `score`, `generated_at` |
| `ism_sync_log` | Provider call log | `provider`, `endpoint`, `status`, `created_at` |

`ISMD_DB_VERSION` drives `maybe_upgrade()` on `plugins_loaded`; bump it and add migration steps in `ISM_Install::maybe_upgrade()`.

## REST API (namespace `ism/v1`)

Public (per-IP rate limited, X-WP-Nonce enforced by `wp-api-fetch`):
`GET /market/overview`, `GET /movers?type=gainers|losers|active&period=today|week|month&limit=`,
`GET /stock/{symbol}/quote|history|indicators|signal|fundamentals|news`, `GET /search?q=`,
`GET /screener`, `GET /screener/strategies`, `GET /compare?symbols=A,B`, `GET /news`, `GET /status`.

Logged-in users: `GET|POST /watchlist`, `GET|POST|DELETE /alerts` (capability: `is_user_logged_in()`).
Admin: `POST /admin/test-provider`, `POST /admin/sync` (capability: `manage_options`).

Every response packages `{quotes|candles|rows…, source, is_realtime, attribution, is_demo, updated_at}`. The frontend never fabricates values from these — missing data renders an explicit empty state.

## Adding a provider

```php
// wp-content/mu-plugins/my-provider.php
add_filter( 'ismd_providers', function ( array $providers ): array {
    require_once __DIR__ . '/class-my-provider.php';
    $providers['myprovider'] = new My_Provider();
    return $providers;
} );
```

```php
final class My_Provider extends ISM_Provider_Abstract {
    public function id(): string { return 'myprovider'; }
    public function label(): string { return 'My Provider'; }
    public function is_configured(): bool { return (string) $this->credential( 'api_key' ) !== ''; }
    public function is_realtime(): bool { return false; } // be truthful
    public function capabilities(): array {
        return array( 'quotes' => true, 'history' => true, 'intraday' => false,
                      'indices' => false, 'search' => true, 'news' => false, 'fundamentals' => false );
    }
    public function get_quotes( array $symbols ): array {
        $res = $this->http_get( 'https://api.example.com/quotes', array( 'symbols' => implode( ',', $symbols ) ) );
        // map to the standard quote array shape (see interface docblocks)
        return $mapped;
    }
    // get_history(), get_indices(), search(), get_news(), get_fundamentals(), test_connection() …
}
```

`ISM_Provider_Abstract::http_get()` gives you retry-on-transient-failure, per-provider rate limiting, timeouts, sync logging and health tracking. Credentials come from `credentials()` (stored via the admin Providers page). Once registered, the adapter appears automatically in the admin UI and the registry fallback chain.

## Signals engine

`ISM_Signals::compute( array $candles, array $weights )` scores −100…+100 from four weighted buckets (defaults configurable in admin):
trend 30% (SMA20/50/200 position + SMA20/50 cross), momentum 25% (1-month performance + MACD), oscillators 25% (RSI-14 + Stochastic), position/volume 20% (52-week range position + relative volume).

- Requires ≥ 60 daily candles; otherwise returns `insufficient_data` — it never guesses.
- Output includes per-rule reasons, support/resistance, risks, scenarios, methodology text, `generated_at`, and a disclaimer distinguishing automated research from SEBI-registered investment advice. No return promises.
- Results are cached in `ism_signals` for `signal_cache_hours`.

## Frontend integration

Shortcodes render shells with `data-ismd` attributes; `assets/js/ism-frontend.js` hydrates them via `wp.apiFetch` against the localized `ISMD` object (`restUrl`, `nonce`, `loggedIn`, `poll`, `theme`, `stockBase`, `i18n`). Charts use TradingView Lightweight Charts v4 (handle `lightweight-charts`, loaded from unpkg — swap to a local copy via `wp_script_filters` if you self-host assets).

Design tokens are CSS custom properties on `.ismd-app` (`--ismd-up`, `--ismd-down`, `--ismd-flat`, `--ismd-bg`, …); dark mode is `[data-ismd-theme="dark"]`.

## Hooks

Filters: `ismd_providers`, `ismd_settings_defaults`, `ismd_tracked_symbols`, `ismd_signal_weights`.
Actions: `ismd_after_sync_quotes`, `ismd_after_sync_history`, `ismd_after_sync_news`.

## Cron

Schedules: `ismd_1min`, `ismd_5min`, `ismd_15min`, `ismd_30min` (+ WP hourly/daily).
Jobs: `ismd_quotes_sync` (default 1 min), `ismd_history_sync` (hourly, 5-symbol batches via `ismd_history_cursor`), `ismd_news_sync` (30 min). Tracked symbols = tracked stocks ∪ watchlist ∪ alert symbols. `ISM_Updater::reschedule()` runs after settings saves.

## Security checklist (implemented)

- Nonce verification on every admin action and REST call; capability checks (`manage_options`, logged-in).
- All SQL through `$wpdb->prepare()`; ORDER BY whitelisted in the repository.
- All output escaped (`esc_html`, `esc_attr`, `esc_url`); JS renders via `textContent`/`esc()` helper.
- API keys stored autoload-off, never exposed to the frontend or logs.
- Per-IP rate limiting on public REST routes; per-provider outbound rate limiting with retries.
