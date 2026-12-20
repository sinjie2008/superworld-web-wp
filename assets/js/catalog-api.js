/** WordPress is the only data transport. No reference server or fixture fallback. */
// A shared abort signal identifies the reads composing a single catalogue view.
const revisions = new WeakMap();
export function revisionOf(signal) { return signal ? revisions.get(signal) : undefined; }
export function bindRevision(signal, revision) {
    if (!signal || !revision) return;
    if (revisions.has(signal) && revisions.get(signal) !== revision) {
        const error = new Error('Catalogue source changed during the request.');
        error.code = 'catalog_source_changed';
        throw error;
    }
    revisions.set(signal, revision);
}

export async function requestJson(url, { method = 'GET', body, signal } = {}) {
    const controller = new AbortController();
    const abort = () => controller.abort();
    if (signal?.aborted) controller.abort();
    else signal?.addEventListener('abort', abort, { once: true });
    let timedOut = false;
    const timeout = setTimeout(() => {timedOut=true;controller.abort();}, 30000);
    try {
        const response = await fetch(url, { method, signal: controller.signal, credentials: 'same-origin',
            headers: { Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) },
            ...(body ? { body: JSON.stringify(body) } : {}) });
        let data;
        try { data = await response.json(); } catch { throw new Error('The product service returned an invalid response.'); }
        if (!response.ok) {
            const error = new Error('Product data is unavailable. Please try again.');
            error.code = data?.code;
            error.correlationId = data?.data?.correlationId;
            throw error;
        }
        if (!data || typeof data !== 'object') throw new Error('The product service returned an invalid response.');
        bindRevision(signal, response.headers?.get?.('X-Superworld-Catalog-Revision'));
        return data;
    } catch (error) {
        if (timedOut) throw new Error('The product service timed out. Please try again.');
        throw error;
    } finally {
        clearTimeout(timeout);
        signal?.removeEventListener('abort', abort);
    }
}

export class CatalogApi {
    constructor(urls) { this.urls = urls; }
    request(operation, { signal, query = {} } = {}) {
        const url = new URL(this.urls[operation], location.href);
        for (const [key, value] of Object.entries(query)) {
            if (value !== '' && value !== undefined && value !== null) {
                if (Array.isArray(value)) for (const item of value) url.searchParams.append(key + '[]', String(item));
                else url.searchParams.set(key, String(value));
            }
        }
        return requestJson(url.href, { signal });
    }
    tree(options) { return this.request('tree', options); }
    resolve(path, options) { return this.request('resolve', { ...options, query: { path } }); }
    category(path, options) { return this.request('categories', { ...options, query: { path } }); }
    series(path, options) { return this.request('series', { ...options, query: { path } }); }
    fields(path, options) { return this.request('fields', { ...options, query: { path } }); }
    facets(path, options) { return this.request('facets', { ...options, query: { path } }); }
    summary(path, options) { return this.request('summary', { ...options, query: { path } }); }
    categorySummaries(path, { signal, page = 1, perPage = 150 } = {}) {
        return this.request('category-summaries', { signal, query: { path, page, per_page: perPage } });
    }
    async parts(path, { signal, page = 1, perPage = 10, search = '', filters = {}, sort, direction } = {}) {
        const query = { path, page, per_page: perPage, search, sort, direction };
        for (const [key, value] of Object.entries(filters)) query[`filter[${key}]`] = value;
        const result = await this.request('parts', { signal, query });
        const pagination = result?.pagination;
        const valid = result?.series?.path === path && Array.isArray(result.parts) && pagination
            && ['page','per_page','last_page'].every(key=>Number.isInteger(pagination[key]) && pagination[key]>0)
            && Number.isInteger(pagination.total) && pagination.total>=0 && pagination.per_page<=100
            && pagination.page<=pagination.last_page && result.parts.length<=pagination.per_page
            && result.parts.every(part=>Number.isInteger(part?.id) && part.id>0 && typeof part.sku==='string'
                && typeof part.name==='string' && part.values && typeof part.values==='object' && !Array.isArray(part.values)
                && Object.values(part.values).every(value=>value===null || ['string','number','boolean'].includes(typeof value)));
        if (!valid) throw new Error('The product service returned an invalid parts response.');
        return result;
    }
}
