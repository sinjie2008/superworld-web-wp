# Superworld Core 0.6.1

Installable WordPress components for the existing standalone PHP MVC Public Product API V1, including the five API-powered product and Specification Search views, a persistent inquiry cart and six dynamic support forms. Requires PHP 8.3+ and WordPress 6.8+. Elementor and ACF are optional. Elementor retains the surrounding page layout and static content. Current form documentation and delivery evidence are in [docs/forms](docs/forms/delivery.md); the earlier API migration is preserved in its [migration record](docs/codex-migration/progress.md).

See the [0.6.1 release notes](docs/release-0.6.1.md) for the admin menu, compatibility, verification and rollback details.

## Repository scope

This repository contains only the **Superworld Core WordPress plugin**. The GitHub repository is named `superworld-web-wp`; the installed plugin directory and packaged ZIP root remain `superworld-core/`.

The source includes PHP, templates, ACF definitions, JavaScript/SCSS, built runtime assets and local fonts, development tests, build tools and documentation. WordPress core, themes, other plugins, the separate product backend/reference website, dependency directories, private uploads, databases, backups and local verification evidence are excluded. Historical verification documents refer to evidence retained in the original development workspace; those evidence files are not uploaded to this repository.

For a source checkout, keep the installed folder name:

```bash
git clone https://github.com/sinjie2008/superworld-web-wp.git superworld-core
```

To install through WordPress's plugin uploader, build the plugin ZIP with `python tools/package.py` and upload the generated `artifacts/superworld-core-0.6.1.zip`. GitHub's automatic source archive has a different root directory; the packaging command supplies the intended `superworld-core/` root.

## Install

1. Build or use `artifacts/superworld-core-0.6.1.zip`. In an authorized WordPress installation, use **Plugins → Add Plugin → Upload Plugin**, upload the ZIP, install and activate. The ZIP contains the `superworld-core/` root and built assets; Composer/Node are not needed on the WordPress server.
2. Use the saved connection in **Superworld Core → API & Database Management → API & Sync**. For installations using the legacy configuration, set the backend base ending in `/api` before WordPress loads in `wp-config.php`.

   ```php
   define('SUPERWORLD_PRODUCT_API_BASE_URL', getenv('SW_PRODUCT_API_BASE_URL'));
   ```

   Configure that environment variable in the host's approved settings, or use your actual non-secret URL in server configuration. An unset URL renders a safe unavailable message; it never uses demo products automatically.
3. In **API & Sync**, click **Check API health** to test the active upstream directly. This works in Local Database and Automatic Fallback modes. **Validate & Connect** separately validates and applies a selected connection.
4. Add `[superworld_products]` or `[superworld_spec_search]` to an Elementor **Shortcode** widget. The [shortcode guide](docs/codex-migration/shortcode-guide.md) covers all five components, page links and multiple instances. Existing `[superworld_catalog]` and `[superworld_parts]` remain supported.
5. Add `[superworld_inquiry_cart]` to the configured inquiry destination and `[superworld_support_form type="technical-support" key="main-support"]` to a support page. See the [form guide](docs/forms/guide.md) for all six types, instance-scoped deep links, private storage and notifications. The form tables and local catalogue storage use the existing installer. The product backend remains read-only.

Managed connections use direct cURL with DNS pinning. The legacy client uses the WordPress HTTP API. Checking API health does not start synchronization.

## Offline development

On a **non-production** disposable WordPress site, set:

```php
define('WP_ENVIRONMENT_TYPE', 'local');
define('SUPERWORLD_API_MODE', 'fixture');
```

The sample series path is then `general/emc/ax-10` with clearly synthetic fixture parts. Fixture files are source-checkout test resources, excluded from the installable live package. Remove fixture mode before production or live acceptance. In development only, `SUPERWORLD_ALLOW_PRIVATE_API=true` permits the one explicitly configured private/HTTP base. It does not configure a VPN, bypass the environment policy or disable TLS checks.

## Components and editorial content

- `[superworld_catalog path="<optional-category-path>"]`: server-rendered dynamic hierarchy. It resolves the `sw_path` query parameter for catalog navigation, independently of the standalone SPA; a configured category restricts navigation to its subtree.
- `[superworld_parts path="<series-path>" per_page="10" inquiry_url="<optional-same-site-page>"]`: dynamic columns, facets, search, server pagination and per-instance inquiry selection. Selection saves validated products to the visitor's cart; Inquiry opens the same-site destination containing `[superworld_inquiry_cart]`. Repeated `inquiry`/`sku` URL parameters and the cancelable `superworld:inquiry` event remain compatible. The initial table is readable without JavaScript; interaction requires JavaScript.
- `[superworld_editorial field="hero_title"]` or `hero_intro`: escaped ACF content from the current page/editorial post. Other field names are rejected.
- Editorial CPTs: `sw_news`, `sw_event`, `sw_announcement`, with normal WordPress editing and REST support. No product CPT is created; the new form tables store submissions, submitted product snapshots and temporary cart/rate state.
- `acf-json/` is the single schema source for shared hero fields (Pages and the three CPTs) and event dates. PHP appends this load path and registers the same JSON definitions when needed. It does not redirect other plugins' ACF save paths. Modify schemas in source rather than maintaining duplicate PHP definitions. ACF Pro repeaters are not required or claimed tested.
- Optional Elementor **Superworld Hero Title** text dynamic tag uses the documented registry and Atomic bridge. Native layout and marketing content remain Elementor elements. Shortcode-generated children are not individually editable native elements.

The new interfaces are `[superworld_products]`, `[superworld_product_category path="general"]`, `[superworld_product_family path="general/emc"]`, `[superworld_product_series path="general/emc/a4k"]` and `[superworld_spec_search]`. Paths can use the documented reference aliases or exact API hierarchy paths. The selected data source determines whether these views read the API or a saved local snapshot.

Public GET routes under `superworld/v1`: `tree`, `resolve`, `categories`, `series`, `fields`, `parts`, `facets`, `search`. Path resources take the exact `path` query argument. `parts` accepts `page`, `per_page` (1–100), `search`, `sort`, `direction` and nested `filter[field]`/`filter[field][]`; `search` takes `q`. Existing responses remain decoded data; errors use the normal WordPress REST error structure.

Specification Search adds `GET spec-search/root-categories`, `GET spec-search/product-categories?root_id=…`, `POST spec-search/facets` with JSON `{ "category_ids": […] }`, and `POST spec-search/products` with JSON `{ "category_ids": […], "filters": {} }`. These read-only searches return `{success,data,correlationId}`. They use the independent configured product backend, never the reference frontend server. Directory-style backend routes are the default. Set `SUPERWORLD_SPEC_SEARCH_ROUTE_STYLE` to `php` only for a backend exposing the equivalent `.php` endpoints. See the [API map](docs/codex-migration/api-component-map.md).

## Build, test and package from source

```bash
cd superworld-core
npm ci --ignore-scripts
npm run build
npm test
php tests/php/run.php /actual/path/to/disposable/wordpress
python tools/package.py
```

The historical PHP runner requires an activated plugin, a non-production WordPress database and source fixture files. It changes temporary posts/transients and activation state; run it only against a disposable database. Migration verification uses an external harness that blocks SQL writes before execution and real backend read-only requests. Browser and live checks require actual configured URLs, documented in [TESTING.md](TESTING.md). On systems providing `python3`, `npm run package` is equivalent to the Python command above.

Development assets live in ES modules and scoped SCSS; built files are included in the ZIP. `npm ci --ignore-scripts` preserves esbuild's JS launcher and uses the lockfile's verified platform binary. The existing frontend build is not replaced. For an isolated frontend regression build, copy it outside the checkout, since its supported build rewrites tracked `worker/index.js`.

See the [delivery and rollback record](docs/codex-migration/delivery.md), [API/component map](docs/codex-migration/api-component-map.md), [Elementor shortcode guide](docs/codex-migration/shortcode-guide.md), [verification](TESTING.md) and [migration progress](docs/codex-migration/progress.md).
