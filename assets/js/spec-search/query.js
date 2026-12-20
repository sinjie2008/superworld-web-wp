export function parseQuerySelection(search) {
  const params = new URLSearchParams(search);
  const rootIds = [...new Set(params.getAll("root").map(Number))]
    .filter(id => Number.isInteger(id) && id > 0);
  const categoryIds = Array.from(
    new Set(
      params
        .getAll("category")
        .map(Number)
        .filter((value) => Number.isInteger(value) && value > 0),
    ),
  );
  const inquiryProductIds = Array.from(
    new Set(
      params
        .getAll("inquiry")
        .map(Number)
        .filter((value) => Number.isInteger(value) && value > 0),
    ),
  );
  const filterValues = new Map();

  params.forEach((value, key) => {
    if (!key.startsWith("filter.") || value.length === 0) return;
    const filterKey = key.slice("filter.".length);
    if (!filterKey) return;
    const values = filterValues.get(filterKey) || [];
    if (!values.includes(value)) values.push(value);
    filterValues.set(filterKey, values);
  });

  return {
    query: params.get("q") ?? "",
    rootId: rootIds.length === 1 ? rootIds[0] : null,
    crossRootIds: rootIds.length > 1 ? rootIds : [],
    categoryIds,
    filters: Object.fromEntries(filterValues),
    inquiryProductIds,
  };
}

export function selectAvailableFilters(requestedFilters, facets) {
  const available = new Map(facets.map((facet) => [facet.key, new Set(facet.values)]));
  return Object.fromEntries(
    Object.entries(requestedFilters).flatMap(([key, values]) => {
      const options = available.get(key);
      if (!options) return [];
      const selected = values.filter((value) => options.has(value));
      return selected.length > 0 ? [[key, selected]] : [];
    }),
  );
}

export function buildQueryString(rootScope, categoryIds, filters, inquiryProductIds = []) {
  const params = new URLSearchParams();
  const roots = Array.isArray(rootScope) ? rootScope : [rootScope];
  for (const id of new Set(roots)) {
    if (Number.isInteger(id) && id > 0) params.append("root", String(id));
  }
  categoryIds.forEach((categoryId) => params.append("category", String(categoryId)));
  Object.entries(filters).forEach(([key, values]) => {
    values.forEach((value) => params.append(`filter.${key}`, value));
  });
  inquiryProductIds.forEach((productId) => params.append("inquiry", String(productId)));
  return params.toString();
}

export class SpecificationSearchQuery {
  constructor(searchState, windowObject = window, config = {}) {
    this.state = searchState;
    this.window = windowObject;
    this.initialSelection = parseQuerySelection("");
    this.config = config;
    this.assets = config.assets;
    this.prefix = config.allowLegacyQuery === false ? config.queryPrefix : "";
    this.exactScope = false;
  }

  setInitialSelection(search) {
    const all = new URLSearchParams(search);
    const scoped = new URLSearchParams();
    const publicKeys = [...all.keys()].some(key => this.selectionKey(key));
    // Earlier WordPress links scoped selections to the widget. Import those
    // only when the primary widget has no public selection of its own.
    all.forEach((value, key) => {
      if (this.ownsKey(key)) scoped.append(key.slice(this.config.queryPrefix.length), value);
    });
    const selection = this.prefix || !publicKeys ? scoped : all;
    this.initialSelection = parseQuerySelection(selection);
    const query = all.get(this.prefix + "q") ?? scoped.get("q") ?? "";
    this.initialSelection.query = query;
    this.state.table.query = query;
    this.exactScope = !this.prefix && all.get("catalog_scope") === "exact";
  }

  ownsKey(key) {
    const prefix = this.config.queryPrefix;
    if (!prefix || !key.startsWith(prefix)) return false;
    const suffix = key.slice(prefix.length);
    return suffix === "q" || this.selectionKey(suffix);
  }

  selectionKey(key) {
    return ["root", "category", "inquiry"].includes(key) || key.startsWith("filter.");
  }

  rootScope() {
    return this.state.crossRootIds.length ? this.state.crossRootIds : this.state.rootId;
  }

  selection() {
    return new URLSearchParams(buildQueryString(
      this.rootScope(),
      this.state.categoryIds,
      this.state.filters,
      [...this.state.inquiryProductSkus.keys()],
    ));
  }

  buildInquiryUrl() {
    const params = this.selection();
    for (const sku of this.state.inquiryProductSkus.values()) {
      if (sku) params.append("sku", sku);
    }
    const url = new URL(this.config.inquiryUrl, this.window.location.href);
    for (const key of [...url.searchParams.keys()]) {
      if (this.selectionKey(key) || key === "sku") url.searchParams.delete(key);
    }
    params.forEach((value, key) => url.searchParams.append(key, value));
    return url.href;
  }

  syncSearch(url = new URL(this.window.location.href)) {
    const key = this.prefix + "q";
    const { query } = this.state.table;
    if (query.trim()) url.searchParams.set(key, query);
    else url.searchParams.delete(key);
    if (url.href !== this.window.location.href) {
      this.window.history.replaceState(this.window.history.state, "", url.href);
    }
  }

  sync() {
    const url = new URL(this.window.location.href);
    for (const key of [...url.searchParams.keys()]) {
      if (this.ownsKey(key) || (!this.prefix && this.selectionKey(key))) url.searchParams.delete(key);
    }
    if (this.exactScope) {
      url.searchParams.delete("catalog_scope");
      this.exactScope = false;
    }
    this.selection().forEach((value, key) => url.searchParams.append(this.prefix + key, value));
    this.syncSearch(url);
  }
}
