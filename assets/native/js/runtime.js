/* Native widget lifecycle. One public namespace; all state belongs to a root. */
(function () {
    'use strict';
    if (window.SuperworldNativeWidgets) return;
    const factories = new Map();
    const mounted = new Map();
    let identitySequence = 0;
    const precedes = (first, second) => Boolean(first.compareDocumentPosition(second) & Node.DOCUMENT_POSITION_FOLLOWING);
    function isolateIdentity(root) {
        const outside = [...document.querySelectorAll('[id]')].filter(element => {
            if (element === root || root.contains(element)) return false;
            const owner = element.closest('[data-swc-ew]');
            return !owner || mounted.has(owner) || precedes(owner, root);
        });
        const used = new Set(outside.map(element => element.id));
        const remap = new Map();
        const sequence = ++identitySequence;
        for (const element of [root, ...root.querySelectorAll('[id]')]) {
            if (!element.id) continue;
            const previous = element.id;
            if (used.has(previous)) {
                let candidate = previous + '-swc-' + sequence;
                let suffix = 2;
                while (used.has(candidate) || document.getElementById(candidate)) candidate = previous + '-swc-' + sequence + '-' + suffix++;
                element.id = candidate;
                // References in a cloned root belong to its cloned descendants.
                if (!remap.has(previous)) remap.set(previous, candidate);
            }
            used.add(element.id);
        }
        if (!remap.size) return;
        for (const element of [root, ...root.querySelectorAll('*')]) {
            for (const attribute of ['aria-controls', 'aria-labelledby', 'aria-describedby', 'aria-owns', 'aria-activedescendant', 'for']) {
                if (element.hasAttribute(attribute)) element.setAttribute(attribute, element.getAttribute(attribute).split(/\s+/).map(id => remap.get(id) || id).join(' '));
            }
            for (const attribute of ['href', 'xlink:href']) {
                const value = element.getAttribute(attribute);
                if (value?.startsWith('#') && remap.has(value.slice(1))) element.setAttribute(attribute, '#' + remap.get(value.slice(1)));
            }
        }
    }
    function destroy(root) {
        const state = mounted.get(root);
        if (!state) return;
        state.abort.abort();
        if (typeof state.cleanup === 'function') state.cleanup();
        mounted.delete(root);
    }
    function mount(root, force = false) {
        const factory = factories.get(root.dataset.swcEw);
        if (!factory || !root.isConnected || (mounted.has(root) && !force)) return;
        destroy(root);
        isolateIdentity(root);
        const key = root.dataset.queryKey;
        if (key) {
            const used = new Set([...document.querySelectorAll('[data-swc-ew][data-query-key]')].filter(other => other !== root && (mounted.has(other) || precedes(other, root))).map(other => other.dataset.queryKey));
            if (used.has(key)) {
                const suffix = (root.closest('[data-id]')?.dataset.id || root.id || 'instance').replace(/[^a-z0-9_-]/gi, '');
                const base = key + '_' + suffix;
                let candidate = base;
                let count = 2;
                while (used.has(candidate)) candidate = base + '_' + count++;
                root.dataset.queryKey = candidate;
            }
        }
        const abort = new AbortController();
        const state = {abort, cleanup: null};
        mounted.set(root, state);
        const context = {
            signal: abort.signal,
            on(target, event, handler, options = {}) { target?.addEventListener(event, handler, {...options, signal: abort.signal}); },
        };
        try { state.cleanup = factory(root, context); }
        catch (error) { destroy(root); throw error; }
    }
    function scan(scope = document, force = false) {
        if (scope.matches?.('[data-swc-ew]')) mount(scope, force);
        scope.querySelectorAll?.('[data-swc-ew]').forEach(root => mount(root, force));
    }
    const observer = new MutationObserver(records => {
        for (const record of records) for (const node of record.addedNodes) if (node.nodeType === 1) scan(node);
        for (const root of mounted.keys()) if (!root.isConnected) destroy(root);
    });
    function start() {
        scan();
        observer.observe(document.documentElement, {subtree: true, childList: true});
    }
    window.SuperworldNativeWidgets = Object.freeze({
        register(name, factory) { factories.set(name, factory); scan(); },
        scan,
    });
    let editorHooked = false;
    function editor() {
        if (editorHooked || !window.elementorFrontend?.hooks) return;
        editorHooked = true;
        window.elementorFrontend.hooks.addAction('frontend/element_ready/global', scope => scan(scope[0] || scope, true));
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once: true}); else start();
    window.jQuery?.(window).on('elementor/frontend/init.swcEw', editor);
    editor();
    window.addEventListener('pagehide', () => { for (const root of mounted.keys()) destroy(root); });
    window.addEventListener('pageshow', () => scan());
}());
