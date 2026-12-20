import test from "node:test";
import assert from "node:assert/strict";
import { buildQueryString, parseQuerySelection, SpecificationSearchQuery } from "../../assets/js/spec-search/query.js";
import { SpecificationSearchState } from "../../assets/js/spec-search/state.js";
import { SpecificationSearchRequests } from "../../assets/js/spec-search/requests.js";

test("a cross-root link round trips exact series, joined categories and selected part IDs", () => {
  const params = buildQueryString([6, 7, 6], [53, 228], { series: ["EXAMPLE A", "EXAMPLE B"] }, [1453]);
  assert.deepEqual(parseQuerySelection(params), {
    query: "",
    rootId: null,
    crossRootIds: [6, 7],
    categoryIds: [53, 228],
    filters: { series: ["EXAMPLE A", "EXAMPLE B"] },
    inquiryProductIds: [1453],
  });
  assert.equal(parseQuerySelection("root=6").rootId, 6);
});

test("public selections survive synchronization alongside search and unrelated query keys", () => {
  const series = Array.from({length: 126}, (_, index) => "EXAMPLE " + index);
  const query = buildQueryString([6, 7], [53, 228], { series });
  const window = {
    location: { href: "http://localhost/tools/spec-search/?" + query + "&q=abc&preview=true&swc_other_category=5" },
    history: {
      replaceState: (_state, _title, url) => { window.location.href = url; },
    },
  };
  const config = { queryPrefix: "swc_spec_", allowLegacyQuery: true };
  const state = Object.assign(new SpecificationSearchState(), { crossRootIds: [6, 7], categoryIds: [53, 228], filters: { series } });
  const component = new SpecificationSearchQuery(state, window, config);
  component.setInitialSelection(new URL(window.location.href).search);
  component.sync();
  const url = new URL(window.location.href);
  assert.equal(url.searchParams.has("swc_spec_root"), false);
  assert.equal(url.searchParams.has("swc_spec_filter.series"), false);
  assert.deepEqual(url.searchParams.getAll("root"), ["6", "7"]);
  assert.deepEqual(url.searchParams.getAll("category"), ["53", "228"]);
  assert.deepEqual(url.searchParams.getAll("filter.series"), series);
  assert.equal(url.searchParams.get("swc_other_category"), "5");
  assert.equal(url.searchParams.get("q"), "abc");
  assert.equal(url.searchParams.get("preview"), "true");
  const reopened = new SpecificationSearchQuery(state, window, config);
  reopened.setInitialSelection(url.search);
  assert.deepEqual(reopened.initialSelection.filters.series, series);
  assert.deepEqual(reopened.initialSelection.crossRootIds, [6, 7]);
});


test("a stale exact application scope makes no broader products request", async () => {
  const state = new SpecificationSearchState();
  state.rootId = 7;
  state.categoryIds = [53];
  const status = [];
  let productRequests = 0;
  const service = {
    getFacets: async () => ({data: {facets: [{key: "series", values: ["AVAILABLE"]}]}}),
    getProducts: async () => { productRequests++; },
  };
  const renderer = new Proxy({
    setStatus: (message) => status.push(message),
  }, {get: (target, name) => target[name] ?? (() => {})});
  const requests = new SpecificationSearchRequests(state, service, {exactScope: true}, renderer);
  await requests.loadFacetsAndProducts({series: ["RETIRED"]});
  assert.equal(productRequests, 0);
  assert.deepEqual(state.categoryIds, []);
  assert.ok(status.some(message => message.includes("linked selection does not match")));
});

test("exact View Bundle filters retain public URL keys after repeated hydration", () => {
  const series = ["EXAMPLE 1", "EXAMPLE (2)"];
  const query = buildQueryString([6, 7], [53, 228], { series });
  const window = {
    location: { href: "http://localhost/tools/spec-search/?catalog_scope=exact&" + query },
    history: { replaceState: (_state, _title, url) => { window.location.href = url; } },
  };
  const config = { queryPrefix: "swc_spec_", allowLegacyQuery: true };
  const state = Object.assign(new SpecificationSearchState(), { crossRootIds: [6, 7], categoryIds: [53, 228], filters: { series } });
  const component = new SpecificationSearchQuery(state, window, config);
  component.setInitialSelection(new URL(window.location.href).search);
  component.sync();
  component.sync();
  const params = new URL(window.location.href).searchParams;
  assert.equal(params.has("catalog_scope"), false);
  assert.deepEqual(params.getAll("root"), ["6", "7"]);
  assert.deepEqual(params.getAll("category"), ["53", "228"]);
  assert.deepEqual(params.getAll("filter.series"), series);
  assert.equal(params.has("swc_spec_root"), false);
  const reopened = new SpecificationSearchQuery(state, window, config);
  reopened.setInitialSelection(params.toString());
  assert.equal(reopened.exactScope, false);
  assert.deepEqual(reopened.initialSelection.filters.series, series);
});

test("public keys take precedence and a second widget keeps its state separate", () => {
  const window = {
    location: { href: "https://example.org/tools/spec-search/?root=88&swc_spec_root=12&swc_second_root=33&q=A%2BB+%26+C&swc_second_q=abc#results" },
    history: { replaceState: (_, __, href) => { window.location.href = href; } },
  };
  for (const [instance, primary, rootId, term] of [["spec", true, 88, "A+B & C"], ["second", false, 33, "abc"]]) {
    const state = new SpecificationSearchState();
    const query = new SpecificationSearchQuery(state, window, {
      queryPrefix: "swc_" + instance + "_", allowLegacyQuery: primary,
    });
    query.setInitialSelection(new URL(window.location.href).search);
    assert.equal(query.initialSelection.rootId, rootId);
    assert.equal(state.table.query, term);
    state.rootId = rootId;
    query.sync();
  }
  const url = new URL(window.location.href);
  assert.equal(url.hash, "#results");
  assert.equal(url.searchParams.get("q"), "A+B & C");
  assert.equal(url.searchParams.get("root"), "88");
  assert.equal(url.searchParams.get("swc_second_root"), "33");
  assert.equal(url.searchParams.has("swc_spec_root"), false);
});

test("an ordered live root, category-only link and multi-root link send the correct product criteria", async () => {
  for (const [search, expectedRoot, categories] of [
    ["?q=term", 88, []],
    ["?root=12", 12, []],
    ["?root=invalid", 88, []],
    ["?category=120", 12, [120]],
    ["?root=12&root=88", null, [120, 880]],
    ["?root=12&root=88&category=120&category=880", null, [120, 880]],
  ]) {
    const state = new SpecificationSearchState();
    const window = { location: { href: "https://example.org/" + search }, history: { replaceState() {} } };
    const query = new SpecificationSearchQuery(state, window);
    query.setInitialSelection(search);
    const calls = [];
    const service = {
      getRootCategories: async () => ({ data: { categories: [{ id: 12 }, { id: 88 }] } }),
      getProductCategories: async ({ rootId }) => ({ data: { groups: [{ categories: [{ id: rootId * 10 }] }] } }),
      getFacets: async () => ({ data: { facets: [] } }),
      getProducts: async input => {
        calls.push(input);
        return { data: { items: [], total: 0, pagination: { page: 1 }, column_keys: [], inquiry_items: [] } };
      },
    };
    const renderer = new Proxy({}, { get: () => () => {} });
    const requests = new SpecificationSearchRequests(state, service, query, renderer, { rootOrder: [88, 12] });
    await requests.loadRoots();
    assert.deepEqual(state.roots.map(root => root.id), [88, 12]);
    assert.equal(calls.length, 1, search);
    assert.equal(calls[0].rootId, expectedRoot, search);
    assert.deepEqual(calls[0].categoryIds, categories, search);
    assert.equal(calls[0].table.query, new URLSearchParams(search).get("q") ?? "");
    assert.equal(state.productResponseReady, true);
  }
});

test("inquiry navigation keeps off-page IDs paired with the right SKU", () => {
  const state = new SpecificationSearchState();
  state.inquiryProductSkus = new Map([[41, "A+1"], [42, "B (2)"]]);
  const query = new SpecificationSearchQuery(state, { location: { href: "https://example.org/site/" } },
    { inquiryUrl: "/site/inquiry/?lang=en" });
  const url = new URL(query.buildInquiryUrl());
  assert.equal(url.pathname, "/site/inquiry/");
  assert.deepEqual(url.searchParams.getAll("inquiry"), ["41", "42"]);
  assert.deepEqual(url.searchParams.getAll("sku"), ["A+1", "B (2)"]);
  assert.equal(url.searchParams.get("lang"), "en");
});
