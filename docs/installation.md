# Installation

## Requirements

- WordPress 6.0+ with pretty permalinks enabled (for stock detail URLs)
- PHP 8.1 or newer
- MySQL 5.7+ / MariaDB 10.3+
- An HTTPS site is recommended (REST + nonce-based requests work on HTTP too, but HTTPS is best practice)

## Install from ZIP

1. In WP Admin go to **Plugins → Add New → Upload Plugin**.
2. Choose `indian-stock-market-live-dashboard.zip` and click **Install Now**.
3. Click **Activate**.

## Install from files

1. Copy the `indian-stock-market-live-dashboard/` folder to `wp-content/plugins/`.
2. Activate **Indian Stock Market Live Dashboard** in *Plugins*.

## What happens on activation

- 11 custom tables are created with `dbDelta` (see *Developer Guide* for the schema):
  `ism_exchanges`, `ism_stocks`, `ism_quotes`, `ism_history`, `ism_fundamentals`,
  `ism_announcements`, `ism_news`, `ism_watchlists`, `ism_alerts`, `ism_signals`, `ism_sync_log`.
- The symbol catalog is seeded: 2 exchanges (NSE, BSE), 12 indices, and 200+ listed companies (symbol, name, sector, industry, BSE code).
- WP-Cron schedules are registered (`ismd_quotes_sync`, `ismd_history_sync`, `ismd_news_sync`).
- Two starter pages are created if they don't exist:
  - **Market Dashboard** — contains `[ism_market_dashboard]`
  - **Stock Details** — the base URL used by every stock link (`/stock/SYMBOL/`)
  Their page IDs are stored in options `ismd_dashboard_page_id` and `ismd_stock_page_id`.

## Configure a data provider (important)

Out of the box the plugin uses the **Demo provider** (clearly badged "Demo data" everywhere; values are simulated and deterministic — useful for layout/testing but NOT real market prices).

To use real data:

1. Go to **ISM Dashboard → Providers**.
2. Pick a provider (Financial Modeling Prep, Twelve Data or Alpha Vantage), paste your API key, set request limits, and press **Test connection**.
3. Choose it as the **Active provider** and optionally order **fallback providers** (used when the active one fails or lacks a capability).
4. Save.

Then go to **ISM Dashboard → Data & Updates** and click **Sync now** (or wait for WP-Cron). Quotes, history and news begin populating the dashboard.

## Verify it works

- Open the Market Dashboard page — index cards and movers tables should render.
- The **Data** badge in the status bar shows *Live* (real-time provider), *Delayed / EOD*, or *Demo data*.
- **ISM Dashboard → Overview** shows last successful sync times per job.
- **ISM Dashboard → Cache & Logs** shows the sync log (per provider, per call: status, duration, errors).

## Uninstall

Deactivating keeps all data. Deleting the plugin removes data **only** if
**ISM Dashboard → Data & Updates → "Remove all data on uninstall"** was set to *yes*
(option `ismd_delete_data_on_uninstall`). Otherwise tables and options are kept.

## Cron note

WP-Cron only runs on page requests. For consistent intraday updates on low-traffic
sites, disable `DISABLE_WP_CRON` in `wp-config.php` and add a real cron job:

```
* * * * * curl -s https://example.com/wp-cron.php?doing_wp_cron >/dev/null
```
