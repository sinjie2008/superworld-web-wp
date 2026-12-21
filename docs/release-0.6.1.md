# Superworld Core 0.6.1

Local admin navigation patch for v0.6.0, verified on 21 December 2026. The baseline is `2a41c4c` on `codex/native-elementor-widgets`. No schema upgrade, additional plugin, catalogue sync or publication is required. The database schema remains 2.0.0.

## Navigation

In 0.6.0 the sidebar listed Native Widgets, Core, API & Database Management, Inquiry Cart Submissions, Support Form Submissions, Form Settings and Public Route Management. The parent opened Native Widgets. The forms screens also linked to Core Diagnostics.

The parent now opens **API & Database Management → API & Sync**. WordPress displays four submenus in this order.

| Sidebar | Tabs in order | Existing page slugs |
| --- | --- | --- |
| API & Database Management | API & Sync · Database · Logs | `superworld-database` with `tab=api`, `database` or `logs` |
| Forms Management | Inquiry Cart Submissions · Support Form Submissions · Form Settings | `superworld-inquiries`, `superworld-support`, `superworld-form-settings` |
| Public Route Management | Routes · Redirects · Settings | `superworld-public-routes` with `tab=routes`, `redirects` or `settings` |
| Native Widgets | None | `superworld-native-widgets` |

The original inquiry page is the Forms Management landing page. Support and settings remain addressable as hidden WordPress screens. Existing notification links and submission IDs still work. The old `admin.php?page=superworld` and `admin.php?page=superworld-core` URLs display API & Sync. Older Tools bookmarks redirect to the corresponding admin screen with their query parameters.

## Behavior

- **Check API health** uses the active connection's HTTP client to request `/health` directly. The normal response validator checks the upstream status, database connection and read-only flag. Local snapshots, the fallback cooldown and unsaved candidate URLs cannot answer the probe. The result is a WordPress notice. The website runtime status remains separate.
- **Validate & Connect** continues to validate the selected endpoint and apply a connection. The health check does none of the activation, validation-report, cache, recovery or snapshot writes.
- The standalone Core entry, Core Diagnostics tab and Invalidate catalog cache button are retired. Existing cache services, the protected `superworld_cache_clear` action and the `superworld_core/admin_after_diagnostics` hook remain. A successful legacy clear returns to API & Sync.
- Form filters and sort order survive pagination, detail navigation, status updates and the return link. CSV export uses the same filters across all pages. WordPress now displays save confirmations as well as validation errors. Management actions show success, warning or failure feedback and re-enable controls after errors.
- Admin access still requires `manage_options`. Existing nonce actions, attachment ownership checks, route revisions, saved options, public API contracts, synchronization, widget controls and public routing policies are unchanged.

## Verification

The release ZIP was extracted over an isolated installation of the previous ZIP using WordPress 7.2, PHP 8.5.12 and MySQL 8.4.3. Test writes were confined to disposable data. The active local API was checked using read-only requests. Mail was intercepted. EGO Browser was used for the interactive checks.

| Area | Result |
| --- | --- |
| Navigation | Passed all four entries, parent target, nine tabs, single active states, form details, invalid-tab defaults, old URLs and Tools redirects. |
| Health | Reproduced the 0.6.0 false success during fallback with zero upstream requests. In 0.6.1 each valid check made one request for healthy, HTTP 503 and invalid health responses across Live API, Local Database, Automatic Fallback and legacy configuration. Bad nonces returned 403 with no request. Settings, runtime state, cache generation, snapshots, records, jobs and logs had identical before/after fingerprints. The configured local upstream also passed in Local Database mode. |
| Forms | Passed 25 synthetic rows per kind, combined filters with punctuation, ascending order, page two, empty results, all 22 filtered CSV rows per kind, details, status history and redirects. Verified private download bytes, invalid IDs, wrong associations, wrong kind and bad nonces. |
| Settings | Passed recipient validation, save and reload, secret redaction and retention, explicit removal, missing challenge, rejection and successful enablement. Turnstile Siteverify responses were simulated. No live Cloudflare challenge was attempted. Native Widgets saved unchanged settings. |
| Management | Passed database check, repair, confirmation guards, valid and invalid source choices, connection success and failure, logs, legacy clear redirect and cache feedback. Tested restore and cancellation with synthetic snapshot and job records, including stale job refusal. No catalogue sync started. |
| Public routes | Passed route tester, settings, rule add, edit, toggle and removal, disabled redirect, invalid path, stale revision and nonce rejection on isolated data. |
| Permissions | A subscriber was denied access to 16 screen and action requests. Administrator nonce and failure paths were checked separately. |
| Package | 408 focused HTTP assertions passed, plus isolated snapshot checks and 18 existing JavaScript tests. All 143 packaged PHP files passed syntax checks. The ZIP passed CRC, single-root, membership, byte comparison and SHA-256 checks. All 507 entries match the workspace and the extracted copy. Exactly 14 runtime files differ from 0.6.0. |

The broader historical PHP suite passed 148 assertions on each release and then stopped at the identical `deactivation unregisters editorial rewrite owners` assertion in `tests/php/run.php`. The current deactivation hook leaves the fallback editorial post type registered for the remainder of that request. A separate reactivation succeeded. The test site did not include optional ACF or Elementor, so no editor integration result is claimed. These items are outside the admin patch.

## Changed files

| Area | Paths |
| --- | --- |
| Version and registration | `superworld-core.php`, `src/Core/Plugin.php`, `src/Website/AdminMenu.php` |
| Diagnostics and action feedback | `src/Controllers/DiagnosticsController.php`, `src/Sync/Admin.php`, `src/Sync/admin-sync.js` |
| Forms | `src/Forms/Admin.php`, `templates/admin-forms-list.php`, `templates/admin-forms-detail.php`, `templates/admin-forms-settings.php` |
| Public route admin | `src/PublicRoutes/Admin.php`, `src/PublicRoutes/Module.php`, `templates/admin-public-routes.php` |
| Native Widgets admin | `src/Elementor/Native/Admin.php` |
| Documentation | `README.md`, `TESTING.md`, `docs/forms/guide.md`, `docs/release-0.6.1.md` |

## Package and rollback

- Installable archive — `artifacts/superworld-core-0.6.1.zip` (4,043,766 bytes)
- Checksum file — `artifacts/superworld-core-0.6.1.zip.sha256`
- SHA-256 — `b35085580f9d7451cdebb75cce2a3614423f3d15eb154dacde5b72de616a7483`

For an authorized rollback, replace the plugin files with the preserved `artifacts/superworld-core-0.6.0.zip` after verifying its adjacent checksum. Retain the existing database, options, uploads and private attachment directory. No database rollback or synchronization is needed for this patch.
