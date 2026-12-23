=== Events Extension ===
Contributors: mikuznetsov
Tags: events, shortcode, ajax, maps, custom-post-type
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Native WordPress events plugin with CPT `event`, admin meta box, `[events_list]` shortcode, nonce-protected AJAX pagination, and Yandex/Google maps.

== Description ==

Events Extension adds a custom post type `event` using strictly native WordPress core APIs (no ACF, Pods, or external metabox frameworks).

Features:
* Custom post type `event` manageable by Administrators and Editors only.
* Native meta box for `event_date` (ISO `Y-m-d` storage, `d.m.Y` output using WordPress timezone), `event_place`, and optional `event_coords`.
* Shortcode `[events_list per_page="3" map="yandex|google|none"]` displaying upcoming events sorted by date.
* Nonce-protected AJAX "Show more" pagination via vanilla JavaScript `fetch` (no jQuery).
* Lazy-loaded Yandex or Google Maps embed without requiring an API key.
* Conditional asset loading (`defer`).

== Installation ==

1. Upload the `events-extension` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins menu in WordPress.
3. Add events under the Events menu and place `[events_list]` on a page.

== Changelog ==

= 1.0.0 =
* Initial release.
