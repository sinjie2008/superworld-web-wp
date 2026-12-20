(() => {
    'use strict';

    const registry = window.elementorV2?.editorCanvas?.settingsTransformersRegistry;
    if (!registry) return;

    // Atomic's default-tag provider also resolves raw class IDs such as
    // "section" and "button". PHP keeps these saved semantic classes, while
    // the canvas resolves them to e-default-* (or deduplicates the tag class).
    // Restore only the verified collisions in these native editor documents;
    // keep Elementor's own resolution for every other class.
    const originalClasses = registry.get('classes');
    const semanticAliases = new Set(['section', 'button']);
    if (originalClasses) {
        registry.register('classes', async (value, ...context) => {
            const resolved = await originalClasses(value, ...context);
            if (!Array.isArray(value) || !Array.isArray(resolved)) return resolved;
            return resolved.map((name) => {
                if (typeof name !== 'string' || !name.startsWith('e-default-')) return name;
                const raw = name.slice('e-default-'.length);
                return semanticAliases.has(raw) && value.includes(raw) ? raw : name;
            });
        });
    }


    const original = registry.get('attributes');
    const allowed = /^(?:data-[a-z][a-z0-9_-]*|aria-[a-z][a-z0-9_-]*|role|title|tabindex|hidden|download|type|name|value|disabled|width|height)(?![\s\S])/;
    const escape = (value) => value.replace(/[&<>"']/g, (character) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[character]);
    const unwrap = (value) => value && typeof value === 'object' && '$$type' in value && 'value' in value ? value.value : value;
    const decode = (value) => {
        const text = document.createElement('textarea');
        text.innerHTML = value.replace(/</g, '&lt;').replace(/>/g, '&gt;');
        return text.value;
    };

    registry.register('attributes', (value, ...context) => {
        const attributes = new Map();
        for (const entry of Array.isArray(value) ? value : []) {
            const pair = unwrap(entry);
            if (!pair || typeof pair !== 'object') continue;
            const key = unwrap(pair.key);
            const content = unwrap(pair.value);
            if (typeof key === 'string' && typeof content === 'string') {
                attributes.set(key, decode(content));
            }
        }
        if (attributes.get('data-sw-native') !== '1') {
            return original ? original(value, ...context) : '';
        }

        let newsStyle = '';
        const news = window.SuperworldEditorNews;
        if (news && attributes.has('data-swn-news-cover')) {
            if (attributes.get('data-swn-news-cover') === 'auto' && news.generated) {
                attributes.set('data-swn-news-cover', 'generated');
            }
            if (['radial', 'generated', 'photo'].includes(news.background) && typeof news.style === 'string') {
                attributes.set('data-swn-news-background', news.background);
                newsStyle = 'style="' + escape(news.style) + '" ';
            }
        }

        return newsStyle + [...attributes]
            .filter(([key, content]) => allowed.test(key)
                && (!['width', 'height'].includes(key) || /^[1-9][0-9]{0,5}(?![\s\S])/.test(content)))
            .map(([key, content]) => `${key}="${escape(content)}"`)
            .join(' ');
    });
})();
