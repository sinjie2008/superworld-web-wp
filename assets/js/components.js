import { CatalogComponent } from './catalog-component.js';
import { SpecificationComponent } from './spec-component.js';

const mounted = new Map();
const hooked = new WeakSet();
let duplicateId = 0;

function releaseRemoved() {
    for (const [root, instance] of mounted) if (!root.isConnected) { instance.destroy(); mounted.delete(root); }
}

function isolateMount(root, config) {
    const used = new Set([...mounted.values()].map(instance => instance.config.key));
    const original = config.key;
    let suffix = 1;
    while (used.has(config.key)) config.key = `${original}-${++suffix}`;
    if (original !== config.key) {
        const oldPath = `swc_${original}_path`;
        if (config.catalogQueryKey === oldPath) config.catalogQueryKey = `swc_${config.key}_path`;
        if (config.catalogKey === original) config.catalogKey = config.key;
        if (config.queryKey) config.queryKey = `swc_${config.key}_path`;
        if (config.queryPrefix) config.queryPrefix = `swc_${config.key}_`;
        config.allowLegacyQuery = false;
    }
    const changed = new Map();
    const originalRootId = root.id;
    const outsideIds = new Set([...document.querySelectorAll('[id]')].filter(element => element !== root && !root.contains(element)).map(element => element.id));
    const seenIds = new Set();
    for (const element of [root, ...root.querySelectorAll('[id]')]) {
        if (element.id && (outsideIds.has(element.id) || seenIds.has(element.id))) {
            const old = element.id;
            element.id = element !== root && originalRootId && old.startsWith(originalRootId + '-')
                ? root.id + old.slice(originalRootId.length) : `${old}-mount-${++duplicateId}`;
            changed.set(old, element.id);
        }
        if (element.id) seenIds.add(element.id);
    }
    if (root.id !== originalRootId) for (const element of root.querySelectorAll('[name]')) {
        if (element.name.startsWith(originalRootId + '-')) element.name = root.id + element.name.slice(originalRootId.length);
    }
    if (changed.size) for (const element of root.querySelectorAll('[for],[aria-labelledby],[aria-describedby],[aria-controls],[headers],[href]')) {
        for (const attribute of ['for','aria-labelledby','aria-describedby','aria-controls','headers']) {
            if (element.hasAttribute(attribute)) element.setAttribute(attribute, element.getAttribute(attribute).split(/\s+/).map(id => changed.get(id) || id).join(' '));
        }
        const href = element.getAttribute('href');
        if (href?.startsWith('#') && changed.has(href.slice(1))) element.setAttribute('href', '#' + changed.get(href.slice(1)));
    }
}

export function initComponents(scope = document) {
    releaseRemoved();
    const roots = [...(scope.querySelectorAll?.('[data-sw-component]') || [])];
    if (scope.matches?.('[data-sw-component]')) roots.unshift(scope);
    for (const root of roots) {
        if (mounted.has(root)) continue;
        try {
            const config = JSON.parse(root.dataset.config);
            isolateMount(root, config);
            const instance = config.kind === 'spec' ? new SpecificationComponent(root, config) : new CatalogComponent(root, config);
            mounted.set(root, instance);
        } catch {
            const status = root.querySelector('[data-sw-status]');
            if (status) { status.setAttribute('role', 'alert'); status.textContent = 'The product component is unavailable.'; }
        }
    }
}
function start() {
    initComponents();
    const observer = new MutationObserver(records => {
        for (const record of records) for (const node of record.addedNodes) if (node.nodeType === 1) initComponents(node);
        releaseRemoved();
    });
    observer.observe(document.documentElement, {childList:true,subtree:true});
    const hook = () => {
        const frontend = window.elementorFrontend;
        if (frontend?.hooks && !hooked.has(frontend)) {
            hooked.add(frontend);
            frontend.hooks.addAction('frontend/element_ready/shortcode.default', scope => initComponents(scope?.[0] || scope));
        }
    };
    hook();
    if (window.jQuery) window.jQuery(window).on('elementor/frontend/init', hook);
    else window.addEventListener('elementor/frontend/init', hook);
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once:true});
else start();
