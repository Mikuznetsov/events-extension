# AGENTS.md

## Project
Repository for the **Events Extension** (`events-extension`) WordPress plugin.
It registers CPT `event` with native meta fields, admin meta box, `[events_list]` shortcode, nonce-protected AJAX pagination, and Yandex/Google map embeds.

## Technical baseline
- WordPress `7.2+`
- PHP `8.3+` with `declare(strict_types=1);`
- Namespace: `Events_Extension`
- Text domain: `events-extension`
- Plugin slug: `events-extension`
- Prefix for functions, constants, options, hooks, CSS classes: `evext_` / `EVEXT_` / `.evext-*`
- Meta keys: `event_date` (ISO `Y-m-d`), `event_place`, `event_coords` (`lat,lng`)

## Architecture rules (WordPress Codex / WPCS)
- Strictly follow **WordPress Plugin Handbook** and **WPCS** (`includes/class-*.php`, tabs, spaces inside parens, Yoda conditions, complete PHPDoc blocks).
- Do NOT introduce PSR-4 `src/` layouts, DI containers, ORMs, Composer runtime dependencies, or third-party field plugins (ACF, Pods, Metaboxes).
- Keep the plugin minimal: `events-extension.php` + `includes/class-post-type.php` + `includes/class-frontend.php` + `includes/class-ajax.php` + `assets/`.
- Prefer vanilla ES6+ JavaScript (`fetch`) and native WordPress APIs — zero jQuery, no mandatory build step.
- Use CSS logical properties (`margin-block`, `padding-inline`) and CSS custom properties (`--evext-*`).

## Security & compatibility rules (non-negotiable)
- `defined( 'ABSPATH' ) || exit` at the top of every PHP file.
- CPT management is restricted to Administrator and Editor via `capability_type => 'page'`, `map_meta_cap => true`, and `Post_Type::user_can_manage( $post_id )`.
- Every state-changing or AJAX handler must verify a nonce (`wp_verify_nonce` / `check_ajax_referer`).
- Sanitize all inputs (`sanitize_text_field`, `absint`, `Post_Type::sanitize_date`, `Post_Type::sanitize_coords`).
- Escape all outputs (`esc_html`, `esc_attr`, `esc_url`).
- Use `wp_date()` / `wp_timezone()` for dates — never raw UTC `date()`.
- Never call `flush_rewrite_rules()` on `init`; use the deferred `EVEXT_REWRITE_OPTION` flag flushed on `wp_loaded`.
- Enqueue frontend assets strictly when `[events_list]` renders (`defer` strategy).

## Release & Git rules
- Keep commits small, focused, and verified with `php -l`.
- Exclude `.agents/`, `AGENTS.md`, `.github/`, and `phpcs.xml.dist` from production release archives via `.distignore`.
- Do not add fake placeholders or unused abstractions. When unsure, choose the simpler WordPress-native implementation.

For plugin extension conventions, read `.agents/skills/wp-plugin-codex/SKILL.md`.
