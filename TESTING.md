# Verification

## Admin navigation and actions in 0.6.1

See the [release verification matrix](docs/release-0.6.1.md#verification) for the disposable WordPress checks, browser coverage and the existing editorial deactivation test failure. Use isolated data for action tests. A health check must make exactly one request to the active upstream even when a working local snapshot can answer health queries. Compare settings, fallback state, cache generation and snapshot data before and after. Do not start a catalogue sync for this test.

## Inquiry and support forms — 2026-10-24

The 0.3.0 inquiry cart, all six support types, private attachments and administration are verified separately from the earlier read-only migration. See [the form verification report](docs/forms/verification.md), [delivery/rollback](docs/forms/delivery.md), and [paired responsive gallery](docs/forms/evidence/visual/index.html). Database and email mutations use a fresh external WordPress and a separate MySQL instance on port 3317 with synthetic data and a loopback SMTP sink. The working WordPress database and independent product backend are not mutation targets. Temporary verification runners remain outside this plugin. Historical results below retain their original scope.

## Current API migration — 2026-10-23

The current local run uses PHP 8.5.12, WordPress 7.1.3, Elementor 4.3.0, the installed ACF Pro/Pro Elements host, Node 26.5.0 and headless Chrome. Existing dependencies and host versions were retained. All live acceptance data comes from the independently configured MySQL-backed API; fixture mode is disabled.

Migration reports are in [docs/codex-migration](docs/codex-migration/progress.md): [API checks](docs/codex-migration/api-test-results.md), [functional checks](docs/codex-migration/functional-test-results.md), [visual QA](docs/codex-migration/visual-qa.md), and the authoritative [feature status](docs/codex-migration/feature-list.json). The feature list records acceptance separately from code compilation.

The external verification harness loads the actual WordPress and Elementor Shortcode widget without creating posts/pages. It blocks SQL mutations before execution, disables cron/unrelated external HTTP, uses request-local object cache, and excludes unrelated host stylesheet regeneration. Real read-only upstream requests still execute through the plugin. No actual inquiry is submitted. Temporary runners remain outside the plugin, under the local evidence directory named in the reports.

Executed: 9/9 existing JavaScript regression tests, 31 PHP syntax checks and 45/45 guarded PHP adapter/input/output checks pass. The final rebuild produces the same component bundle hashes used in browser acceptance. All five real Elementor widget mounts, live search/sort/multiple filters/pagination, retained selections, canceled Inquiry URLs, loss calculation, browser Back, duplicate clones, request races and unmount/remount checks pass. Controlled HTTP/malformed/timeout failures recover with no page exceptions. All five components also pass with port 4173 stopped. The [delivery record](docs/codex-migration/delivery.md) links package integrity and runtime validation separately from live widget acceptance.

Responsive QA passes at 320, 375, 390, 430, 768, 1024, 1280, 1440 and 1920px: 45 page/width combinations, 171 paired regions with matching dimensions and zero page overflow. Direct document-coordinate captures avoid scrolling fixed headers over API content. The final reference uses its standard production build in a source-identical temporary copy; development diagnostic overlays are excluded by that build. No product values or API regions are masked. Raw pixel identity is not claimed; rasterization and absent static examples are explained in the visual report.

## Historical foundation checks

The remaining notes describe the earlier fixture-based foundation environment and its existing optional runners. They are retained for source-checkout development; their unavailable external services do not describe the current local live-API migration run above.

Use a disposable WordPress database and filesystem. The runner refuses `WP_ENVIRONMENT_TYPE=production`; it activates the plugin, tests actual WordPress APIs, uses transients/temporary posts and never touches the external catalog database.

## Verified offline environment

- PHP 8.3.35, WordPress 7.1.3, MariaDB 11.4.
- ACF Free 6.8.10 (official source `fa4ceb7b2773ac520d9b3c36d7271853bccd7a8f`).
- Elementor 4.4.0, official GitHub build `4.4.0-latest-1792145704`. This is a latest/nightly build, not a claim about every V4 version.
- Node 24.19.0, npm 11.9.0, Chromium 154; Playwright Core 1.56.1 and jsdom 26.1.0 are pinned in this plugin's lockfile.
- Backend source contract SHA `c10faf4b5314668f7695a9c138a8e9333bee469d`, read-only. Fixture identifiers/values are synthetic; no real product records were accessed.

The development containers used the official WordPress manifest `sha256:81a34254acaa6ff3b9a67268c2745e9a041c4094cbe5ccd35b75ed3bbdc033b5` and MariaDB manifest `sha256:1292844148b311e4ed4300022a996d39083f415a963e970cf47cad1b3b18e3a6`. They are isolated from the backend repository and database. Live processes and test database state are not part of the installable plugin.

## Commands from the source checkout

```bash
cd superworld-core
npm ci --ignore-scripts
npm run build
npm test
php tests/php/run.php /actual/path/to/disposable/wordpress
npm run package
```

PHP tests use real WordPress HTTP request hooks to provide source-derived mock transport responses; they do not replace WordPress with stubs. The runner covers all public/spec request mappings, flat/nested errors, health/tree/resolution/series/fields/parts/facets/search, pagination/empty results, unsafe inputs, network/JSON/schema/size/redirect errors, timeout/TLS options, cache hits/invalidation/no-store, shortcode escaping/navigation, REST permissions/rate budget, activation/deactivation and actual ACF/Elementor PHP tags. Optional ACF/Elementor cases print BLOCKED if those host plugins are absent. **9 JavaScript tests PASS**, including repeated initialization, isolation, stale requests, multi-value filter encoding and cleanup on removal/replacement. Exact latest assertion counts and archive installation results are in repository `docs/TESTING.md`.

For this task the equivalent PHP command ran inside the actual test container:

```bash
docker --host=unix:///var/run/docker.sock exec sw-foundation-wp \
  php /var/www/html/wp-content/plugins/superworld-core/tests/php/run.php /var/www/html
```

For another installation use its actual WordPress path, not this task's container names. Bind-mounted source directories must be readable by the PHP web user (normal directory 0755/file 0644 permissions); CLI-only success does not establish HTTP readiness. The packaged ZIP supplies normal readable permissions.

## Browser smoke

Install/activate ACF, enable explicit local fixture mode, then run the standard-API sample creator:

```bash
php examples/create-poc.php /actual/path/to/disposable/wordpress
```

It prints the created Page ID. Supply that installation's actual published Page URL. The fixture deliberately contains two tables with page size 1 so the second page is exercised:

```bash
SW_WP_TEST_URL="$ACTUAL_PUBLISHED_TEST_PAGE_URL" \
  SW_CHROMIUM=/actual/path/to/chromium \
  node tests/browser/smoke.mjs
```

The smoke checks two-instance isolation, real WordPress REST page two/previous-page/filter/search/page-size responses, retained selections/inquiry parameters, browser console/page/HTTP errors and viewport overflow at 390/768/1440. The inspected task instance used its internally created loopback endpoint `http://127.0.0.1:8887/?page_id=5`; this is not the user's staging address or a public preview. Screenshots are written to `/tmp/sw-parts-{width}.png`; inspect them for layout issues alongside the DOM checks. The test does not compare the component foundation to every original page or claim a complete responsive migration.

## External acceptance

That historical fixture run did not have a live Tailscale API, user staging URL or Elementor MCP. The current migration separately verifies the real local backend and actual Elementor widget rendering; no remote staging or editor MCP operation is claimed. `tests/php/live.php` still requires an explicitly configured actual `SW_PRODUCT_API_BASE_URL` and uses data-derived paths, never guessed SKUs.

Published WordPress rendering and the Elementor PHP tag are different from native Atomic element creation/edit/save, editor preview, ACF Pro dynamic tags and MCP operations. Record those outcomes separately in repository `docs/TESTING.md` and follow `examples/elementor-poc.md`. The plugin does not claim universal Elementor editor compatibility.
