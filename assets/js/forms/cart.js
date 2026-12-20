import {getApi, localUrl, FormRequestError} from './api.js';

const stores = new Map();
const importKeys = ['inquiry', 'sku', 'series', 'path', 'root', 'category'];
const positive = value => /^[1-9][0-9]*$/.test(String(value)) && Number.isSafeInteger(Number(value));

/** Read repeated raw parameters before WordPress/PHP can collapse them. */
export function selectionFromUrl(value) {
    const url = new URL(value, window.location.href);
    const params = url.searchParams;
    const ids = params.getAll('inquiry');
    const skus = params.getAll('sku');
    const paths = [...params.getAll('series'), ...params.getAll('path')];
    const categories = [...new Set(params.getAll('category').filter(positive))];
    const roots = [...new Set(params.getAll('root').filter(positive))];
    const seen = new Set();
    const items = [];
    ids.forEach((id, index) => {
        if (!positive(id) || seen.has(id)) return;
        seen.add(id);
        const item = {id: Number(id)};
        if (skus.length === ids.length && skus[index]) item.sku = skus[index];
        if (paths.length === 1) item.path = paths[0];
        else if (paths.length === ids.length) item.path = paths[index];
        if (categories.length === 1) item.categoryId = Number(categories[0]);
        if (categories.length > 1) item.categoryIds = categories.map(Number);
        items.push(item);
    });
    return {url, items, categoryIds: categories.map(Number), rootIds: roots.map(Number), hasImport: ids.length > 0};
}

export function consumeSelectionUrl(value) {
    const url = new URL(value, window.location.href);
    importKeys.forEach(key => url.searchParams.delete(key));
    return url;
}

function validateItems(data) {
    if (!Array.isArray(data?.items) || data.items.some(item => !item || !positive(item.id) || !positive(item.quantity) || typeof item.sku !== 'string')) {
        throw new FormRequestError('The cart service returned an invalid response. Your previous cart is retained.', 'invalid_response');
    }
    return data.items;
}

/** The server holds the 30-day cart; the browser only holds a rendered snapshot. */
export class InquiryCart {
    constructor(config) {
        this.api = getApi(config);
        this.items = [];
        this.loaded = false;
        this.busy = false;
        this.pendingOperations = 0;
        this.listeners = new Set();
        this.queue = Promise.resolve();
        this.loading = null;
        this.loadingRevision = -1;
        this.revision = 0;
        this.refreshSequence = 0;
        this.acceptedRefreshSequence = 0;
        this.initializing = null;
        this.channel = typeof BroadcastChannel === 'function' ? new BroadcastChannel('superworld-inquiry-cart') : null;
        this.channel?.addEventListener('message', () => { if (this.loaded && !this.busy) this.refresh().catch(() => {}); });
        window.addEventListener('focus', () => { if (this.loaded && !this.busy) this.refresh().catch(() => {}); });
    }

    subscribe(listener) {
        this.listeners.add(listener);
        listener(this);
        return () => this.listeners.delete(listener);
    }

    emit() { this.listeners.forEach(listener => listener(this)); }

    accept(data, broadcast = false) {
        this.items = validateItems(data);
        this.loaded = true;
        this.emit();
        if (broadcast) this.channel?.postMessage({changed: true});
        return this.items;
    }

    async refresh({force = false} = {}) {
        if (!force && this.loading && this.loadingRevision === this.revision) return this.loading;
        const revision = this.revision;
        const sequence = ++this.refreshSequence;
        this.loadingRevision = revision;
        const pending = this.api.request('cart').then(data => {
            if (revision !== this.revision || sequence < this.acceptedRefreshSequence) return this.items;
            this.acceptedRefreshSequence = sequence;
            return this.accept(data);
        }).finally(() => { if (this.loading === pending) this.loading = null; });
        this.loading = pending;
        return pending;
    }

    async initialize() {
        if (this.initializing) return this.initializing;
        const selection = selectionFromUrl(window.location.href);
        this.initializing = (async () => {
            if (selection.hasImport) {
                if (!selection.items.length) {
                    await this.refresh();
                    throw new FormRequestError('The inquiry link contains no valid product IDs. Select products again from the catalog.');
                }
                try {
                    // Query-string SKU and category labels may predate a catalog refresh.
                    await this.merge(selection.items.map(({id}) => ({id})));
                    if (window.location.href === selection.url.href) window.history.replaceState(window.history.state, '', consumeSelectionUrl(selection.url).href);
                } catch (error) {
                    if (!this.loaded) await this.refresh().catch(() => {});
                    throw error;
                }
            } else await this.refresh();
        })().finally(() => { this.initializing = null; });
        return this.initializing;
    }

    mutate(body) {
        this.revision++;
        this.pendingOperations++;
        this.busy = true;
        this.emit();
        const operation = this.queue.catch(() => {}).then(async () => {
            try {
                const data = await this.api.request('cart', {method: 'POST', body});
                this.revision++;
                return this.accept(data, true);
            } catch (error) {
                this.revision++;
                // The server may have committed before a response was lost. Reconcile before retry.
                await this.refresh({force: true}).catch(() => {});
                throw error;
            } finally {
                this.pendingOperations--;
                this.busy = this.pendingOperations > 0;
                this.emit();
            }
        });
        this.queue = operation;
        return operation;
    }

    merge(items, context = {}) {
        const identities = items.map(item => {
            if (!item.path && !item.categoryId && !item.categoryIds?.length && context.categoryIds?.length) return {...item, categoryIds: context.categoryIds};
            return item;
        });
        return this.mutate({action: 'merge', items: identities});
    }
    remove(id) { return this.mutate({action: 'remove', id}); }
    clear() { return this.mutate({action: 'clear'}); }
    adjust(id, delta) {
        if (delta !== 1 && delta !== -1) return Promise.reject(new FormRequestError('Choose a valid quantity adjustment.'));
        return this.mutate({action: 'adjust', id, delta});
    }
    quantity(id, quantity) {
        const item = this.items.find(item => String(item.id) === String(id));
        if (!item) return Promise.reject(new FormRequestError('This product is no longer in your cart. Please refresh it.'));
        return this.adjust(id, quantity - Number(item.quantity));
    }
}

export function getCart(config) {
    const key = localUrl(config.urls.cart);
    if (!stores.has(key)) stores.set(key, new InquiryCart(config));
    return stores.get(key);
}
