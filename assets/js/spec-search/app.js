import { APP_CONFIG } from "./config.js";
import { createDataError } from "./contracts.js";
import { ApiDataProvider, deepCopy, SpecificationSearchDataService } from "./data-service.js";
import { SpecificationSearchDom } from "./dom.js";
import { SpecificationSearchEvents } from "./events.js";
import { SpecificationSearchQuery } from "./query.js";
import { defaultColumns, SpecificationSearchRenderer } from "./render.js";
import { SpecificationSearchRequests } from "./requests.js";
import { SpecificationSearchState } from "./state.js";

export class SpecificationSearchApplication {
  constructor(dependencies = {}) {
    this.config = dependencies.config ?? APP_CONFIG;
    this.window = dependencies.window ?? window;
    this.document = dependencies.document ?? document;
    this.state = dependencies.state ?? new SpecificationSearchState();
    this.dom = dependencies.dom ?? new SpecificationSearchDom(this.document);
    this.query = dependencies.query ?? new SpecificationSearchQuery(this.state, this.window);

    this.provider =
      dependencies.provider ?? dependencies.dataService?.provider ?? this.createProvider();
    this.dataService =
      dependencies.dataService ?? new SpecificationSearchDataService(this.provider);

    this.renderer =
      dependencies.renderer ??
      new SpecificationSearchRenderer(this.state, this.dom, this.query, {
        loadCategories: (...args) => this.requests.loadCategories(...args),
        loadProducts: (...args) => this.requests.loadProducts(...args),
        handleCategoryChange: (...args) => this.events.handleCategoryChange(...args),
      });
    this.requests =
      dependencies.requests ??
      new SpecificationSearchRequests(
        this.state,
        this.dataService,
        this.query,
        this.renderer,
        this.config,
      );
    this.events =
      dependencies.events ??
      new SpecificationSearchEvents(
        this.state,
        this.dom,
        this.query,
        this.renderer,
        this.requests,
        this.window,
      );
    this.initialized = false;
  }

  createProvider() {
    const fetchFunction = this.window.fetch.bind(this.window);
    if (this.config.dataSource === "api") {
      return new ApiDataProvider(this.config, this.window, fetchFunction);
    }
    throw createDataError("config", `Unknown dataSource: ${this.config.dataSource}`);
  }

  initialize() {
    this.destroy();
    if (!this.dom.root.querySelector('[data-spec-id="status-message"]')) return;
    this.state.reset();
    this.query.setInitialSelection(this.window.location.search);
    try {
      this.dom.cache();
      this.dom["table-search"].value = this.state.table.query;
      this.events.bind();
      this.state.table.columns = defaultColumns();
      this.dom["page-size"].value = String(this.state.table.pageSize);
      this.renderer.renderSelectedFilters();
      this.renderer.renderFacets();
      this.renderer.renderResults();
      this.initialized = true;
      void this.requests.loadRoots();
    } catch (error) {
      this.destroy();
      throw error;
    }
  }

  destroy() {
    this.events.unbind();
    this.requests.destroy();
    this.renderer.destroy();
    this.dom.invalidate();
    this.initialized = false;
  }

  getConfig() {
    return this.config;
  }

  getState() {
    return deepCopy({
      roots: this.state.roots,
      groups: this.state.groups,
      facets: this.state.facets,
      products: this.state.products,
      resultTotal: this.state.resultTotal,
      rootId: this.state.rootId,
      crossRootIds: this.state.crossRootIds,
      categoryIds: this.state.categoryIds,
      filters: this.state.filters,
      status: this.state.status,
      error: this.state.error,
      table: {
        query: this.state.table.query,
        sortKey: this.state.table.sortKey,
        sortDirection: this.state.table.sortDirection,
        page: this.state.table.page,
        pageSize: this.state.table.pageSize,
      },
    });
  }
}
