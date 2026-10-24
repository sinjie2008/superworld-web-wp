# Baseline and rollback

- Authorized destination: C:/laragon/www/superworld-wp-dev/wp-content/plugins/superworld-core (ordinary deployed directory, no Git checkout).
- Baseline backup: C:/Users/sinji/AppData/Local/Temp/sw-migration-20261022/superworld-core-baseline.zip (109234 bytes; before dependency installation/source changes).
- Durable delivery copy: artifacts/superworld-core-0.1.0-backup.zip in this plugin checkout (same archive bytes; excluded from the installable ZIP).
- Evidence root: C:/Users/sinji/AppData/Local/Temp/sw-migration-20261022/. Reference capture: reference-baseline.json plus ten reference-*.png screenshots; source reports under reports/.
- Actual host: WordPress 7.1.3, local environment; Elementor, PRO Elements, ACF Pro and superworld-core active. CLI PHP 8.5.12; Node 26.5.0. Existing host versions/configuration are unchanged.
- Independent API configuration already present: http://localhost/Foundational-Electronics-Core-Systems/api; live mode, explicit local/private development permission. No API credentials exposed.
- Existing Elementor pages 12/13 contain [superworld_catalog] / two [superworld_parts] instances. New acceptance rendering will use an isolated in-memory Elementor Shortcode widget, without creating/editing WordPress posts.
- npm test: 9 PASS after installing the pinned lockfile dependencies. npm run build: FAIL because tools/build.mjs is absent from the installed copy. package helper is likewise absent. Build/package tooling must be restored inside the plugin.
- PHP fixture runner changes activation/posts/transients; it was not run against the working database. Read-only live/bootstrap checks and external controlled transport tests will cover PHP instead.
- Reference Git dirty: MEMORY.md, package-lock.json, scripts/dev.mjs, worker/index.js; untracked scripts/preview-redirect.mjs. Backend Git dirty: app/Services/HierarchyService.php and package-lock.json. Preserve these exact user changes.

Rollback: stop temporary verification processes; copy the backup's superworld-core files over the plugin after preserving any later user edits. Delete only migration-added files listed in the final manifest if fully reverting. No database/schema rollback is needed because migration acceptance does not intentionally change stored posts/options/configuration. Archive need not include development node_modules.

Official runtime guidance checked: [models](https://developers.openai.com/api/docs/models), [model selection](https://developers.openai.com/api/docs/guides/model-selection), [multi-agent](https://developers.openai.com/api/docs/guides/agents-api/multi-agent), [prompt engineering](https://developers.openai.com/api/docs/guides/prompt-engineering), [current model guidance](https://developers.openai.com/api/docs/guides/latest-model), [Responses multi-agent](https://developers.openai.com/api/docs/guides/responses-multi-agent), [skill guidance](https://developers.openai.com/blog/rethinking-skills-and-prompts-for-gpt-6-astra). Supported high/max effort settings are used; adaptive is not passed as an API value.

