# Superworld API component migration

- Read docs/codex-migration/feature-list.json and progress.md before continuing migration work; resume the first ready unfinished feature.
- Reference frontend and backend are read-only. Restrict implementation to this plugin; preserve existing work, API contracts and legacy shortcodes.
- Migrate API islands only. Elementor owns headers, heroes, static copy, illustrations, diagrams and page layout.
- Use the configured real backend through validated WordPress HTTP/REST adapters. Never fall back silently to fixtures or invent product values.
- Work on one feature per iteration. Use unique IDs, scoped CSS/state and cleanup for multiple Elementor mounts.
- Keep temporary verification scripts/data outside the plugin. Update durable migration evidence after each iteration; PASS requires executed live, functional and responsive verification.
- Do not mutate the working WordPress/backend database for tests, submit inquiries, commit, push, deploy, or update host dependencies.

