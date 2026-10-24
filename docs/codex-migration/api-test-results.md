# API test results

## Live integration

Verified through the real WordPress HTTP/REST adapter against `http://localhost/Foundational-Electronics-Core-Systems/api`, with fixture mode disabled. Backend health reports `database: connected` and `writeOperations: false`. Port 4173 is only the reference frontend.

| WordPress route under `/wp-json/superworld/v1/` | Backend route under the configured `/api/` | Method / criteria | Result |
| --- | --- | --- | --- |
| `tree` | `tree` | GET | 200; hierarchy labels/IDs/paths/counts match source |
| `resolve` | `resolve` | GET `path` | 200; actual A4K resource and breadcrumb |
| `categories` | `categories/<path>` | GET | Preserved existing route/contract |
| `series` | `series/<path>` | GET | 200; resource, metadata and actual part count |
| `fields` | `series/<path>/fields` | GET | 200; real field definitions/units |
| `parts` | `series/<path>/parts` | GET `page,per_page,search,sort,direction,filter` | 200; live parts and pagination |
| `facets` | `series/<path>/facets` | GET | All 29 EMC series returned 200; ranges independently audited |
| `search` | `search` | GET `q` | Preserved existing route/contract |
| `spec-search/root-categories` | `spec-search/root-categories/` | GET | 200; both real roots |
| `spec-search/product-categories` | `spec-search/product-categories/` | GET `root_id` | 200; dependent grouped categories |
| `spec-search/facets` | `spec-search/facets/` | JSON POST `category_ids` | 200; dynamic real facets |
| `spec-search/products` | `spec-search/products/` | JSON POST `category_ids,filters` | 200; six current A4K parts in inspected category |

Existing catalog REST responses remain decoded backend data. New spec routes return `{success:true,data,correlationId}` and `Cache-Control: no-store`; validation failures use WordPress errors. Upstream methods, actual paths and JSON bodies are captured in `wordpress-upstream.ndjson` outside the repository. Empty spec filters serialize as a JSON object. No mutation endpoint or business inquiry was invoked.

The local project-prefix backend uses canonical trailing-slash spec endpoints. Its `.php` routes returned 404 during baseline discovery. The plugin wiring now selects directory style by default; the client constructor still supports its original PHP style, and hosts can explicitly set `SUPERWORLD_SPEC_SEARCH_ROUTE_STYLE='php'`.

## Controlled negative checks

`php-contract-checks.php` executed **45/45 PASS** outside the repository against actual guarded WordPress bootstrap. Checks cover live captured-tree validation, corrupt hierarchy, invalid paths/IDs/filter forms, exact dotted keys, metadata-address SSRF rejection, retained TLS verification, blocked redirects, response-size bounds, safe malformed-JSON/network errors, both spec suffix styles, JSON POST semantics, safe media schemes/credentials/relative resolution, unsafe destination origins, shared key allocation/suffix collisions, destination query keys, escaped paths, invalid REST JSON/content type/query smuggling and oversized bodies.

These transport failures are deliberately controlled negative cases, separately identified from live acceptance. No fixture was substituted for a failed live request. Current evidence is retained in [PHP check results](evidence/php-contract-checks.json), the deduplicated [upstream request summary](evidence/upstream-request-summary.json), and [functional results](functional-test-results.md).

The final [reference-server-off test](evidence/independence.json) confirmed backend health/database connectivity, all five components, six A4K Specification Search results and the preserved `tree`, `categories`, `parts` and actual-SKU `search` GET routes with port 4173 stopped. All passed; the preview was restored afterward. Upstream history includes baseline failures diagnosed before the adapter repair, so it is an audit trail rather than a claim that every historical request returned 200.

