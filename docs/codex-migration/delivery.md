# Superworld Core 0.2.0 delivery

The five approved API-powered views are implemented in the existing plugin. Catalog and Specification Search read the independent backend through validated WordPress HTTP/REST adapters; no product data is imported into WordPress. Elementor retains the surrounding layout and static content. See [feature acceptance](feature-list.json) for the authoritative per-feature status and [progress](progress.md) for corrections and executed verification.

## Elementor usage

Add a full-width Elementor container with zero widget padding, then use a **Shortcode** widget:

```text
[superworld_products key="products"]
[superworld_product_category path="general" key="general"]
[superworld_product_family path="general/emc" key="emc"]
[superworld_product_series path="general/emc/a4k" key="series"]
[superworld_spec_search key="spec"]
```

Place each on its intended page, or use distinct keys for multiple components. The [shortcode guide](shortcode-guide.md) covers dedicated catalog permalinks, inquiry integration, stable URL keys, alternative series and optional overview/dimensions/summary/table fragments. Existing `[superworld_catalog]`, `[superworld_parts]` and `[superworld_editorial]` keep their interfaces. No saved Elementor pages were changed.

## Evidence and changed files

| Deliverable | Record |
| --- | --- |
| Page/component scope, dynamic fields and API mapping | [API/component map](api-component-map.md) |
| Modified and added implementation files with SHA-256 | [Change manifest](evidence/changed-files.json) |
| Completion criteria and results | [Feature list](feature-list.json) |
| Real endpoints and 45 guarded PHP checks | [API results](api-test-results.md) |
| Interactions, faults, races, lifecycle and history | [Functional results](functional-test-results.md) |
| Nine-width comparison and scope interpretation | [Visual QA](visual-qa.md) |
| 171 paired API regions / 342 PNGs | [Screenshot gallery](evidence/visual/index.html) |
| Bounded architecture/security review | [Review](evidence/architecture-review.md) |
| Regression/build and 31 PHP syntax checks | [Build/regression](evidence/build-and-regression.json) |
| Port-4173-off verification | [Independent-backend acceptance](evidence/independence.json) |
| Package integrity and runtime checks | [Package validation](evidence/package-validation.json) |
| Known contract/editor limits and blockers | [Limits](blockers.md) |

Security verification preserves fixed upstream operations, strict path/criteria/schema validation, escaping/text-node rendering, response/body limits, TLS verification, blocked redirects, safe resource/destination URLs and existing request budgets. Public JSON POST routes perform read-only searches; they do not mutate product data. Privileged existing health/cache controls retain capabilities/nonces. Review found no remaining blocking defect in the inspected flows; this is bounded verification, not an exhaustive security certification.

## Build and package

From the source checkout, run `npm ci --ignore-scripts`, `npm run build`, `npm test`, then `python tools/package.py` (or `npm run package` where `python3` exists). Keep database-mutating historical fixture tests on a disposable WordPress instance. The installable ZIP is `artifacts/superworld-core-0.2.0.zip`, with one `superworld-core/` root, built JS/CSS, templates, PHP loader/classes, fonts/media and these reports. It excludes `node_modules`, tests, tools, examples, Git files and nested artifacts. The server needs no Node or Composer runtime.

Upload the ZIP using WordPress **Plugins → Add Plugin → Upload Plugin** in the intended installation. Preserve the independently configured `SUPERWORLD_PRODUCT_API_BASE_URL`; [README](../../README.md) describes environment/private-development settings and optional spec route style. The local installation already uses the correct backend; no host configuration/version was changed here. ZIP contents are extracted and checked without activating a replacement or writing to the working database.

Specification Search operates over the backend's at-most-500-item response. Current A4K endpoints provide no live PDF URL and do not supply the static frequency/temperature/SPQ values from the reference template. Those remain unavailable/manual. Inquiry prepares a URL or cancelable event for the host's form; no business inquiry was sent. No critical implementation blocker remains; saved-editor and remote deployment acceptance are outside the executed local widget checks.

## Rollback

A durable copy of the pre-change plugin is `artifacts/superworld-core-0.1.0-backup.zip`; the original snapshot/evidence location is in [baseline](baseline.md). Before reverting, preserve any later user edits. Restore the backup's original plugin files, then remove only migration-added paths identified as `added` in the change manifest. Do not delete uploads, generated business files or unrelated plugins. No database/schema rollback is needed for this migration, which did not create/edit stored pages or product records. No commit, push or deployment was performed.
