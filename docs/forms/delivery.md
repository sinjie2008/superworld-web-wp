# Superworld Core 0.3.0 delivery

Status: **PASS — implemented and verified in the isolated acceptance environment.**

The existing plugin now contains a 30-day inquiry cart, all six dynamically switchable support forms, transactional WordPress submissions, private attachments, administrator management and configurable notifications. Existing product APIs, shortcodes, Specification Search, Elementor integration and legacy inquiry contracts are preserved.

## Delivery map

| Required item | Location |
| --- | --- |
| Project/plugin | `C:/laragon/www/superworld-wp-dev` / `wp-content/plugins/superworld-core` |
| Installation ZIP | `artifacts/superworld-core-0.3.0.zip`; final SHA-256/integrity sidecar `artifacts/superworld-core-0.3.0-verification.json` |
| Shortcodes and six types | [guide.md](guide.md) — `[superworld_inquiry_cart]`, `[superworld_support_form type="…" key="…"]` |
| Database/schema | [guide.md](guide.md#storage-and-administration) — four prefix-aware InnoDB tables, version `1.0.0`, non-destructive upgrades |
| Dashboard | Tools → Inquiry Cart Submissions / Support Form Submissions / Form Settings; list/detail/search/type/status/date/order/pagination/CSV/history/protected attachments |
| Cart persistence | [guide.md](guide.md#cart-and-authoritative-product-information) — opaque HttpOnly cookie and server draft; latest activity +30 days; atomic quantities, URL consumption and commit-before-clear |
| Product API | Existing configured real adapter; authoritative revalidation/snapshots, read-only backend, no reference-server dependency |
| Security | [verification.md](verification.md#security-verification), bounded review and executed failure/permission/upload checks |
| Functional tests | [verification.md](verification.md#functional-and-integration-results), linked machine-readable evidence |
| Responsive comparison | [gallery](evidence/visual/index.html), 63 component/width records, 72 paired regions; known differences below |
| Existing regressions | [verification.md](verification.md#final-build-lifecycle-and-distribution-gate) |
| Build and package | [build evidence](evidence/final-build-results.json), [package evidence](evidence/package-verification.json) |
| Modified/created files | [changed-files.json](changed-files.json), SHA-256 comparison with pre-change backup |
| Rollback | Instructions below and `artifacts/superworld-core-0.2.0-source-backup.zip` |
| Remaining limits | Deployment/host mail configuration, actual-data availability and measured visual scope below |

## Implementation files

`src/Forms/` contains configuration, versioned schema, prepared persistence/row locking, visitor sessions, authoritative product resolution, uploads, public REST routes, notifications, administration and privacy adapters. `src/Shortcodes/FormShortcodes.php` renders reusable instances. `templates/{inquiry-cart,support-form,form-fields,admin-forms-*}.php` contains escaped markup. `assets/js/forms*` and scoped `assets/scss/forms*` implement browser behavior/reference styling; `assets/dist/forms.{js,css}` are packaged outputs. Existing Core registration, asset/template allowlists, series/parts/spec selection events, build entrypoints and plugin version were integrated. Exact changes and durable evidence files are enumerated in the manifest.

## Installation and operation

Use the existing WordPress plugin upload/update flow with the completed 0.3.0 ZIP, after an approved deployment backup. Activation or the next version check creates form tables through WordPress; it does not migrate/import catalog products. Keep the existing configured Product API base URL. Add the inquiry/support shortcodes, point catalog inquiry links at the cart page, choose writable private attachment storage outside the webroot and configure notification recipients/transport. The [guide](guide.md) provides the exact settings and shortcode URL rules. Server upload limits must accommodate a 6 MB file plus multipart overhead.

No deployment, commit, push, host upgrade or working WordPress activation/test submission is part of this delivery. The source in the requested plugin directory is updated; all write-based verification uses a separate disposable installation/database. The user's reference server and preexisting read-only source changes remain untouched.

## Rollback without deleting submissions

1. Before applying to a business site, back up its WordPress database, plugin directory and private attachment directory together. The provided 0.2.0 archive is a recoverable **source** backup, not a business-data backup.
2. If rollback is required, deactivate Superworld Core to stop its hooks and scheduled cleanup. Deactivation retains submissions, item snapshots, settings and private files.
3. Restore the backed-up `superworld-core/` directory from `artifacts/superworld-core-0.2.0-source-backup.zip` (single plugin root). Restore approved prior page shortcodes/inquiry destinations if the older version will be used; it does not render the new forms.
4. Activate the restored version and verify existing catalog/Specification Search/diagnostics. Retain the new form tables and private files for a later upgrade or an approved privacy/retention operation. Do not drop tables or delete attachments as part of a source rollback.
5. If reverting business data is explicitly required, use the site's coordinated database/file backup and its approved recovery procedure. A code-only rollback does not undo a saved inquiry.

## Reference fidelity and practical limits

The nine requested widths and all seven components were compared against the real reference. Geometry/style comparisons have zero measured differences in their recorded scope; unmasked screenshots and fingerprints are provided. Pixel identity is not claimed. Source placeholders are replaced by truthful unavailable product-image/data-sheet states when the API supplies none. Real category leaf ordering/capitalization is retained. Invalid filenames remain visible until corrected, and saved submissions show their database receipt in place. These differences are documented in [verification.md](verification.md).

Actual WordPress/Elementor shortcode rendering, multiple mounts and DOM clones/removal were tested. No claim is made about every third-party theme, every Elementor editor version or remote staging. SMTP acceptance proves local wp_mail/PHPMailer delivery and failure handling; production transport/recipient readiness is a deployment setting. Spam controls are bounded local defenses. Business record retention requires the site's policy; only temporary drafts/rates expire automatically. No known unresolved critical or material functional defect remains from this acceptance run. The measured visual differences and environment limits above remain explicit.
