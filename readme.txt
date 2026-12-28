=== Builder Relay ===
Contributors: nexbrin
Tags: gutenberg, patterns, blocks, sync, templates
Requires at least: 6.2
Tested up to: 7.2
Stable tag: 0.3.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Share Gutenberg block patterns and synced blocks between WordPress sites. No account required.

== Description ==

Builder Relay pairs WordPress sites so patterns and reusable / synced blocks from one site appear in another site’s block inserter.

* Create a pairing code on the site that owns the library
* Redeem the code on the other site — no WordPress admin password
* Refresh the remote library into the **Builder Relay** pattern category
* Import a pattern as a synced block on this site
* Pause, reverse, or share both ways on that connection
* Optional JSON export and import for a single block

The plugin is complete for Gutenberg pairing. You do not need a Nexbrin account.

Builder Relay Pro is a separate product on [nexbrin.com](https://nexbrin.com). It adds support for Elementor and Beaver Builder, plus Multisite and page sync. It is not required to use this plugin.

== Installation ==

1. Upload the `builder-relay` folder to `/wp-content/plugins/` or install from Plugins → Add New.
2. Activate **Builder Relay**.
3. Open **Builder Relay** in the admin menu.
4. On the source site, create a pairing code.
5. On the destination site, enter the source URL and code, then refresh the library.

== Frequently Asked Questions ==

= Do I need an account? =

No. Pairing is site-to-site with a short-lived code.

= Does this sync pages or posts? =

No. This version shares Gutenberg patterns and synced blocks (`wp_block`) only.

= Can I connect more than one remote site? =

Yes. This plugin can pair with more than one remote Gutenberg library. Other builders, page sync, and Multisite are available in Builder Relay Pro on nexbrin.com.

= What happens if I turn off serving? =

The other site cannot fetch your catalog until you turn serving back on. Tokens stay until you remove the connection.

== Screenshots ==

1. Pair a remote site with a short-lived code. No WordPress password is sent.
2. Refresh the remote Gutenberg library and import a synced block.
3. Serve and receive switches pause sharing without deleting the connection.
4. Optional Connect to Nexbrin Cloud requires a consent checkbox first.
5. Cloud and Pro cards stay on this plugin’s Connections screen. Gutenberg pairing works without them.

== External services ==

This plugin can optionally connect to **Nexbrin Cloud**, operated by Nexbrin. Gutenberg site-to-site pairing (pairing codes, catalog refresh, and pattern import) works without an account and without contacting Nexbrin Cloud.

**Peer WordPress site (not Nexbrin Cloud)**

When you create or redeem a pairing code, or refresh a remote library, this plugin contacts only the WordPress site URL you enter (or the paired site). Typical fields: destination site URL, site name, generated site identifier (`site_uuid`), and a connection token. Catalog and pattern bodies travel peer-to-peer between those sites. That traffic is not sent to Nexbrin Cloud.

**Nexbrin Cloud hosts**

When you explicitly consent and Connect, the plugin sends HTTPS requests to Nexbrin Cloud hosts chosen from the site environment (or a constant override). Those hosts also appear as read-only values under Builder Relay → Settings:

* Production API: https://api.builderrelay.com
* Production merchant app / pairing: https://app.builderrelay.com
* Staging API (when `WP_ENVIRONMENT_TYPE` is `staging`, `local`, or `development`): https://staging-api.builderrelay.com
* Staging merchant app: https://staging-app.builderrelay.com

Merchants do not need to type them. Installing the plugin is not consent. No Cloud data is sent until you check the consent box and choose Connect.

**Cloud data sent, and when**

* **Connect (pairing):** `POST /api/v1/stores/pairing` then poll `GET /api/v1/stores/pairing/{id}` — product id `builder-relay`, store URL, site name, site UUID. Poll receives a store token and optional wake (HMAC) callback secret. No pattern or page content.
* **Store snapshot** (`POST /api/v1/stores/sync`, after Connect, on connection changes, heartbeat, or Resync): product id, site UUID, store URL, site name, plugin/Pro version flags, serve/receive switches, and a list of connections (remote URL, remote site UUID, remote name, direction/role, enabled, last OK, health, Cloud pair id). Connection tokens and pairing codes are not included.
* **Traffic summary** (`POST /api/v1/stores/events`, and legacy `POST /api/v1/stores/events/pull` when used): after a library refresh, connection test, or pair apply/resync/revoke when Connected — product id, site UUID, connection id, Cloud pair id, event type, status/ok, direction, remote URL / remote site UUID, item count, duration, error code/message, occurred_at. Pattern or page content is not included.
* **Account:** `GET /api/v1/account/entitlements` — plan label and caps when Connected.
* **Site-pair slots:** `POST` / `DELETE /api/v1/site-pairs` are Cloud APIs for hosted pair records. Local Gutenberg pairing in this zip does not call those endpoints.
* **Disconnect:** `POST /api/v1/stores/disconnect` revokes the store token on Cloud; the plugin clears the local store token and wake secret. Local Gutenberg pairing stays available.

**Inbound Cloud wake (after Connect)**

Nexbrin Cloud may POST signed commands to this site (`/wp-json/builder-relay/v1/cloud/commands/…`) using an HMAC secret issued at Connect. Commands may apply, resync, revoke, ping, or acknowledge pair jobs. The plugin does not execute remote PHP/JS and does not download or run remote plugin code from Cloud for the free WordPress.org zip.

**Not sent to Cloud**

WordPress passwords, pattern/page/post content, customers, admin email, payment credentials, or card data.

Terms of Service: https://nexbrin.com/terms-of-service/

Privacy Policy: https://nexbrin.com/privacy-policy/

When the site environment uses staging Cloud hosts, consent links may use https://dev.nexbrin.com/terms-of-service/ and https://dev.nexbrin.com/privacy-policy/ instead.

Contact: info@nexbrin.com

No Cloud data is sent until you explicitly consent and connect.

== Changelog ==

= 0.3.0 =
* Allow more than one local Gutenberg library connection in this plugin.
* Inbound item and media routes only serve catalog-visible shared library content.

= 0.2.9 =
* Clear remaining Plugin Check warnings (textdomain, input sanitize, custom-table queries, uninstall prefixes).

= 0.2.8 =
* Remove prohibited WP_Query `suppress_filters` usage flagged by Plugin Check.

= 0.2.7 =
* Update Tested up to WordPress 7.2 for the directory listing requirement.

= 0.2.6 =
* Plugin URI points at the Builder Relay product page so it differs from the author URI (WordPress.org header requirement).

= 0.2.5 =
* Do not re-serve Relay-imported library items back to paired sites (stops copy-of-copy growth on bidirectional pairs).
* Refresh returns the Gutenberg library quickly; optional builder-template upserts (when a separate Pro add-on is active) continue in the background.
* Failed Refresh no longer wipes a good Gutenberg pattern cache. Connect shows the last Cloud traffic-event error when reporting fails.

= 0.2.4 =
* Connect Account stays free (Pro not required). Cloud 404s show API path/host for live SaaS debugging; store-sync errors appear on Connect.

= 0.2.3 =
* Expand External services: peer vs Cloud hosts, consent triggers, payloads, wake HMAC, Terms and Privacy URLs.
* Settings shows read-only Cloud API/app and legal URLs (same hosts as Connect).
* WordPress.org name/slug check (2026-11-27): exact name “Builder Relay” not listed; slug `builder-relay` free. Production api/app.builderrelay.com healthy; staging hosts returned 404 at check time (Local still defaults to staging via WP_ENVIRONMENT_TYPE).

= 0.2.2 =
* Soft-revoke and connection updates push a Cloud store snapshot so Remove/Revoke is not a portal no-op.
* Failed catalog pulls report status failed / ok false with unreachable when the peer is down.
* Pair apply / resync / revoke emit traffic events after wake or poll create.

= 0.2.1 =
* Connect opens the Builder Relay Cloud pairing URL in a new tab (same flow as other Nexbrin plugins).
* Local / staging WordPress environments use staging-api.builderrelay.com by default. Mock Cloud is opt-in only.

= 0.2.0 =
* Cloud Connect stores a wake secret so Nexbrin Cloud can apply pairs without waiting for a poll.
* After each library refresh, the plugin reports item count and duration to Cloud when Connected. Local sync still works if that report fails.
* Plan display accepts max servers, clients, and connections, and still understands max_site_pairs.

= 0.1.0 =
* Initial Gutenberg pair: pairing codes, one remote connection, pattern inserter, serve/receive controls, JSON export/import.

== Upgrade Notice ==

= 0.3.0 =
Gutenberg pairing can use more than one remote library. Shared inbound REST now stays inside the catalog.

= 0.2.9 =
Plugin Check warnings cleared for the WordPress.org zip.

= 0.2.8 =
Plugin Check: drop WP_Query suppress_filters.

= 0.2.7 =
Tested up to WordPress 7.2.

= 0.2.6 =
Plugin URI and author URI are distinct for WordPress.org compliance.

= 0.2.5 =
Faster library refresh, no bidirectional copy loops, clearer Cloud event errors.

= 0.2.4 =
Connect Account is free; clearer Cloud 404 reporting for live SaaS testing.

= 0.2.3 =
Clearer External services disclosure and read-only Cloud host URLs in Settings. Local Gutenberg pairing unchanged.

= 0.2.2 =
Revoke and failed-pull traffic reporting for Connected sites. Local pairing unchanged.

= 0.2.1 =
Connect opens Builder Relay Cloud in a new tab. Local sites use the staging API by default.

= 0.2.0 =
Adds Cloud wake support and richer traffic summaries. Local pairing codes are unchanged.

= 0.1.0 =
First public release. Pair two sites to share Gutenberg patterns and synced blocks.
