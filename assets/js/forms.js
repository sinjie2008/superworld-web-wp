import {FormComponent} from './forms/component.js';
import {getCart, selectionFromUrl, consumeSelectionUrl} from './forms/cart.js';
import {localUrl} from './forms/api.js';

const mounted = new Map();
const hooked = new WeakSet();
let duplicateId = 0;

function globalConfig() {
    const global = window.SuperworldForms;
    if (global?.urls) return {...global, formConfig: global.formConfig || global.config || {}};
    const root = document.querySelector('[data-sw-form-component]');
    try { return root ? JSON.parse(root.dataset.config) : null; } catch { return null; }
}

function releaseRemoved() {
    for (const [root, instance] of mounted) if (!root.isConnected) { instance.destroy(); mounted.delete(root); }
}

/** Elementor may clone rendered widgets, including their IDs and serialized key. */
function isolateMount(root, config) {
    const used = new Set([...mounted.values()].map(instance => instance.config.key));
    const originalKey = config.key;
    let suffix = 1;
    while (used.has(config.key)) config.key = `${originalKey}-${++suffix}`;
    if (config.key !== originalKey) {
        config.queryPrefix = `swf_${config.key}_`;
        config.disableLegacyQuery = true;
    }
    const originalId = root.id;
    const outside = new Set([...document.querySelectorAll('[id]')].filter(element => element !== root && !root.contains(element)).map(element => element.id));
    const changed = new Map();
    const seen = new Set();
    for (const element of [root, ...root.querySelectorAll('[id]')]) {
        if (element.id && (outside.has(element.id) || seen.has(element.id))) {
            const oldId = element.id;
            element.id = element !== root && originalId && oldId.startsWith(originalId + '-') ? root.id + oldId.slice(originalId.length) : `${oldId}-mount-${++duplicateId}`;
            changed.set(oldId, element.id);
        }
        if (element.id) seen.add(element.id);
    }
    if (changed.size) {
        for (const element of root.querySelectorAll('[for],[aria-labelledby],[aria-describedby],[aria-controls],[href]')) {
            for (const attribute of ['for', 'aria-labelledby', 'aria-describedby', 'aria-controls']) {
                if (element.hasAttribute(attribute)) element.setAttribute(attribute, element.getAttribute(attribute).split(/\s+/).map(id => changed.get(id) || id).join(' '));
            }
            const href = element.getAttribute('href');
            if (href?.startsWith('#') && changed.has(href.slice(1))) element.setAttribute('href', '#' + changed.get(href.slice(1)));
        }
    }
    // Future clones and the multiple-instance detector see the allocated key.
    root.dataset.config = JSON.stringify(config);
}

export function initForms(scope = document) {
    releaseRemoved();
    const roots = [...(scope.querySelectorAll?.('[data-sw-form-component]') || [])];
    if (scope.matches?.('[data-sw-form-component]')) roots.unshift(scope);
    for (const root of roots) {
        if (mounted.has(root)) continue;
        try {
            const config = JSON.parse(root.dataset.config);
            config.formConfig ||= window.SuperworldForms?.config || {};
            isolateMount(root, config);
            const instance = new FormComponent(root, config);
            mounted.set(root, instance);
        } catch {
            const status = root.querySelector('[data-form-status]');
            if (status) { status.setAttribute('role', 'alert'); status.textContent = 'This form could not be started. Please reload the page.'; }
        }
    }
}

function selectionStatus(target, message, error = false) {
    const owner = target?.closest?.('[data-sw-component],[data-sw-parts],[data-sw-form-component]') || target;
    if (!owner?.append) return;
    let status = owner.querySelector('[data-form-selection-status]');
    if (!status) {
        status = document.createElement('p');
        status.dataset.formSelectionStatus = '';
        status.className = 'sw-form-selection-status';
        status.setAttribute('aria-live', 'polite');
        owner.append(status);
    }
    status.textContent = message;
    status.setAttribute('role', error ? 'alert' : 'status');
}

function bindCatalogIntegration() {
    window.addEventListener('superworld:selection', event => {
        const config = globalConfig();
        if (!config || event.detail?.selected === false || !Array.isArray(event.detail?.items) || !event.detail.items.length) return;
        const items = event.detail.items;
        selectionStatus(event.target, 'Saving selected products…');
        void getCart(config).merge(items).then(() => {
            if (event.target.isConnected) selectionStatus(event.target, 'Selected products saved to your inquiry cart.');
        }).catch(error => {
            if (event.target.isConnected) selectionStatus(event.target, error.message || 'Selected products could not be saved. Use Inquiry to try again.', true);
        });
    });
    // Bubble at window so existing widget/document consumers can cancel navigation first.
    window.addEventListener('superworld:inquiry', event => {
        if (event.defaultPrevented || !event.cancelable) return;
        const config = globalConfig();
        if (!config || typeof event.detail?.url !== 'string') return;
        let selection;
        try {
            selection = selectionFromUrl(localUrl(event.detail.url));
        } catch { return; }
        const items = Array.isArray(event.detail.items) && event.detail.items.length ? event.detail.items : selection.items;
        if (!items.length) return;
        event.preventDefault();
        selectionStatus(event.target, 'Saving selected products…');
        const pending = getCart(config).merge(items, {categoryIds: selection.categoryIds, rootIds: selection.rootIds});
        event.detail.cartPromise = pending;
        void pending.then(() => {
            location.assign(consumeSelectionUrl(selection.url).href);
        }).catch(error => {
            if (event.target.isConnected) selectionStatus(event.target, error.message || 'Selected products could not be saved. Please try Inquiry again.', true);
        });
    });
}

function start() {
    initForms();
    bindCatalogIntegration();
    const observer = new MutationObserver(records => {
        for (const record of records) for (const node of record.addedNodes) if (node.nodeType === 1) initForms(node);
        releaseRemoved();
    });
    observer.observe(document.documentElement, {childList: true, subtree: true});
    const hook = () => {
        const frontend = window.elementorFrontend;
        if (frontend?.hooks && !hooked.has(frontend)) {
            hooked.add(frontend);
            frontend.hooks.addAction('frontend/element_ready/shortcode.default', scope => initForms(scope?.[0] || scope));
        }
    };
    hook();
    if (window.jQuery) window.jQuery(window).on('elementor/frontend/init', hook);
    else window.addEventListener('elementor/frontend/init', hook);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once: true});
else start();
