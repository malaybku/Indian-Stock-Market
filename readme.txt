=== Indian Stock Market Live Dashboard ===
Contributors: malaykarmakar
Tags: stock market, nse, bse, nifty, sensex, stocks, charts, screener, watchlist
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A professional Indian stock market (NSE & BSE) information and analysis platform inside WordPress: live dashboard, interactive charts, screener, research signals, watchlists and news.

== Description ==

Indian Stock Market Live Dashboard turns any WordPress page into a modern financial dashboard covering NSE and BSE markets.

**Highlights**

* Market dashboard with 12 indices (NIFTY 50, BANK NIFTY, NIFTY NEXT 50, NIFTY MIDCAP 100, SENSEX, BSE 100, NIFTY IT/FMCG/PHARMA/AUTO/METAL/REALTY), value, change, previous close, open, day high/low and mini sparkline charts.
* Market status (pre-open / open / closed) in IST with last-update timestamp.
* Individual stock pages: quote header, statistics grid (52-week range, volume, market cap, P/E, P/B, EPS, dividend yield, face value, book value, sector), interactive chart, research signal, fundamentals and company news.
* Interactive charts: candlestick / line / area / OHLC-bars, intervals 1m–1M, ranges 1D–MAX, volume pane, SMA / EMA / RSI / MACD / Bollinger Bands / VWAP / Stochastic overlays, zoom & scroll (TradingView Lightweight Charts).
* Top gainers, top losers and most active stocks — daily, weekly and monthly.
* Stock screener with metric filters (price, market cap, P/E, P/B, EPS, dividend yield, volume, sector, exchange) and predefined strategies. Save custom screens per browser.
* Rule-based research signals (Strong Buy → Strong Sell) computed from actual price data with full methodology, limitations and disclaimers. Never random — if there is not enough history, the signal says so.
* Stock comparison for 2–5 symbols: metrics table plus base-100 normalized performance chart.
* Market news and corporate announcements with source, date and original link.
* User accounts integration: personal watchlists, price/percentage alerts, watchlist performance summary.
* Full admin panel: provider management (Financial Modeling Prep, Twelve Data, Alpha Vantage, Demo + adapter system), connection testing, update scheduling, signal configuration, cache & logs, documentation.

**Data integrity policy**

* No exchange-website scraping. Data comes from licensed providers via a pluggable adapter system (`apply_filters( 'ismd_providers', … )`).
* Delayed or end-of-day data is clearly labelled; it is never presented as live.
* If no provider is configured, the plugin runs in a clearly-badged **Demo mode** with simulated values — or shows an explicit "no data" state. Real prices are never fabricated client-side.
* Research signals are automated statistical analysis, **not investment advice** and not SEBI-registered advice. No returns are promised or implied.

== Installation ==

1. Upload the `indian-stock-market-live-dashboard` folder (or the ZIP via *Plugins → Add New → Upload Plugin*).
2. Activate the plugin. Tables are created and the symbol catalog (12 indices + 200+ NSE stocks) is seeded automatically; two starter pages ("Market Dashboard", "Stock Details") are created if your theme does not already have suitable pages.
3. Go to *ISM Dashboard → Providers*, enter your API credentials (or leave the Demo provider), and press **Test connection**.
4. Go to *ISM Dashboard → Data & Updates* and run a manual sync, or wait for WP-Cron.
5. Place shortcodes on pages (see *ISM Dashboard → Documentation*) or add the **ISM Dashboard** block in the editor.

For detailed steps see `docs/installation.md` and `docs/api-configuration.md`.

== Frequently Asked Questions ==

= Does this show real live NSE/BSE tick data? =

Only if you connect a provider that licenses real-time Indian exchange data. The bundled adapters (FMP, Twelve Data, Alpha Vantage) provide delayed or end-of-day data for Indian symbols, and the UI labels it accordingly. Without a provider, the plugin shows clearly-marked demo data or an explicit unavailable state — it never invents prices.

= Is this SEBI-registered investment advice? =

No. Research signals are automated, rule-based statistical analysis of price data for educational purposes. The plugin is not a SEBI-registered investment adviser and signals are not personalized recommendations.

= Which shortcodes are available? =

`[ism_market_dashboard]`, `[ism_market_indices]`, `[ism_top_gainers]`, `[ism_top_losers]`, `[ism_most_active]`, `[ism_stock_screener]`, `[ism_stock_chart symbol="RELIANCE"]`, `[ism_stock_details symbol="TCS"]`, `[ism_market_news]`, `[ism_stock_comparison]`, `[ism_user_watchlist]`.

= Can I add my own data provider? =

Yes. Implement `ISM_Provider_Interface` (extend `ISM_Provider_Abstract` for HTTP retry/rate-limit handling) and register it via `apply_filters( 'ismd_providers', $providers )`. See `docs/developer.md`.

== Changelog ==

= 1.0.0 =
* Initial release: dashboard, stock pages, charts, movers, screener, signals, fundamentals, comparison, news, watchlists, alerts, admin panel, provider adapters, REST API.
