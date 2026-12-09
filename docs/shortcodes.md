# Shortcodes & Blocks

All shortcodes are independently usable and share the same design system (light/dark theme, responsive). Each renders a self-contained "app shell" that hydrates itself from the REST API (`ism/v1`) — nothing is static markup.

## Shortcode reference

### `[ism_market_dashboard]`
Complete homepage: market status bar (open/closed, IST clock, last update, data badge), 12 index cards with sparklines, searchable stock directory, and a Gainers / Losers / Most Active tabbed panel with Today / Week / Month switching.
Attributes: `theme="auto|light|dark"`.

### `[ism_market_indices limit="12" style="grid|list"]`
Index cards only. Each card: value, points, %, previous close, open, day high/low, trend indicator and mini chart.

### `[ism_top_gainers limit="10" period="today"]` / `[ism_top_losers ...]`
Top movers tables with sortable columns and a Today/Week/Month period switch. Columns: stock, price, change, change %, volume.

### `[ism_most_active limit="10" mode="volume"]`
Most active by volume or by value, including unusual-volume and near-52-week-high/low views (`mode="volume|value|unusual|near_high|near_low"`).

### `[ism_stock_screener]`
Full screener: metric filters (price, market cap in ₹ Cr, P/E, P/B, EPS, dividend yield, volume, sector, exchange), predefined strategy chips, paginated results (sortable via strategies), plus **Save Screen** / saved-screens select (stored per browser in `localStorage`).

### `[ism_stock_chart symbol="RELIANCE"]`
Interactive chart: candlestick/line/area/bars, intervals 1m–1M, ranges 1D–MAX, volume histogram, SMA20/SMA50/EMA20/VWAP/Bollinger overlays, RSI/MACD/Stochastic sub-panes (synchronized crosshair), zoom & scroll.
Attributes: `symbol` (required), `height="380"`, `range="6M"`, `interval="1d"`.

### `[ism_stock_details symbol="TCS"]`
Complete stock page: quote header (name, logo, NSE ticker + BSE code, price, change, watchlist toggle), key statistics grid (52-week range, volume, market cap, P/E, P/B, EPS, dividend yield, face value, book value, sector/industry), chart, research signal card (verdict, score, reasons, support/resistance, risks, methodology, disclaimers), fundamentals (profile + quarterly/annual tables when the provider supplies them) and company news.

### `[ism_market_news limit="15" category="all"]`
Market news & announcements with category chips, source, publication date and the original article link (opens in a new tab, `rel="noopener noreferrer nofollow"`).

### `[ism_stock_comparison symbols="RELIANCE,TCS,INFY"]`
Compare 2–5 stocks: metrics table (price, market cap, P/E, P/B, EPS, dividend yield, 1M/1Y/5Y performance) plus a base-100 normalized performance chart.

### `[ism_user_watchlist]`
Logged-in users: personal watchlist table with live quotes, performance summary (N stocks · up · down · average %), add/remove, and price/percentage alerts (create + delete, triggered state highlighted). Logged-out visitors get a clear log-in prompt — the component never fakes data.

## Gutenberg blocks

Add the **ISM Dashboard** block in the block editor. In the sidebar you pick a component:

Full Market Dashboard · Market Indices · Top Gainers · Top Losers · Most Active ·
Stock Screener · Stock Chart · Stock Details · Market News · Stock Comparison · User Watchlist

Chart/Details components accept a **Stock symbol**; list components accept an item **limit**.
Blocks are server-rendered through the same code path as shortcodes, so behaviour is identical.
The block is also compatible with Elementor via its Shortcode widget (paste any shortcode above).

## Theming

Every shortcode wrapper accepts `theme="auto|light|dark"`. With `auto`, the dashboard follows
the visitor's `prefers-color-scheme` (plus the toggle button in the topbar, persisted per browser).
Colors: green for gains, red for losses, neutral for unchanged — overridable via the CSS custom
properties documented in the Developer Guide.
