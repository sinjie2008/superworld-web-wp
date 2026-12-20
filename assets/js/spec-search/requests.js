import { bindRevision, revisionOf } from '../catalog-api.js';
import { APP_CONFIG } from "./config.js";
import { deepCopy } from "./data-service.js";
import { selectAvailableFilters } from "./query.js";
import { defaultColumns, productColumns } from "./render.js";

export class SpecificationSearchRequests {
  constructor(state, dataService, query, renderer, config = APP_CONFIG) {
    this.state = state;
    this.dataService = dataService;
    this.query = query;
    this.renderer = renderer;
    this.config = config;
    this.requestRevision = 0;
    this.requestController = null;
  }

  cancelActive() {
    if (this.requestController) this.requestController.abort();
    this.requestController = null;
    this.requestRevision += 1;
  }

  destroy() {
    this.cancelActive();
  }

  begin(message) {
    const revision = revisionOf(this.requestController?.signal);
    this.cancelActive();
    this.requestRevision += 1;
    this.requestController = new AbortController();
    bindRevision(this.requestController.signal, revision);
    this.renderer.setStatus(message, "loading");
    return {
      revision: this.requestRevision,
      signal: this.requestController.signal,
    };
  }

  isCurrent(revision) {
    return revision === this.requestRevision;
  }

  finish(revision) {
    if (!this.isCurrent(revision)) return;
    this.requestController = null;
    this.replaying = false;
    this.renderer.setStatus("");
  }

  handleLoadError(prefix, error, revision) {
    if (
      !this.isCurrent(revision) ||
      error.kind === "aborted" ||
      error.name === "AbortError"
    )
      return;
    this.state.scopeLoading = false;
    this.requestController = null;
    const correlation = error.correlationId
      ? ` (Correlation ID: ${error.correlationId})`
      : "";
    this.renderer.setStatus(
      `${prefix}: ${error.message}${correlation}`,
      "error",
    );
  }

  restartRequired(error) {
    if (error.code !== 'catalog_source_changed' || this.replaying) return false;
    this.replaying = true;
    this.cancelActive();
    if (this.dataService.catalogTreeStore) this.dataService.catalogTreeStore.index = null;
    return true;
  }

  async loadRoots() {
    this.state.scopeFailed = false;
    this.state.pendingInquiryProductIds = this.query.initialSelection.inquiryProductIds ?? [];
    const request = this.begin("Loading roots...");
    try {
      const response = await this.dataService.getRootCategories({
        signal: request.signal,
      });
      if (!this.isCurrent(request.revision)) return;
      const order = this.config.rootOrder ?? [];
      const rank = ({ id }) => order.includes(id) ? order.indexOf(id) : order.length;
      this.state.roots = response.data.categories.slice().sort((a, b) => rank(a) - rank(b));
      const { rootId, crossRootIds = [], categoryIds = [] } = this.query.initialSelection;
      const requested = this.state.roots.find(root => root.id === rootId);
      if (this.query.exactScope && (!categoryIds.length || !this.query.initialSelection.filters.series?.length
        || (!requested && !crossRootIds.length))) {
        throw new Error("The catalog bundle link is incomplete.");
      }
      if (crossRootIds.some(id => !this.state.roots.some(root => root.id === id))) {
        throw new Error("A selected root category is unavailable.");
      }
      if (!this.state.roots.length) throw new Error("No roots available.");
      let groups;
      let selectedRoot = requested ?? this.state.roots[0];
      let scope = crossRootIds;
      // A category-only link can target a non-default root. Reuse these groups
      // rather than fetching the selected branch a second time.
      if (!requested && !scope.length && categoryIds.length) {
        const branches = await Promise.all(this.state.roots.map(async root => ({
          root, groups: (await this.dataService.getProductCategories({
            rootId: root.id, signal: request.signal,
          })).data.groups,
        })));
        if (!this.isCurrent(request.revision)) return;
        const matches = branches.filter(branch => branch.groups.some(group =>
          group.categories.some(category => categoryIds.includes(category.id))));
        if (matches.length > 1) scope = matches.map(branch => branch.root.id);
        const selected = matches.length ? matches : branches.slice(0, 1);
        selectedRoot = selected[0].root;
        groups = selected.flatMap(branch => branch.groups);
      }
      this.state.crossRootIds = scope;
      this.state.rootId = scope.length ? null : selectedRoot.id;
      this.renderer.renderRoots();
      await this.loadCategories(this.state.rootId, true, groups);
    } catch (error) {
      if (!this.isCurrent(request.revision)) return;
      if (this.restartRequired(error)) return this.loadRoots();
      this.state.scopeFailed = true;
      this.state.roots = [];
      this.state.rootId = null;
      this.state.crossRootIds = [];
      this.state.groups = [];
      this.state.categoryIds = [];
      this.state.filters = {};
      this.state.facets = [];
      this.state.products = [];
      this.state.resultTotal = 0;
      this.state.productResponseReady = false;
      this.state.table.columns = defaultColumns();
      this.state.table.page = 1;
      this.renderer.renderRoots();
      this.renderer.renderCategories();
      this.renderer.renderSelectedFilters();
      this.renderer.renderFacets();
      this.renderer.renderResults();
      this.handleLoadError("Error loading roots", error, request.revision);
    }
  }

  async loadCategories(rootId, applyQuerySelection = false, knownGroups = null) {
    this.state.groups = [];
    this.state.categoryIds = [];
    this.state.filters = {};
    this.state.facets = [];
    this.renderer.renderFacets();
    this.renderer.renderSelectedFilters();
    this.state.scopeLoading = true;
    this.state.scopeFailed = false;
    this.state.table.page = 1;
    this.state.products = [];
    this.state.resultTotal = 0;
    this.state.productResponseReady = false;
    this.renderer.renderResults();
    const request = this.begin("Loading categories...");
    this.renderer.renderCategories("Loading...");
    try {
      const crossRootIds = this.state.crossRootIds;
      const rootIds = crossRootIds.length ? crossRootIds : [rootId].filter(Number.isInteger);
      let groups = knownGroups;
      if (!groups) {
        const responses = await Promise.all(rootIds.map(id =>
          this.dataService.getProductCategories({ rootId: id, signal: request.signal })));
        groups = responses.flatMap(response => response.data.groups);
      }
      if (!this.isCurrent(request.revision)) return;
      this.state.groups = groups;
      const availableCategoryIds = new Set(
        this.state.groups.flatMap((group) =>
          group.categories.map((category) => category.id),
        ),
      );
      if (crossRootIds.length && !availableCategoryIds.size) {
        throw new Error("No product categories are available in the selected roots.");
      }
      this.state.categoryIds = applyQuerySelection
        ? this.query.initialSelection.categoryIds.filter((categoryId) =>
            availableCategoryIds.has(categoryId),
          )
        : [];
      if (applyQuerySelection && (crossRootIds.length || this.query.exactScope)
        && this.state.categoryIds.length !== this.query.initialSelection.categoryIds.length) {
        throw new Error("A selected product category is unavailable in the selected roots.");
      }
      this.state.table.columns = defaultColumns();
      this.renderer.renderCategories();
      this.renderer.renderResults();
      const initialFilters = applyQuerySelection ? this.query.initialSelection.filters : null;
      await this.loadFacetsAndProducts(initialFilters);
    } catch (error) {
      if (!this.isCurrent(request.revision)) return;
      if (this.restartRequired(error)) return this.loadRoots();
      this.state.scopeFailed = true;
      this.state.groups = [];
      this.state.scopeLoading = false;
      this.state.categoryIds = [];
      this.state.filters = {};
      this.state.facets = [];
      this.state.products = [];
      this.state.resultTotal = 0;
      this.state.table.page = 1;
      this.state.table.columns = defaultColumns();
      this.renderer.resetTableInteraction();
      this.renderer.renderCategories();
      this.renderer.renderSelectedFilters();
      this.renderer.renderFacets();
      this.renderer.renderResults();
      this.handleLoadError("Error loading categories", error, request.revision);
    }
  }

  effectiveCategoryIds() {
    if (this.state.categoryIds.length || !this.state.crossRootIds.length) {
      return this.state.categoryIds.slice();
    }
    return this.state.groups.flatMap((group) => group.categories.map((category) => category.id));
  }

  async loadFacetsAndProducts(requestedFilters = null) {
    this.state.scopeFailed = false;
    const categoryIds = this.effectiveCategoryIds();
    if (!categoryIds.length) {
      this.state.scopeLoading = false;
      this.state.facets = [];
      this.renderer.renderFacets();
      await this.loadProducts();
      return;
    }
    this.state.scopeLoading = true;
    const request = this.begin("Loading filters...");
    const input = {
      categoryIds,
      signal: request.signal,
    };
    try {
      const facetResponse = await this.dataService.getFacets(input);
      if (!this.isCurrent(request.revision)) return;
      this.state.facets = facetResponse.data.facets;
      this.state.scopeLoading = false;
      if (requestedFilters && !this.state.skipInitialFilters) {
        const available = selectAvailableFilters(requestedFilters, this.state.facets);
        // Old exact links must never silently widen a retired selection.
        if (this.query.exactScope && Object.entries(requestedFilters)
          .some(([key, values]) => available[key]?.length !== values.length)) {
          this.state.categoryIds = [];
          this.state.facets = [];
          this.renderer.renderCategories("Select a starting category to continue.");
          this.renderer.renderFacets();
          throw new Error("The linked selection does not match the live catalog.");
        }
        this.state.filters = this.state.crossRootIds.length ? requestedFilters : available;
      }
      this.renderer.renderFacets();
      this.renderer.renderSelectedFilters();
      return this.loadProducts();
    } catch (error) {
      if (!this.isCurrent(request.revision)) return;
      if (this.restartRequired(error)) return this.loadRoots();
      this.state.scopeFailed = true;
      this.state.products = [];
      this.state.resultTotal = 0;
      this.state.productResponseReady = false;
      this.state.table.page = 1;
      this.state.table.columns = defaultColumns();
      this.renderer.renderResults();
      const prefix = error.kind === "contract" ? "Invalid API response" : "Error loading filters";
      this.handleLoadError(prefix, error, request.revision);
    }
  }

  async loadProducts() {
    if (this.state.scopeLoading || this.state.scopeFailed) return;
    const table = this.state.table;
    const inquiryIds = this.state.pendingInquiryProductIds;
    const request = this.begin("Loading products...");
    try {
      const response = await this.dataService.getProducts({
        rootId: this.state.rootId,
        categoryIds: this.effectiveCategoryIds(),
        filters: deepCopy(this.state.filters),
        table: { ...table },
        inquiryIds,
        signal: request.signal,
      });
      if (!this.isCurrent(request.revision)) return;
      this.state.products = response.data.items;
      this.state.resultTotal = response.data.total;
      table.page = response.data.pagination.page;
      table.columns = productColumns(response.data.column_keys);
      this.state.productResponseReady = true;
      response.data.inquiry_items.forEach(({ id, sku }) => this.state.inquiryProductSkus.set(id, sku));
      this.state.pendingInquiryProductIds = [];
      this.query.sync();
      this.renderer.renderResults();
      this.finish(request.revision);
    } catch (error) {
      if (!this.isCurrent(request.revision)) return;
      if (this.restartRequired(error)) return this.loadRoots();
      this.state.products = [];
      this.state.resultTotal = 0;
      this.state.productResponseReady = false;
      this.state.table.page = 1;
      this.state.table.columns = defaultColumns();
      this.renderer.renderResults();
      this.handleLoadError(
        error.kind === "contract"
          ? "Invalid API response"
          : "Error loading products",
        error,
        request.revision,
      );
    }
  }
}
