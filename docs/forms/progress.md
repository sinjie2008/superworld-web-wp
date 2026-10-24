# Inquiry cart and support forms — completed acceptance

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
