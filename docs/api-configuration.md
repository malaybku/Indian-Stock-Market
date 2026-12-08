# API Configuration & Data Providers

## How the provider system works

Every market-data source is a **provider adapter** implementing `ISM_Provider_Interface`:

| Capability | Meaning |
|---|---|
| `quotes` | Latest quote snapshot (price, change, O/H/L/C, volume, 52w range, valuation fields) |
| `history` | Historical OHLCV candles |
| `intraday` | Intraday intervals (1m/5m/15m/30m/1h) |
| `indices` | Index quotes |
| `search` | Symbol search |
| `news` | Market/company news |
| `fundamentals` | Profiles & financial statements |

The **Registry** resolves data as: object/transient cache → local database → active provider → fallback providers (in your configured order) → package the response with `{source, is_realtime, attribution, is_demo, updated_at}`. The frontend renders a data badge from exactly these flags, so delayed data is never shown as live.

## Bundled providers

### Demo (default)
Simulated, deterministic data (stable per symbol/day) so you can evaluate the UI. Always badged **Demo data**; `is_realtime = false`; news/fundamentals disabled.

### Financial Modeling Prep (FMP)
- Endpoints used: `/v3/quote/{list}`, `/v3/historical-chart/{interval}`, `/v3/historical-price-full` (with `serietype=candle`), `/v3/search`, `/v3/stock_news`, `/v3/profile`, `/v3/income-statement`.
- Indian symbols are mapped as `RELIANCE.NSE` etc. Coverage of Indian names varies by plan — **verify your plan includes NSE/BSE before relying on it**.
- Data is delayed/EOD; the plugin labels it accordingly.

### Twelve Data
- Endpoints used: `/quote` (batched up to 8 symbols, `exchange=NSE`), `/time_series`, `/symbol_search`, fundamentals endpoints.
- `is_realtime` follows your plan/option setting — configure it honestly so the badge stays truthful.

### Alpha Vantage
- Endpoints used: `GLOBAL_QUOTE` (max 5 symbols/request), `TIME_SERIES_DAILY/WEEKLY/MONTHLY`, `SYMBOL_SEARCH`, `NEWS_SENTIMENT`, `OVERVIEW`.
- Free tier: 25 requests/day, 5/min — the adapter batches and rate-limits, but this tier is only suitable for testing.
- Symbol suffix configurable (default `.BSE`); quota messages (`Note`, `Information`) are detected and treated as failures so fallback kicks in.

## Secure key storage

API keys are stored in the `ismd_settings` option (autoload off) and are never printed in
REST responses, page HTML, or logs. Only administrators with `manage_options` can view/edit
the Providers page, and all saves go through a nonce + capability check.

## Request limits, retries, fallback

Per provider you can set:
- **Rate limit** (requests/minute) — enforced locally before each HTTP call.
- **Timeout** (default 12 s) and **retry attempts** (default 2) — retries only transient failures (HTTP 0/429/5xx), never 4xx client errors.

When a provider fails or lacks a capability, the registry automatically tries your fallback chain. Every call — success or failure — is recorded in `ism_sync_log`, visible in **ISM Dashboard → Cache & Logs**, and provider health (success rate) is shown in **ISM Dashboard → Providers**.

## Test connection

Each provider card has a **Test connection** button. It calls `test_connection()` on the
adapter — a real, minimal API request — and reports the raw result (latency, error message).
It never fakes success.

## What the plugin will not do

- It does not scrape NSE/BSE websites or bypass exchange API restrictions.
- It does not claim any bundled provider provides real-time Indian exchange data — check your provider's licence and coverage for India, and configure `is_realtime` truthfully.
- It does not label cached or delayed data as live.

## Adding a new provider

See the *Developer Guide* (`docs/developer.md`) — you implement one class and register it with
`apply_filters( 'ismd_providers', $providers )`; the admin UI, registry, fallback chain, caching
and logging pick it up automatically.
