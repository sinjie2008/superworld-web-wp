# Shortcode guide

Use an Elementor **Shortcode** widget inside a full-width container. Leave the widget/container padding at zero to retain the reference component gutters and 1320px maximum content width. The components also fit narrower host containers. Place headers, heroes, static introductions, drawings, compliance, packaging, marketing and footers in separate native Elementor elements.

| Reference API region | Shortcode |
| --- | --- |
| Products hierarchy | `[superworld_products key="products"]` |
| General Components families | `[superworld_product_category path="general" key="general"]` |
| EMC series/ranges | `[superworld_product_family path="general/emc" key="emc"]` |
| Reusable series summary/table | `[superworld_product_series path="general/emc/a4k" key="series"]` |
| Specification Search | `[superworld_spec_search key="spec"]` |

Reference aliases above resolve through the real hierarchy. An exact API series path is also accepted, so the series component supports other series and field sets. Dynamic labels, IDs, counts, values and units come from the backend. Missing technical data is unavailable; the reference's static 100MHz/temperature/SPQ examples are not treated as API values. Download controls are available only when a real validated backend URL exists; the inspected A4K source downloads have no backend file.

All five support `key`, `inquiry_url` and `catalog_url`. Catalog islands support `path`; a configured destination also accepts `catalog_key` (default `products`). Use explicit unique keys containing 1–40 lowercase letters, digits, `_` or `-` when links need to remain stable after reordering widgets. Duplicate keys are disambiguated automatically, including Elementor fragments, but automatic suffixes depend on occurrence order.

The series shortcode also accepts `section="overview"`, `"dimensions"`, `"summary"` or `"table"`; default `"all"` includes the combined API region. Use separate widgets with unique keys to position dynamic portions beside manual content, for example:

```text
Left hero column: [superworld_product_series path="general/emc/a4k" section="overview" key="series-overview"]
Manual right product/media card: [superworld_product_series path="general/emc/a4k" section="dimensions" key="series-dimensions"]
Specifications: [superworld_product_series path="general/emc/a4k" section="summary" key="series-summary"]
Table: [superworld_product_series path="general/emc/a4k" section="table" key="series-table"]
```

Fragment containers use their host's full width so Elementor controls column placement. The overview includes the API series/category/family heading and series notes/fallback introduction. Dimensions contains only the three returned length/width/height ranges; static SPQ is not replaced with a fabricated technical field. Summary contains only Product Type and Impedance Range. Add other manual source content outside these widgets if appropriate. Every fragment loads and validates the real series through the same adapter.

By default, catalog links navigate within the current catalog island using `swc_<key>_path`, preserving sibling widget and unrelated URL parameters. Specification Search normally opens a series through the same page and its own key; browser Back returns to the search criteria/selection URL. To use a dedicated catalog page:

```text
Catalog page /catalog/:
[superworld_products key="products" inquiry_url="/inquiry/"]

Other Elementor pages:
[superworld_product_family path="general/emc" key="emc" catalog_url="/catalog/" catalog_key="products"]
[superworld_spec_search key="spec" catalog_url="/catalog/" catalog_key="products" inquiry_url="/inquiry/"]
```

Links to a different page use normal browser navigation. Local destinations must share the site's scheme, hostname and port; unsafe destinations use the default. `--swc-sticky-top` may be set on a host container to offset the internal section navigation beneath the site's own sticky header.

Use complete page permalinks when WordPress runs in a subdirectory, for example `catalog_url="http://localhost/superworld-wp-dev/catalog/"`. A leading `/catalog/` is relative to the web origin, following normal URL rules. The default destinations correctly use the configured WordPress home URL.

Use `[superworld_spec_search key="first"]` and `[superworld_spec_search key="second"]` for independent searches. Specification criteria use exact per-widget URL parameters (`swc_<key>_root`, repeated `category`, `filter.<field>` and `inquiry`). The first search also accepts the source's legacy unprefixed initial query. The plugin scopes DOM IDs, radio names, CSS, event listeners and requests; removed widgets abort pending work.

Inquiry controls navigate to `inquiry_url` (default `/inquiry/`) with repeated actual product IDs and SKUs plus category/root/series context. They do not submit a business inquiry or implement the destination form. A host can cancel the bubbling `superworld:inquiry` event and read `event.detail.url` to integrate an existing form. The series loss estimate uses backend DCR (mΩ) and rated current (mA) and is enabled only when both fields exist.

Specification Search loads backend facets/products for selected categories, then performs table text search, sorting and pagination locally over the returned set. The inspected backend returns at most 500 products and supplies no server paging contract for this endpoint; no hidden pages are invented. The series table uses the backend's real server paging/search contract. Clear removes selected filters and keeps the available facet controls; root changes clear obsolete controls before loading the new root.

Existing `[superworld_catalog]`, `[superworld_parts]` and `[superworld_editorial]` retain their interfaces. No existing page/post or Elementor document was changed during this migration. Build/verification status is recorded in the migration evidence, separately from these usage instructions.

# Inquiry and support additions in 0.3.0

The existing product shortcode contracts above remain supported. Add `[superworld_inquiry_cart key="main-inquiry"]` at the configured inquiry destination and `[superworld_support_form type="technical-support" key="main-support"]` on a support page or Elementor Shortcode widget. Selection is persisted before inquiry navigation. The new forms have their own [complete guide](../forms/guide.md), [verification](../forms/verification.md) and [delivery record](../forms/delivery.md). This extension owns only form-related WordPress tables and does not write to the independent product backend.

