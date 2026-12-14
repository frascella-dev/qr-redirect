# Changelog

## 1.0.0 — 2026-12-14

The first version.

- **The admin on Banco**, the UI kit the frascella.dev plugins share (`@frascella-dev/banco-wp-ui-kit`
  0.3.0: its selects, pickers and empty rows), instead of a copy of it kept in the plugin.

- **Short links on your own domain**: `/qr` (or `/<prefix>/qr`) redirects with 302, 307 or 301
  to a destination you can change at any time, adding UTM parameters the destination does not
  have already and, if asked, the request's own parameters. `/QR`, `/Qr` and `/qr` are the same
  link. Answered on `init` at priority 0, before Polylang and `redirect_canonical`, from an
  autoloaded slug index (no query); the redirect leaves before the opening is written.
- **Anonymous openings**: no cookie, no IP stored (cut to /24 or /48 and hashed with a salt that
  lives one day), device, system and browser families, referring domain, language, country from
  the proxy, `?src=`. Link previews, crawlers, prefetches and scripts counted apart; repeats within
  30 seconds count once; past 60 a minute from one visitor nothing is written; HEAD is answered
  and not recorded. Openings older than 13 months (configurable) are deleted every day.
- **Statistics** per link and for all links over 7 days, 30 days, 12 months or a custom period:
  four totals (openings and visitors against the period before, automatic openings, merged
  repeats), a line chart of openings and unique visitors on one axis (per day, per week past
  three months) with a crosshair, a tooltip and a table view, then ranked bars for links,
  referrers, QR (`src`), devices, systems, browsers, countries and languages. CSV export
  without the hash.
- **The QR code**: clean vector SVG (squares merged into one path, or dots; square or rounded
  corners), 1024 px PNG, L/M/Q/H error correction, the address in upper case for the smaller
  alphanumeric mode, `?src=`, colours, inversion, transparent background, margin, contrast and
  module-size checks in mm. Every combination is decoded back in the tests.
- **The admin** in the family's look (Concierge, Agenda, Chiaro, Postino): Links with search,
  filters, per-row and bulk actions; the editor with a live slug check against the site's pages
  and the QR panel; Statistics; Settings with the cache check.
- **Permissions**: `qr_redirect_manage_links`, and `qr_redirect_view_stats` for clients who only
  read the statistics.
- **Integrations**: PHP hooks, a signed non-blocking webhook, the `qr-redirect/v1` REST API,
  WP-CLI (`wp qr-redirect link|stats|qr|purge`), three abilities for Concierge.
- The suggested privacy policy text; Italian translation; icon, banners and the icon's case study.
