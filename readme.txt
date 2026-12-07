=== IndexPilot ===
Contributors: abdullahalshoyeb
Tags: indexnow, sitemap, 410 gone, technical seo, crawl budget
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Instant IndexNow URL submission with virtual key verification, HTTP 410 Gone crawl-budget cleaner, archive X-Robots-Tag hygiene & XML sitemap auditor.

== Description ==

**IndexPilot** accelerates search discovery and preserves crawl budget with zero frontend weight:

* **Instant IndexNow Pings + Virtual `{key}.txt` Verification:** Automatically pings IndexNow whenever posts, pages, products, or case studies publish or update and serves your key file automatically without uploading files over FTP.
* **Batch URL Submitter & Ring Ledger:** Submit up to 500 URLs at once and inspect response status telemetry right inside WP-Admin.
* **HTTP 410 Gone Crawl Cleaner:** Retire deleted spam/legacy paths with crisp HTTP `410 Gone` responses and prefix wildcard support (`/legacy-spam/*`).
* **Archive Crawl Hygiene & Live Sitemap Inspector:** Automatically emit `X-Robots-Tag: noindex, follow` headers on thin RSS feeds, `?s=` search pages, and author/date archives while inspecting live XML sitemaps in one click.

== Installation ==

1. Upload the `indexpilot` folder to `/wp-content/plugins/` or upload `indexpilot.zip` via Plugins -> Add New.
2. Activate IndexPilot and visit the IndexPilot Studio screen to configure your 32-hex key, HTTP 410 Gone paths, and archive X-Robots-Tag settings.

== Changelog ==

= 1.0.1 =
* Added LICENSE, index guards, Installation readme section, direct AJAX nonce checks, 60s publish ping debounce, and wp_safe_remote_* HTTP hardening.

= 1.0.0 =
* Initial release with IndexNow automation, virtual verification key serving, HTTP 410 Gone rules, archive X-Robots-Tag headers, and live XML sitemap probe.
