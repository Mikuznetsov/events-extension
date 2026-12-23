---
name: wp-plugin-codex
description: >-
  Extend, review, and maintain the events-extension WordPress plugin following
  strict WordPress Plugin Handbook conventions, WPCS (includes/class-*.php),
  native core APIs (CPT, register_post_meta, add_meta_box, wp_ajax, WP_Query),
  zero-jQuery fetch frontend, and PHP 8.3+/WP 7.2+ security rules.
---

# Events Extension — Codex & WPCS Maintenance Skill

## Structure
- `events-extension.php` — bootstrap, constants, guarded `require_once`, activation/deactivation hooks, deferred `evext_maybe_flush_rewrites()`.
- `includes/class-post-type.php` — CPT `event`, `register_post_meta()`, `user_can_manage()` ACL gate, native meta box, admin columns and sorting.
- `includes/class-frontend.php` — `[events_list]` shortcode, timezone-aware `WP_Query`, Yandex/Google map URL builders, card renderer, conditional `defer` asset loading.
- `includes/class-ajax.php` — `wp_ajax_evext_load_more` / `wp_ajax_nopriv_evext_load_more` with nonce verification and JSON response.
- `assets/css/frontend.css`, `assets/js/frontend.js` — RTL-safe CSS and vanilla JS `fetch`.

## Adding or Changing Features
1. **New meta field:**
   - Add a class constant on `Post_Type`.
   - Register it in `Post_Type::register_meta_fields()` with `show_in_rest => true`, `sanitize_callback`, and `auth_callback`.
   - Render & save it inside `render_meta_box()` / `save_meta_box()`.
2. **Permissions:**
   - Always route checks through `Post_Type::user_can_manage( $post_id )` (filterable via `evext_user_can_manage`).
3. **Dates & Pagination:**
   - Store dates strictly as ISO `Y-m-d`; format for display with `Frontend::format_event_date()`.
   - Keep the deterministic tie-breaker `orderby => [ 'meta_value' => 'ASC', 'ID' => 'ASC' ]` on paginated queries.
4. **Hooks & Docs:**
   - Prefix every new hook with `evext_` and document it in `README.md`.
5. **Verification before commit:**
   - Run `php -l` on all PHP files (PHP 8.3+).
   - Run `phpcs --standard=phpcs.xml.dist` when WPCS is installed.
   - Verify with `WP_DEBUG = true` — zero warnings, notices, or deprecations.
