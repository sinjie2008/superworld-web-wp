# API component inventory

Discovery date: 2026-10-22. Reference and backend remain read-only. Source maps below are complemented by browser network evidence in the external evidence directory.

Final implementation/verification: 2026-10-23. The baseline local spec suffix mismatch described in the discovery reports below is resolved by the plugin's directory-style transport default; the original PHP-style client contract remains configurable. All five interfaces, independent-backend operation and approved API regions are covered by the [API results](api-test-results.md), [functional results](functional-test-results.md), [visual comparison](visual-qa.md) and [delivery record](delivery.md). The series interface also supports `section="overview|dimensions|summary|table"` for placing API fragments beside manual Elementor content; see the [guide](shortcode-guide.md). Development-only missing-content diagnostics are excluded using the reference's standard production build, never by masking API content.

| Reference | API_REQUIRED component | Target shortcode | Existing equivalent | Principal verification |
| --- | --- | --- | --- | --- |
| /products | Root names, family/category columns, hierarchy links | [superworld_products] | [superworld_catalog], basic tree only | live tree, actual navigation, 9 widths |
| /products/general | Family names/counts, category cards and anchor navigation | [superworld_product_category path="general"] | catalog subtree only | tree-derived grouping, links, 9 widths |
| /products/general/emc | Category headings, series rows, facet ranges, series navigation | [superworld_product_family path="general/emc"] | catalog subtree only | real identifiers/fields/units, lazy facets, mobile cards |
| /products/general/emc/a4k | API summary/notes and reusable parts specification table/actions | [superworld_product_series path="general/emc/a4k"] | [superworld_parts], different layout | live metadata/fields/parts/facets, search/paging/selection/inquiry/analysis |
| /tools/spec-search | Roots, dependent categories/facets, results and actions | [superworld_spec_search] | PHP spec adapter only | GET roots/groups, POST facets/products, UI state/URL/lifecycle |

ELEMENTOR_MANUAL: global header/footer/navigation, breadcrumb/hero where editorial, static hero/marketing/family art, release carousel, compliance/3D/engineering diagrams/environmental/packaging/soldering/support sections. No full-page takeover.

SHARED_DEPENDENCY: validated PHP API boundary, public read-only REST, per-instance route/ID/URL state, component-only fonts/styles, scoped lifecycle, approved same-site inquiry navigation. No inquiry form submission.

No material ownership decision remains unresolved. Missing API values render unavailable; source placeholder technical values are never treated as live data. Downloads and analysis appear active only when their required data exists. Reference lacks series sort/facet/reset controls; Specification Search sorts/pages/searches its fetched results locally, as the API contract returns the complete capped result set.

Navigation defaults to the shortcode's current WordPress page with a component-specific path parameter, preserving Elementor's surrounding content. Public alias paths resolve through real tree identifiers; no fixed series records are stored.


# Reference `/products` API and manual boundaries

Read-only source review of `C:\laragon\www\superworld-web-design`; this maps reference behavior for migration. Main browser capture should use the selectors below. The four pages share `ProductPages.hydrate()` and `CatalogTreeStore`; preserve their supplied HTML layout and hydrate only the API-owned regions.

## Shared API contract and lifecycle

- `matchProductRoute()` recognizes `/products`, `/products/{general|automotive}`, `/products/{group}/{family}`, and one further series slug. URL aliases in `PRODUCT_ROUTES` map `general` to API root slug `general-products`, and `emc` to `emc-components`; these are URL config only, while names, IDs, counts, hierarchy and series paths are API data.
- `CatalogTreeStore.load()` caches `/api/tree` for 15 seconds. The client uses same-origin `/api/`, `Accept: application/json`, credentials `same-origin`, and expects `{success:true,data:...}`. Non-JSON, non-2xx, `success !== true`, or absent `data` throws `ProductApiError`.
- Root/group/family need `/api/tree`. A series additionally requests in parallel `/api/resolve/{encoded-path}`, `/api/series/{encoded-path}`, `/fields`, `/parts?page=1&per_page=10`, `/facets`. Family summary rows lazily request `/facets` for each visible series, max four concurrent; 200 ms visibility delay, 200 px observer margin, 15 s cache capped at 64 entries. Development diagnostics also request `/fields` for those rows.
- Direct observed payload fields used by the renderer: tree nodes `type,slug,path,id,name,children,partCount`; resolve and series `resource.{path,id,name}`, `breadcrumb[]`; series `partCount,metadata[{key,value}]`; fields `[{key,label,required}]`; facets `facets[{key,values:[{value}]}]`; parts page `{parts:[{id,sku,name,values}],pagination:{page,per_page,total,last_page}}`. Product values are keyed by field key, e.g. `acf.length`, `acf.width`, `acf.height`, `acf.impedance`, `acf.dcr`, `acf.irms`.
- Loading sets `aria-busy` on `main` or, for embedded A4K-only hydration, `[data-a4k-product-table]`; series paging sets it on `tbody`. Abort/cancel stops pending requests and listeners. On a non-abort failure the current fallback markup is kept. The catch removes `aria-busy` and sets `aria-label="Product data unavailable."` on the scoped main; no normal visible error/empty state is rendered. Development-only CatalogMissingDiagnostics adds LOADING/API_REQUEST_FAILED overlays; it is not production UI. Family facet failure retains the supplied cell values; diagnostics are development-only.

## `/products` — root catalog

- Boundary: `main#main-content.product-index-page`. API region is the two root catalog sections `[id^="superworld_electronics_products_"][id$="_components"] .category-columns`; root hero, release carousel, and other page sections remain supplied content.
- For each configured API root (`general-products`, `automotive-products`), `renderRoot()` fills section title link, `View More` link, and `.category-columns` from direct child family categories and their direct product category children. Family links go to the group route; category links go to the family route plus stable section anchor. The known General/EMC/Chip Array Ferrite Bead link becomes navigable from this rendered data.
- Fields: root `name,slug,children`; family/category `name,path,slug,type`. No IDs/counts are rendered here. This page does not call `/search` or a separate product endpoint.
- Interaction: these are ordinary SPA `[data-link]` links; category hash scrolls to its family/category section. The root page is not a product filter/search UI.
- Manual/reference-only: hero copy and imagery, Latest Release carousel (placeholder cards), and any non-root content. API can supply group/category names but not the hero descriptions, image artwork, or release articles in this template.
- Capture styles: `.hero-panel` is 2-column desktop; at 1024 px and below it becomes 1.55fr/1fr with 32 px padding, at 560 px one column/20 px padding and hero brand moves first (96 px high). `.category-columns` is 4 columns desktop, 2 columns <=1024, 1 <=560. Product section h2 is 34 px <=1024 and 28 px <=560.

## `/products/general` — group

- Boundary: `main#main-content.product-group-page`. API-built regions are the breadcrumb, hero `h1`, `.anchor-nav-track`, and each `section.product-family` (heading, series count, and `.family-icons`). Static descriptive hero paragraph, family visual, and footer content remain manual/template content.
- From `/api/tree`, root `name` updates hero and breadcrumb. Each child family category creates a panel with `h2=family.name`, `p="N current series"` where N is recursively counted series, and child category cards. Card label is category `name`; its link is `/products/general/emc#<section-anchor>` etc. Category image uses the same-name template image if present, otherwise a dimension-only 86x66 placeholder. `.anchor-nav-track` gets one link per family panel. Extra/unused template panels are removed/cloned as needed.
- Header breadcrumb shape: Home > Our Products > dynamic root name. Root/family URLs and anchors are generated from configured aliases; tree names are content.
- Interaction: anchor nav prev/next is shared behavior from the page shell. Clicking a family card routes to family page and the target category hash. A4K's family card is the existing linked card preserved by same-name matching.
- `ELEMENTOR_MANUAL`: `section-heading p` family descriptive copy, `.product-family-visual` art, hero paragraph/image. The panel names/count/card names/links are `API_REQUIRED`.
- Capture styles: hero behavior shared with root. `.product-family` sections stack, padding 50 px desktop/48 px <=1024; family image is 420 px desktop, 180 px <=1024, 112 px <=560. `.family-icons` grid 4 cols desktop, 2 cols at <=1024 and <=560.

## `/products/general/emc` — family and series rows

- Boundary: `main#main-content.product-family-page`. API-built regions: breadcrumb, hero `h1`, `.anchor-nav-track`, and each `section.section-sm` table body. Hero supporting copy and per-category introductory paragraph are manual text; table header and row layout are the supplied layout.
- `seriesCategories()` groups each category node that directly owns series children, recursively traversing nested categories. For each category it creates/reuses a section, sets stable ID and heading, and replaces `tbody` with rows. Per series: image remains template media (but a nonmatching default series image is replaced by dimension placeholder), series link/name from API node, `small` part count from `partCount`, row `data-catalog-api-path=path`, and Download button remains a disabled placeholder (`aria-disabled=true`, no href added by this renderer). Anchor nav gets one entry per category section.
- Facet mapping per row cells 3–6: dimensions from `acf.length/width/height` joined as `L × W × H mm`; impedance `acf.impedance` range Ω; DCR `acf.dcr` converted mΩ→Ω; current `acf.irms` range mA. Only nonempty API facet results replace cells, so `XXXXX`/`XXX - XXX` supplied values remain on missing facet data. No per-row search, sort, filters, page controls, selection, or reset.
- API fields for each row: facet query path is the series node's true `path`; response `facets[].key` and `values[].value`. Part count/name/path come from tree; no per-series `/series` detail call here. API facet request is lazy on scroll as above.
- Empty behavior: no categories means renderer removes surplus template sections; a category with zero direct series yields a table with empty `tbody` (no authored empty-message row). API failure keeps existing cells and does not display a visible message in production.
- Capture styles: at <=1024 the table becomes stacked responsive cards, hides the header visually, shows 2 cards/row and 1 <=560; image at 80x80; each data cell uses its `data-label`. Family section h2 is 24 px <=1024. Layout never exposes table horizontal scrolling on mobile.

## `/products/general/emc/a4k` — series detail and parts table

- Full-page boundary `main#main-content.a4k-page`; table shortcode boundary should be `[data-a4k-product-table]`. Generic `hydrate(pathname, root, {embedded:true})` restricts API busy/error scope and table setup to this table while retaining the surrounding shell. Browser integration must preserve the A4K template and include it for the canonical series route.
- Requests and fields: five parallel API requests listed above. Resolve and series `resource.path` must equal the true API path. `breadcrumb` supplies category (`crumbs.at(-2)`); its IDs populate `main[data-catalog-series-id]` and `main[data-catalog-category-id]`. `metadata[key=series_notes].value` replaces intro paragraph when nonempty; otherwise a generated “listed under … with N current parts” sentence is used. `acf.length/width/height` facets update three product mini-specs; `acf.impedance` facet updates summary range. Product Type summary is set to category name. Other summary specs stay supplied static values.
- Dynamic table: active fields are required fields plus optional fields populated by facets or first page part values. Column field labels map `acf.length/width/height/impedance/dcr/irms/isat/inductance`; extra populated fields are shown as labelled lines in the first electrical cell. Rows use `parts` `id,sku,name,values`, and first-page fallback markup by SKU. Existing default selected SKUs seed selection only when matching first-page parts arrive. Selection map is keyed by live part ID and persists across page loads until page navigation/cancel.
- Parts controls present: search input `[data-a4k-search]`, Search button `[data-a4k-search-action]`; 200 ms debounce, Enter or button submits immediately. Request is `/api/series/{path}/parts?page=N&per_page=N&search=...`; default 10/page, selector supports 10/25/50/100, Previous/Next buttons. No sort/filter/reset controls are rendered; client API supports `filters` but this widget does not pass filters and does not expose sorting. Blank search naturally resets to unfiltered page 1.
- Selection and inquiry: checkboxes `[data-a4k-select]` across the current table update selected map and selected SKU label. Inquiry buttons `[data-a4k-inquiry]` are disabled when selection empty and navigate to `/inquiry?series={true-api-path}&root={rootId}&category={categoryId}&inquiry={partId}...`, repeated `inquiry` in selection order. The root/category params are omitted when unavailable.
- Loss analysis: button `[data-a4k-losses]` exists but only enabled when the returned active fields include both `acf.dcr` and `acf.irms` and there is a selection. Output `[data-a4k-losses-output]` gives estimated I²R loss at rated current: `I^2 * DCR`, with conversions from mA/mΩ to mW; missing/non-numeric values become `<sku>: unavailable`, and no valid calculation displays “Loss analysis is unavailable…”. This is a live capability, but only for series with the required public fields.
- Downloads: the supplied `/downloads/a4k-series-datasheet.pdf` controls are reference placeholders. Hydration removes every `/downloads/` href, sets `aria-disabled=true`, `tabIndex=-1`, and blocks click. Per-row Download retains cloned default markup, while family downloads are also disabled; Product API client has no download method and table part values do not set download URLs. Do not present these as functional API downloads.
- Other controls: `[data-a4k-media]` toggles `.is-active`, `aria-pressed`, corresponding `[data-a4k-panel]` (Image/3D View); the 3D view is a static CSS object placeholder. Section nav `[data-a4k-section]` scrolls to matching IDs, tracks scroll active state, horizontally centers active button; arrow controls scroll nav horizontally only. These page interactions are supplied shell code, not Product API features. Environmental, performance-curve graphic, dimension drawing, PCB layout, packaging, soldering, and support copy/cards are editorial placeholders (loss-analysis text is dynamic, chart itself is not).
- Empty/error: search returns `No matching parts.` when API returns zero rows. Pager shows “Showing 0 to 0 of 0 entries”, Page 1 of 1. During page load tbody is busy and Prev/Next disabled; on failure previous page stays visible and pager returns to prior page size, with development diagnostic only. Empty selection shows “None”; no inquiry. `hydrate` API errors keep the template and expose only aria-label in production.
- Layout: desktop hero grid 7fr/5fr, 36 px gap, min-height 490; sticky section nav. A4K media/summary/specs are responsive: <=1024 hero 2 columns; <=560 1 column. Section nav <=1024 has title plus left/right arrows and horizontally scrollable buttons; <=620 table tools/compare row stack. Parts table is min-width 920 desktop; <=1024 converts to responsive part cards (2 columns then 1 at <=560), with hidden header. Pager/compare stack <=560. At 360 px the row product cell avoids image/text overlap. Capture viewport breakpoints 1440, 1024, 560, 390/360 to compare.

## Suggested migration boundaries

- `API_REQUIRED`: reusable catalog root/group/family/series hydrators or corresponding shortcodes must own data fetching, aliases, breadcrumbs, tree-derived names/counts/cards, facets, parts pagination/search/selection/inquiry/loss analysis, loading/error accessibility, and route/hash navigation.
- `ELEMENTOR_MANUAL`: heroes/copy, static product media and artwork, compliance badges, engineering diagrams, packaging/environmental descriptions, release cards, downloads until real URLs/API fields are provided.
- `SHARED_DEPENDENCY`: one shared `ProductApiClient` and tree/route resolver; page shell SPA link/anchor navigation; shared table/card styling; inquiry route contract. The A4K template is the series detail shell around one `[data-a4k-product-table]` dynamic island, enabling a shortcode boundary without rebuilding editorial sections.

Source paths reviewed: `src/app/product-pages.js`, `src/app/product-catalog.js`, `src/app/product-api.js`, the four requested `src/pages/...html` templates, `src/styles/pages/_products.scss`, and `src/styles/pages/_a4k.scss`. Source is from the reference checkout, not the target PHP project.


# Specification Search reference source map

Reference: `C:\laragon\www\superworld-web-design`, route `/tools/spec-search` (requested live URL `http://127.0.0.1:4173/tools/spec-search`). This is a source-only map; no browser interaction or build was performed. The source project has unrelated dirty/untracked files noted by the task; none were touched.

## Source and confidence

- The page fragment is `src/pages/tools/spec-search.html`; route registry imports it from `src/app/site/pages.js` at `/tools/spec-search`.
- Client implementation is the complete `src/app/features/spec-search/` module set: `app.js`, `config.js`, `contracts.js`, `data-service.js`, `dom.js`, `events.js`, `query.js`, `render.js`, `requests.js`, `state.js`. The default application is exposed as frozen `window.SpecSearchApp` with `initialize`, `getConfig`, and `getState`.
- Styles live in `src/styles/pages/_spec-search.scss`, emitted as a separate `/spec-search.css?v=113`; JS is `/spec-search.js?v=105`. Main shared assets are also loaded from `src/pages/layouts/document.html` (`styles.css?v=157`, module `app.js?v=157`). Build entry for the separate stylesheet/bundle is in `scripts/build.mjs`.
- Graph project `C-laragon-www-superworld-web-design`, generation `2026-10-15T01:56:08Z`, index mode `fast`. Freshness metadata says source changed since index. Coverage check found `src/pages/tools` excluded, and the spec SCSS partially parsed at lines 47 and 114; the page and SCSS were read directly in full, as were all cited JS modules. The scoped feature directory had no recorded missed ranges. This is source evidence, not a runtime verification.

## DOM and selector map

Semantic fixed DOM is in the page fragment; runtime uses `getElementById` for these required nodes (and throws a config error if any is absent):

| Area | Selectors / structure |
|---|---|
| Root chooser | `#root-category-options` inside `section[aria-labelledby="root-title"]`; count `#root-count`; each root is runtime-rendered `<label.form-check><input type=radio name=root_category>…` |
| Product categories | `#product-categories` inside `section[aria-labelledby="categories-title"]`; count `#category-count`; runtime group cards `.facet-card > h3 + .category-list`, category checkbox labels `.form-check` |
| Facets | `#facet-container` inside `section[aria-labelledby="filters-title"]`; selected filter chips in `#selected-filters`; global button `#clear-filters`; each facet card `.facet-card`, `.facet-search > input.form-control + button.facet-search-action`, `ul.facet-list[data-key]`, row `li > .form-check > input[data-key] + label` |
| Results controls | `#table-search` within `.results-search-field > .results-search-control` (inline SVG magnifier); `#table-search-submit`; `#inquiry-button`; `#page-size` options 10/25/50/100 |
| Results | count `#result-count`; table `#results-table[role=table]` with runtime-filled `thead[role=rowgroup]` and `tbody[role=rowgroup]`; info `#table-info`; pagination nav `#pagination[aria-label]` |
| Page frame | `main#main-content.page-main > nav.container.crumb + section#superworld_electronics_tools_spec_search_specification_search.container[data-section-id-preserve] > .app-shell > .content-column`; `header.page-header`, `#status-message[role=status][aria-live=polite]`; four `.section-block`s: root, categories, filters, results (`.results-section`) |

Useful row selectors for live comparison: desktop selection `tbody tr td.inquiry-select-column input[type=checkbox]`; product cell `td.product-column .product-cell` with `.series-image`, `.product-copy .product-name`; column cells carry `td[data-column="<key>"]`; sortable headers `thead th[data-column] > button.sort-button`; PDF action `td[data-column="pdfDownload"] a`. At <=1024px table rows are CSS cards and the header turns into a horizontal local sort strip, while the same DOM/state remains.

## Style system and responsive behavior

The separate SCSS bundle scopes the component beneath `#superworld_electronics_tools_spec_search_specification_search`. It imports shared `components/search-icon`; it is not imported by `src/styles.scss` (which owns the site-wide bundle). The spec bundle intentionally nests its integration `:root`, `html`, and `body` rules under the wrapper; preserve that scoping behavior if porting styles. Wrapper geometry: at <=1024px `width:min(var(--max),calc(100% - 48px))`; at <=560px `width:calc(100% - 40px)`. `.content-column` has no padding at all widths.

Palette is monochrome: `--blue:#111`, `--muted:#666`, `--border:#1d1d1d`, white surface/page; Inter body and inputs, Poppins headings/buttons. Local spacing tokens: 4/8/12/16/20/24/32px; page title 28px, section title 18px, body 14px, labels 13px, caption 12px, action 13px, body line-height 1.55; standard control 52px, touch target 44px. Later compatibility mapping gives cards squared corners/no shadow, 24px section padding, 16px section gaps, 20px checkbox dimensions, 52px inputs/selects, 44px buttons/page buttons, and 12px table cell padding. Search facet inputs specifically stay 40px; magnifier/clear icons are in the same facet button.

Breakpoints and distinct behaviors:

- <=1024px: wrapper narrows; ordinary section cards flatten to no border/padding (root section is explicitly retained as bordered with 16px padding); category and facet grids become two columns; table stops scrolling horizontally and becomes a responsive card layout. Header sort buttons form an overflow-x strip. Each result `tr` is a grid with 80px image, copy and selection column, followed by labelled specification rows. Inquiry checkbox gets a 44px hit area. Result cells display their field label; PDF action, when present, spans card width. Search label becomes a small grid above input; toolbar still uses four columns on 561-1024px.
- <=767.98px: heading/toolbar collapse to one column under the generic compact rules; section headings stack in the earlier base rules, but later <=1024px override sets them back to row + wrap (badge aligns start). The later explicit toolbar rule supersedes the generic <=767.98px collapse: it stays four columns from 561-1024px, switches to two columns at <=560px, and the search spans both columns there. Page-size is centered at <=560px with its width reset to auto by the later <=1024px rule; the input/select and buttons fill width at <=767.98px. Section padding is 16px in the later map.
- <=560px: category/facet grids become one column, root choices stack; result table cards become one column. Search and controls have 8px horizontal toolbar gap; page size centers. Wrapper side gutters are 20px.

There are overlapping media rules in the source, so the final cascade matters (especially generic <=767.98px rules followed by explicit <=1024px/<=560px rules). No claim here that the CSS was visually browser-verified.

## State and interaction behavior

Initial state: `idle`, empty roots/groups/facets/products, no categories/filters/selections, local table page 1, size 10, sort unset, query empty. Each `initialize()` first calls `destroy()`, resets state and reparses the current `window.location.search`, then caches DOM, binds listeners, constructs columns, renders empty UI, and loads roots. It returns early if `#status-message` is absent. `destroy()` aborts requests, unbinds fixed listeners, aborts renderer-owned dynamic listener controllers, invalidates cached nodes. This supports repeated SPA route entry/unload. Root/category/facet dynamic IDs are mostly document-global, not scoped to the page section; concurrent duplicate mounts or embedding two copies would collide. The single facade/application is designed as a singleton, not multi-instance isolation.

Loading status uses spinner + `aria-busy=true`; errors use `role=alert`, red text, and show correlation ID when available. Empty root/categories/facets/results render messages. Selecting root clears category/filter/selection state, URL-syncs and loads its groups. Root response is sorted with configured default root ID 1 first; requested URL root is used only if present, otherwise first root is chosen. Category groups are checkbox-multi-select. On any category toggle, filters/facets/selections clear and it URL-syncs; zero categories clears results locally, otherwise facets then products are loaded.

Facet values are checkboxes. Typing in each facet's local search hides nonmatching values only; its one button is a magnifier when empty and clears the input/restores all values when populated. Toggling a facet updates filter map, resets page, clears all inquiry selections, URL-syncs, re-renders selected chips and fetches products. Selected filters render removable chips; removing one updates the matching checkbox, then follows the same product reload. Global Clear resets filters, facets, and inquiry selection and loads products for still-selected categories; source does not refetch facets until a later category change.

Results search filters locally on every `input` and the Search button (same handler), across series text plus searchable columns. Sortable column buttons sort locally using `Intl.Collator` with numeric comparison and base sensitivity; click same key toggles asc/desc, new key starts asc. Page size is local 10/25/50/100; pagination has Previous/Next, first/last/nearby pages and ellipses. Search/sort/page-size/page changes retain selected IDs because selections live in a Set. Selection also survives table rerenders. Changing root/category/facets or loading new product results calls `resetTableInteraction()`, which clears selections/search/sort and resets size to 10. Page info gives visible range, filtered count, and “filtered from N total entries” for text search.

Inquiry checkboxes are per product. Button disabled at zero and changes label to `Inquiry (N)`. Checking/unchecking updates repeated `inquiry=<positive id>` URL values. The Inquiry button navigates to `/inquiry`; it builds URL from root/category/filter state plus selected repeated IDs, then appends a matching repeated `sku` for each selected ID that exists in current products. `sku` is not added by ordinary `sync()`; unrelated current URL parameters are retained. Query parse deduplicates positive IDs/category IDs and each filter value, ignores invalid IDs/empty filter values, and restores only category IDs valid under selected root, filters available in returned facet options, and inquiry product IDs present in fetched product set. Query state sync uses `history.replaceState`, replacing only root/category/inquiry/filter.* keys and preserving unrelated keys. Inquiry IDs are ordered by the selection Set.

Product name links to a catalog series URL generated from the separate Product Catalog tree when it can load; absent/failing index leaves a text span. Image is always the placeholder `https://placehold.co/80x80`, with series name as alt; validated `seriesImage` is not used by this renderer. PDF column links only render when `pdfDownload` passes allowed URL checks (`http`, `https`, `file`, `blob`, or `data:application/pdf`); otherwise cell stays empty. There is no top-level “download all” control and no Analyze Losses action on this page. The helper copy “submit your inquiry or download the specifications” refers to selection/inquiry and possible per-row PDF column, not a guaranteed download. Missing/unsafe PDF URL means no active download link.

## API contract the reference frontend calls

Configuration: `dataSource:"api"`, `apiBaseUrl:"/"`, same-origin credentials, no custom headers, 30s request timeout:

| Endpoint | Method | Request |
|---|---|---|
| `/api/spec-search/root-categories/` | GET | no query/body |
| `/api/spec-search/product-categories/` | GET | `?root_id=<positive integer>` |
| `/api/spec-search/facets/` | POST JSON | `{ "category_ids": [<positive integer>, ...] }` |
| `/api/spec-search/products/` | POST JSON | `{ "category_ids": [...], "filters": { "<facet-key>": ["<value>", ...] } }` |

POST sets `Content-Type: application/json`; all calls use `credentials:"same-origin"` and abort signal. The provider uses fetch against same-origin path; data service validates positive IDs, deduplicates IDs and filter values, and rejects empty filter keys/values. No page, page-size, free-text query, sort, or selection parameters are sent to API: products are fetched in full per category/filter selection and search/sort/page-size/page are frontend-only.

Success envelope must be object `{ success:true, data:<object>, correlationId:<non-empty string> }`. Error envelope, when used, must be `{ error:{ code:<non-empty string>, message:<non-empty string>, correlationId:<non-empty string> } }` and is surfaced as error status. Root success data: `{ categories:[{id:<positive integer>,name:<non-empty string>}, ...] }`; IDs unique. Product category data: `{ groups:[{group:<string>,categories:[{id,name}, ...]}, ...] }`, category IDs unique across groups. Facets: `{ facets:[{key:<non-empty unique string>,label:<non-empty string>,values:[<non-empty unique string>, ...]}, ...] }`.

Products data is `{ items:[...], total:<nonnegative integer> }` with contract `total === items.length` (so not a paginated response). Each item requires unique positive integer `id`, nonempty strings `sku`, `name`, `series`, `category`, positive integer `seriesId`, `categoryId`; selected category IDs must contain each returned `categoryId`. `seriesImage` and `pdfDownload` are required strings by validator despite being described as optional URLs in the code; all keys beginning `acf.` must be strings. Each selected filter must match the corresponding product property; `series` is checked against product.series. Frontend derives fixed electrical columns for `acf.length/width/height/inductance/impedance/dcr/isat/irms`, and SPQ reads `spq` then `acf.spq`. Other non-reserved response keys become dynamic labeled columns. Reserved product keys include id, sku, name, series, category, seriesImage, pdfDownload, seriesId, categoryId, and fixed spec source keys. `seriesUrl` is added client-side from catalog data, not API schema.

Transport handling distinguishes timeout/abort/network/HTTP/empty/invalid JSON/contract failures, uses monotonically increasing request revision to ignore stale responses, aborts active request on replacement/destroy. This page code proves the consumer contract only. The backend implementation and current endpoint response/content are outside this frontend source; an owning backend report or live API capture is required before treating these expected fields as independently verified server capabilities.

## Migration notes

- Preserve the four sections, the selector IDs above (or update the full DOM cache) because all are required; class selectors are useful for rendering but only listed IDs are cached.
- Keep one semantic table and one state model at responsive widths; tablet/mobile are CSS transformations of the same rows.
- Distinguish working actions from reference-only affordances: per-row placeholder image, absent download for missing PDF, the description mentioning downloads, and no analyze-loss action. The backend contract does not include free-text search/pagination/sort.
- `seriesUrl` lookup is auxiliary Product Catalog data and may fail without blocking Spec Search; do not map `seriesImage` into the visible image unless explicitly changing reference behavior.
- Product API call count is lifecycle-dependent: initial root, then categories; if categories preselected, facets then products. A category selection triggers facets+products; each facet toggle, chip removal, or result search is a products fetch only; root/category changes clear selection. Loading control aborts superseded requests.




# Superworld backend contract discovery

Read-only inspection of the standalone PHP backend at `C:\laragon\www\Foundational-Electronics-Core-Systems`. No source, database, plugin, generated file, seed, or reference data was changed.

## Sources and confidence

Read `AGENTS.md`, `API.md`, the current PHP entrypoints/controllers/services/repository/config, and the corresponding route adapters. The codebase-memory graph was queried first for API/controller/service/repository symbols and caller/callee paths. Graph generation is `2026-10-17T17:58:18Z`; checked source files report `metadata_changed`, so graph findings were verified against current source. Coverage reported no recorded gaps for API/controller/service/repository/adapter scopes; this is best-effort only. `views/spec-search.html` has one partial-parse range at line 101, irrelevant to the backend contract.

## Runtime bases and route availability

- Standalone `config/app.php` sets `base_url` to the empty string (line 14), and the spec-search frontend uses relative endpoint URLs.
- The current local WordPress config and web-design dev script point to `http://localhost/Foundational-Electronics-Core-Systems/api` (the WP setting is `SUPERWORLD_PRODUCT_API_BASE_URL`; no credentials were read). This is the only concrete configured base found. Backend config does not name a production hostname.
- Safe local HTTP probes against that base returned 200 for `/api/health`, `/api/tree`, and the four compatibility routes `/api/spec-search/root-categories/`, `product-categories/?root_id=0`, `facets/`, and `products/`. Responses had the documented success envelope and expected `categories`, `groups`, `facets`, and `items,total` data keys. The POST probes used empty `category_ids` arrays and did not write data or submit inquiries.
- At the same project-root URL, `/api/spec-search/root-categories.php` and `/api/spec-search/product-categories.php?root_id=0` returned 404. Direct standalone files under `/public/api/spec-search/*.php` responded 200. Thus route shape depends on deployment document root/host routing: with `public/` as web root, the documented `.php` paths are present; with project root as web root, the compatibility wrappers are directory-index routes with trailing slash. The WP plugin''s configured `.php` suffix therefore needs the correct public-root/Laravel route mapping to work at the checked local base.
- Live evidence is local to the configured Laragon host, not an external production deployment. Hosting auth, CORS and proxy behavior are deployment-specific.

## Public product catalog GET API

Entry point: `api/index.php` delegates to `PublicProductApiController::run()`; Laravel''s `ModuleBridge::ENDPOINTS` does not list this API family. All requests are GET. The controller sets `Cache-Control: no-store` and `X-Content-Type-Options: nosniff`; it has no application-level authentication check. The controller returns `{success:true,data:... ,correlationId}` (correlation ID added by `HttpResponder`). Errors use a different family envelope: `{success:false,errorCode,message,details,correlationId}`; statuses are endpoint-specific. Unexpected exceptions are logged server-side and mapped to 500 `INTERNAL_ERROR` with a generic database/tables message. No CORS behavior is added by these controllers.

| GET route | Query / behavior | `data` schema |
|---|---|---|
| `/api/` | API index | `name, sourceOfTruth, readOnly, requiresMigration, requiresImport, requiresManualSync, endpointCount, endpoints, tree` |
| `/api/health` | Checks DB with `SELECT 1` | `status, database, writeOperations` |
| `/api/tree` | Full category/series tree | Nodes have `id,parentId,name,type,slug,path,displayOrder,children`; series nodes add `partCount` |
| `/api/resolve/{path}` | Resolve a path | `resource,breadcrumb` |
| `/api/categories/{path}` | Category resource | `resource,breadcrumb,children`; child series include `partCount` |
| `/api/series/{path}` | Series detail | `resource,breadcrumb,metadata,fields,partCount` |
| `/api/series/{path}/fields` | Public product attributes (hidden fields omitted) | array of `{id,key,label,type,defaultValue,sortOrder,required}` |
| `/api/series/{path}/parts` | Part listing | `series,fields,parts,pagination` |
| `/api/series/{path}/facets` | Facets for the series | `series,totalParts,facets` |
| `/api/search?q={keyword}` | Keyword search; empty q returns empty results | `query,nodes,parts` |

Public catalog path slugs are lowercased, non-letter/digit runs become hyphens, and duplicate sibling slugs get `-{id}`. Path resolution rejects empty or `..` paths (422 `INVALID_PATH`), unknown paths are 404 `NOT_FOUND` with `details.path`; wrong resource types have 404 `CATEGORY_NOT_FOUND` or `SERIES_NOT_FOUND`. Invalid HTTP method is 405 `METHOD_NOT_ALLOWED`; unknown endpoint is 404 `NOT_FOUND`; malformed percent escape is 422 `INVALID_PATH`. A hierarchy cycle maps to 500 `INVALID_HIERARCHY`. Search matches category/series names and product SKU/name/description, orders product matches by name and ID, and caps product hits at 100.

Parts support `search`, repeated/bracket-array `filter[field_key]`, `sort`, `direction`, `page`, and `per_page`. Default sort is SKU ascending, default page 1 and page size 25; page size is clamped to 1–100 and page to the last page (minimum last page 1). Valid sort values are `id`, `sku`, `name`, or a public attribute key; direction must be `asc` or `desc`. Search checks the JSON-serialized part row (including values); filters compare case-insensitively, OR multiple values within one field, AND across fields. Invalid filter type, unknown field, unknown sort, or bad direction returns 422 `INVALID_QUERY`; unknown field details include `field`. Rows include `id,sku,name,description,values`; pagination has `page,per_page,total,last_page`.

The separate Public Product API declares ten GET endpoints and `readOnly=true`. There is no separate analysis endpoint or analysis parameter in the inspected route/controller surface; keyword search is the available optional lookup capability.

## Separate database-backed specification search

File endpoints under `public/api/spec-search/` call the same `SpecSearchController`. The controller''s four methods are also registered by Laravel `ModuleBridge` at `api/spec-search/*.php`; project-root compatibility wrappers live under `api/spec-search/{slug}/index.php`. API.md documents root categories and product categories as GET, facets and products as JSON POST.

Success is `{success:true,data:...,correlationId}`. Failure in the controller boundary is always HTTP 500 with `{error:{code:"internal_error",message:"Unexpected error",correlationId}}`; exception details are logged but not returned. There is no controller-level method check, explicit input validation, auth check, or CORS header. Invalid/malformed JSON becomes an empty array. `root_id` is cast to int and defaults to 0. `category_ids` and `filters` are used only when arrays; otherwise they become empty arrays. Consequently, the checked endpoints accept empty selection and return empty data rather than validation errors.

| Route | Request | Response `data` |
|---|---|---|
| GET `/api/spec-search/root-categories.php` | none | `{categories:[{id:int,name:string}]}` |
| GET `/api/spec-search/product-categories.php?root_id={id}` | integer root ID | `{groups:[{group:string,categories:[{id:int,name:string}]}]}`; if there are child categories but no grandchildren, a single `Categories` group wraps those direct children |
| POST `/api/spec-search/facets.php` | JSON `{category_ids:[int,...]}` | `{facets:[{key,label,values:[string,...]}]}`; `series` is included as a facet when series exist; custom product-attribute facets with no values are omitted |
| POST `/api/spec-search/products.php` | JSON `{category_ids:[int,...],filters:{field_key:[string,...]}}` | `{items:[...],total:int}`; `total` is the returned array length |

Selected category IDs are the product-category IDs (the parents of series). Facets are series names and product-attribute custom fields. Filters use facet keys; series values filter series names, other keys filter product custom-field values. Different keys are ANDed, selected values for one key are ORed. Empty category selection returns `[]`; unknown filter keys do not error at this layer, they simply constrain against that field key. The repository query has a hard `LIMIT 500`; there is no pagination or explicit result ordering, so `total` reflects at most those 500 rows. Product row fields are `id,sku,name,series,seriesId,category,categoryId`, plus each returned custom attribute under its `field_key`, and always `seriesImage,pdfDownload` (string URLs or empty strings).

Asset/download behavior is part of the response contract:
- `seriesImage` comes from series metadata key `series_product_image`; `pdfDownload` uses `series_product_spec` unless Typst templating is enabled and a saved Typst PDF exists.
- Latest Typst PDF is selected by `updated_at DESC,id DESC`; relative Typst paths become `storage/typst-pdfs/{basename}` (default config prefix), absolute URLs pass through.
- Local media paths resolve against configured media storage. With empty `base_url`, existing media paths become `../storage/media/{relativePath}`; already-`storage/` paths become `../{relativePath}`; external URLs and data URLs pass through. No source path yields an empty string.
- `API.md` explicitly says spec-search retains `seriesImage` and `pdfDownload`; do not drop these fields during migration.

## Legacy contract caution

The old `catalog.php?action=v1.specSearchRootCategories/ProductCategories/Facets/Products` family is separately documented in API.md and is not this database-backed JSON controller. Current `LegacySpecSearchService` uses hard-coded example categories/facets/products, string IDs, validates root IDs, rejects empty category selection for facets/products with 400 `VALIDATION_ERROR`, ignores unknown filters, and returns product rows as `sku,series,attributes,editUrl`. Do not substitute that mock implementation for the live database-backed spec-search endpoints or unify response envelopes.

## Graph/source evidence

Graph discovery included controllers/services/repository and two-way traces for category/spec-search methods. Examples: `SpecSearchController.rootCategories -> SpecSearchService.getRootCategories -> SpecSearchRepository.getRootCategories`; `productCategories -> getChildCategories`; `facets -> getSeriesNames/getSeriesIds/getProductAttributeFields/getFacetValues`; `products -> searchProducts`, attribute values, series metadata, Typst flags/PDF paths. Current source was read directly after coverage marked files metadata-changed. Key files: `app/Controllers/PublicProductApiController.php`, `app/Services/PublicProductApiService.php`, `app/Controllers/SpecSearchController.php`, `app/Services/SpecSearchService.php`, `app/Repositories/SpecSearchRepository.php`, `app/Services/LegacySpecSearchService.php`, `app/Http/ModuleBridge.php`, `config/app.php`, `public/api/spec-search/*.php`, `api/spec-search/*/index.php`, and `API.md`.
 

