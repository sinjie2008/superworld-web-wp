import { requestJson } from "../catalog-api.js";
import { APP_CONFIG } from "./config.js";
import { CatalogTreeStore } from "../product-catalog.js";
import {
  createDataError,
  expectContract,
  isPlainObject,
  validateErrorEnvelope,
  validateFacetResponse,
  validateProductCategoryResponse,
  validateProductResponse,
  validateRootResponse,
} from "./contracts.js";

function abortedRequestError() {
  return createDataError("aborted", "The API request was cancelled.");
}

async function loadCatalogIndex(catalogTreeStore, signal) {
  if (!signal) return catalogTreeStore.load();
  if (signal.aborted) throw abortedRequestError();

  let abort;
  const aborted = new Promise((_, reject) => {
    abort = () => reject(abortedRequestError());
    signal.addEventListener("abort", abort, { once: true });
  });

  try {
    return await Promise.race([catalogTreeStore.load({ signal }), aborted]);
  } finally {
    signal.removeEventListener("abort", abort);
  }
}

function seriesUrlsById(index, config) {
  const urls = new Map();
  index.series.forEach((node) => {
    if (config.routeUrls?.[node.path]) {
      urls.set(node.id, new URL(config.routeUrls[node.path], location.href).href);
      return;
    }
    const url = new URL(config.catalogUrl, location.href);
    if (url.origin === location.origin && url.pathname === location.pathname) url.search = location.search;
    url.searchParams.set(config.catalogQueryKey, node.path);
    urls.set(node.id, url.href);
  });
  return urls;
}

function addSeriesUrls(response, urls) {
  return {
    ...response,
    data: {
      ...response.data,
      items: response.data.items.map((item) => ({
        ...item,
        seriesUrl: urls?.get(item.seriesId) ?? null,
      })),
    },
  };
}

export function deepCopy(value) {
  return JSON.parse(JSON.stringify(value));
}

async function requestApi(config, windowObject, fetchFunction, endpointName, {method="GET",query={},json,signal}={}) {
 const url=new URL(config.endpoints[endpointName],windowObject.location.href);
 for(const [key,value] of Object.entries(query))url.searchParams.set(key,String(value));
 return requestJson(url.href,{method,body:json,signal});
}

export class ApiDataProvider {
  constructor(config = APP_CONFIG, windowObject = window, fetchFunction = fetch) {
    this.config = config;
    this.window = windowObject;
    this.fetch = fetchFunction;
  }

  getRootCategories({ signal } = {}) {
    return requestApi(this.config, this.window, this.fetch, "rootCategories", {
      method: "GET",
      signal,
    });
  }

  getProductCategories({ rootId, signal }) {
    return requestApi(this.config, this.window, this.fetch, "productCategories", {
      method: "GET",
      query: { root_id: rootId },
      signal,
    });
  }

  getFacets({ categoryIds, signal }) {
    return requestApi(this.config, this.window, this.fetch, "facets", {
      method: "POST",
      json: { category_ids: categoryIds },
      signal,
    });
  }

  getProducts({ categoryIds, filters, rootId, table, inquiryIds = [], signal }) {
    return requestApi(this.config, this.window, this.fetch, "products", {
      method: "POST",
      json: { category_ids: categoryIds, filters, ...(table ? {
        root_id: rootId, pagination: { page: table.page, per_page: table.pageSize },
        search: table.query, sort_key: table.sortKey, sort_direction: table.sortDirection, inquiry_ids: inquiryIds,
      } : {}) },
      signal,
    });
  }
}

function normalizeRootId(rootId) {
  const normalized = Number(rootId);
  expectContract(
    Number.isInteger(normalized) && normalized > 0,
    "request.rootId",
    "positive integer",
    rootId,
  );
  return normalized;
}

function normalizeCategoryIds(categoryIds) {
  expectContract(Array.isArray(categoryIds), "request.categoryIds", "array", categoryIds);
  return Array.from(
    new Set(
      categoryIds.map((categoryId, index) => {
        const normalized = Number(categoryId);
        expectContract(
          Number.isInteger(normalized) && normalized > 0,
          `request.categoryIds[${index}]`,
          "positive integer",
          categoryId,
        );
        return normalized;
      }),
    ),
  );
}

function normalizeFilters(filters) {
  expectContract(isPlainObject(filters), "request.filters", "object", filters);
  const normalized = {};
  Object.entries(filters).forEach(([key, values]) => {
    expectContract(key.length > 0, "request.filters key", "non-empty string", key);
    expectContract(Array.isArray(values), `request.filters.${key}`, "string array", values);
    if (values.length === 0) return;
    normalized[key] = Array.from(
      new Set(
        values.map((value, index) => {
          expectContract(
            typeof value === "string" && value.length > 0,
            `request.filters.${key}[${index}]`,
            "non-empty string",
            value,
          );
          return value;
        }),
      ),
    );
  });
  return normalized;
}

export class SpecificationSearchDataService {
  constructor(provider, catalogTreeStore) {
    this.provider = provider;
    this.catalogTreeStore = catalogTreeStore;
  }

  async getRootCategories(input = {}) {
    return validateRootResponse(await this.provider.getRootCategories(input));
  }

  async getProductCategories(input) {
    const normalized = {
      rootId: normalizeRootId(input.rootId),
      signal: input.signal,
    };
    return validateProductCategoryResponse(await this.provider.getProductCategories(normalized));
  }

  async getFacets(input) {
    const normalized = {
      categoryIds: normalizeCategoryIds(input.categoryIds),
      signal: input.signal,
    };
    return validateFacetResponse(await this.provider.getFacets(normalized));
  }

  async getProducts(input) {
    const normalized = {
      categoryIds: normalizeCategoryIds(input.categoryIds),
      filters: normalizeFilters(input.filters),
      rootId: input.rootId,
      table: input.table,
      inquiryIds: input.inquiryIds,
      signal: input.signal,
    };
    const response = validateProductResponse(
      await this.provider.getProducts(normalized),
      normalized,
    );
    if (response.data.items.length === 0) return response;

    let urls = null;
    try {
      urls = seriesUrlsById(
        await loadCatalogIndex(this.catalogTreeStore, normalized.signal), this.provider.config,
      );
    } catch (error) {
      if (normalized.signal?.aborted || error.code === 'catalog_source_changed') throw error;
    }

    return addSeriesUrls(response, urls);
  }
}
