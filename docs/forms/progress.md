# Submission lists and deletion · 21 December 2026

MAIN owns both changes in `superworld-wp-pro/wp-content/plugins/superworld-core`, branch `codex/native-elementor-widgets` at `2a41c4c`. Preserve the uncommitted 0.6.1, admin, detail tables, export and mail work. The October graph is stale. Current source confirms that history and notification state live on the parent and immutable item rows use submission_id. Baseline read-only check counted 18 submissions, eight product rows and 13 private files, including IDs 27–41.

1. PASS — shared admin DataTables in Forms Admin, Repository, the list template and scoped assets. EGO exercised 36 records per kind, all four lengths, sorting, filters, column controls, scrolling and selection. Parsed all six downloaded exports. Detail links restored page 2.
2. PASS — individual, current-page and 23-of-24 cross-page deletions, confirmation cancellation, shared files, rollback and partial results passed on isolated WordPress and MySQL. A valid selection returned HTTP 403 after the disposable user lost `manage_options`. Of 72 test records, 61 were deleted with 11 expected survivors, ten remaining products and six files. No orphan was found.

The working site's 18 submissions, eight product rows, 13 files and settings retained their original fingerprints. Live EGO checked both lists, details 34 and 29 and six export responses. [Release evidence and modified paths](../release-forms-management.md#submission-lists-and-deletion) complete this scope. Independent acceptance and final QA data cleanup remain with Dots.

# Individual submission details and Excel · 21 December 2026

Superworld Core in `superworld-wp-pro`, branch `codex/native-elementor-widgets`, baseline `2a41c4c`. MAIN owns both gates in order. Preserve the existing uncommitted 0.6.1, Forms Management, CC and export work, including the three untracked presenter and workbook service files. No schema, historical data, public form, navigation, mail or synchronization changes. The October graph misses the new services and partially parses the templates. Current source and read-only repository results govern.

| Gate | State | Evidence and next action |
| --- | --- | --- |
| 1. Requested Products | PASS | EGO checked IDs 1, 18, 33 and 34, eight product rows, totals, mixed categories, missing values, numeric sort, search, visibility, keyboard scroll, 1280 and 390 px widths. Browser-only rows exercised next, previous and 10/25/50/100. Reload restored the four original rows on 18. All 61 saved values including nulls, SPQ where present, and disposable zero and unit cases checked. Data and settings fingerprints unchanged. |
| 2. Individual workbook | PASS | EGO downloaded all 11 individual XLSX files and 12 bulk XLSX/CSV files. ZIP and openpyxl checks matched 69 populated fields, eight product lines, 66 specification cells including missing values and SPQ, and seven protected references. Six support types, anonymous privacy, table-state independence, filtered exports and before/after bulk equality passed. |

Both gates passed in order. [Release evidence and changed files](../release-forms-management.md#requested-products-and-individual-excel) include the read-only preservation checks. No further implementation is scheduled. Dots owns independent acceptance.

# Forms Management enhancement · 21 December 2026

Local Superworld Core plugin in `superworld-wp-pro`, branch `codex/native-elementor-widgets`, baseline `2a41c4c`. Existing uncommitted 0.6.1 work includes Admin, the three forms templates and the guide. Preserve those changes. One owner, sequential gates, no publication or working-site test writes. The October graph predates the admin changes, so the current PHP, templates and stored snapshots govern.

| Gate | State | Evidence and next action |
| --- | --- | --- |
| 1. Readable details | PASS | EGO checked all 11 records, eight products and seven protected attachment links. ID 34 retained 0.011 and 0.012 µH, 120 mΩ and quantity 2 on the first line. Checked the expanded snapshot at 390 px without overflow. Anonymous, appointment, missing metadata, zero values and history passed. The combined record and attachment fingerprint was unchanged. |
| 2. Filtered Excel and CSV | PASS | EGO downloaded 11 XLSX/CSV pairs. Independent openpyxl, ZIP and CSV checks covered four inquiries, eight product rows, seven support submissions, six individual types, combined date/status/sort, reference search and empty results. Disposable 24-row cases crossed three batches and verified text identifiers, formula protection and late specifications. |
| 3. Optional notification copies | PASS | EGO verified the optional field and form serialization. An in-memory WordPress settings test covered save, reload, clearing, omission, capability denial, case-insensitive duplicates and 13 invalid inputs. The local WP Mail SMTP test captured 18 calls with no delivery to external recipients. |

All three local implementation gates passed in order. See [release notes and file list](../release-forms-management.md) for the evidence, test boundaries and preservation checks. No further implementation is scheduled. Dots owns independent acceptance.

## Historical inquiry cart and support forms acceptance

This record is separate from the completed 0.2.0 product API migration. The authority for this task is the supplied Superworld Core master implementation prompt dated 2026-10-24.

## Current state

| Phase | Status | Evidence / next gate |
| --- | --- | --- |
| Discovery | PASS | All six rendered support forms and inquiry summary/details inspected; reference field matrix and actual API identities recorded. |
| Architecture | PASS | Shared form rules, real resolver, opaque-cookie server drafts, transactional submissions, private uploads/admin/privacy integrated; bounded review defects fixed and retested. |
| Inquiry cart | PASS | 71 browser workflow checks, 33 atomic-cart checks and live modern/legacy/spec selection integration; actual Chrome restart, lost-response replay and failed-write retention verified. |
| Support forms | PASS | Six actual DB types/defaults/URL/dropdown/required rules and failure retention; appointment, anonymous, categories, attachments and validation boundaries verified. |
| Database | PASS | Schema 1.0.0/InnoDB, consent/snapshots/idempotency/rollback, repeat upgrades, cleanup, read-error propagation and lifecycle retention verified on the separate port-3317 database. |
| Administration | PASS | Actual browser/admin/SMTP 22 checks; admin/privacy 19; retry6; full snapshot6; search/filter/pagination/status/CSV/private downloads/settings verified. |
| Security | PASS | Executed CSRF/origin/nonce/capability/limit/upload/idempotency/private-path/read-error/SQL-like-input/escaping checks; bounded review limits are explicit. |
| Responsive QA | PASS | 63 component/width records, 72 paired regions, 20 interaction states, 5 disabled states and 15 race/narrow-widget checks; no measured geometry/style mismatch/overflow/page error. |
| Regression | PASS | Existing JavaScript9 and PHP159 pass; 48 PHP files parse; final build matches captured asset fingerprints; live catalog/legacy/spec regression33 passes. |
| Delivery | PASS | ZIP integrity/extracted PHP/runtime10 pass; distribution source hashes and final checksum are recorded beside the archive. Docs, backup and changed-file manifest supplied. |

No capability is accepted solely because its code exists. The completed [verification report](verification.md), [delivery/rollback record](delivery.md) and [acceptance map](acceptance.json) link executed evidence. Pixel identity is not claimed; visible authoritative-data differences and environment limits remain documented.

## Recovery and constraints

- Authorized plugin: `C:/laragon/www/superworld-wp-dev/wp-content/plugins/superworld-core` (not a Git checkout).
- Before implementation, a recoverable source backup and SHA-256 manifest were created at `C:/Users/sinji/AppData/Local/Temp/sw-forms-20261024/` (`superworld-core-0.2.0-source-backup.zip`, `baseline-hashes.json`). No preexisting user source edits were removed.
- Reference matrix: the same external directory's `reference-matrix.json`, verified against rendered DOM for all six support types. Required support fields are name/email/company/remarks/consent; Anonymous requires only remarks/consent; appointment adds preferred date 1. Inquiry remarks are optional. The two timeline option lists intentionally differ.
- Working WordPress and independent product backend databases must not receive synthetic submission tests. All mutations for verification use the external disposable WordPress and its separate MySQL instance, never the configured working MySQL port 3306.
- Reference frontend and product backend source are inspection-only. No host upgrades, configuration changes, commits, pushes or deployments are authorized.
- The graph transport initially failed, then recovered. Project `superworld-core-migration`, generation `2026-10-22T14:55:26Z`, is stale for changed/new source; asset trees are excluded. Reference graph generation `2026-10-15T01:56:08Z` is also stale. Coverage was checked and current exact source is authoritative.
- Requested parallelism 6 is capped by the runtime's 4 total slots. Two Sol workers handle complex backend/frontend work, one Luna worker handles administration/privacy. Unsupported adaptive effort is represented by supported high/max effort settings. Main owns integration and acceptance. Workers resumed after a usage-limit interruption.

## Completion and handoff

Implementation and isolated acceptance are complete. The installable package is `artifacts/superworld-core-0.3.0.zip`; its final integrity/SHA-256 record is `artifacts/superworld-core-0.3.0-verification.json`. Source rollback uses `artifacts/superworld-core-0.2.0-source-backup.zip`. No commit/push/deployment/working-site submission or host dependency upgrade was performed. Deployment settings and the site's retention policy remain the administrator's operational setup, described in the guide.

Superseded harness failures and actual pre-fix reproductions remain distinguishable from final passes. The final audit additionally corrected read-error false success and explicit admin product-ID/snapshot visibility; dedicated checks verify both. No new permanent test runner was added to the plugin.
