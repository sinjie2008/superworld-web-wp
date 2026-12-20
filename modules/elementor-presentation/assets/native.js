(() => {
    'use strict';
    // Existing Core controllers keep handling the unchanged site. Native product
    // carousels own their saved children; keep them out of Core's initial scan.
    document.querySelectorAll('[data-swn-product-carousel][data-carousel]').forEach((root) => {
        root.dataset.swnCarouselName = root.dataset.carousel;
        root.removeAttribute('data-carousel');
    });
    const controllers = new Map();
    const mountCollection = (root) => {
        if (controllers.has(root)) return;
        const viewport = root.querySelector('.swn-collection-window');
        const track = root.querySelector('.swn-collection-track');
        if (!viewport || !track) return;
        const abort = new AbortController();
        const previous = root.querySelector('[data-swn-prev]');
        const next = root.querySelector('[data-swn-next]');
        const dots = root.querySelector('[data-swn-dots]');
        const pause = root.querySelector('[data-swn-pause]');
        const status = root.querySelector('[data-swn-status]');
        const tabs = [...(root.closest('section') || root.closest('.elementor-widget') || root).querySelectorAll('[data-swn-product-tab]')];
        let page = 0;
        let pages = 1;
        let stepDistance = 1;
        let timer = 0;
        let userPaused = false;
        let hovered = false;
        const move = (target, announce = true) => {
            page = Math.max(0, Math.min(pages - 1, target));
            const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
            viewport.scrollTo({ left: Math.min(viewport.scrollWidth - viewport.clientWidth, page * stepDistance), behavior: reduced ? 'instant' : 'smooth' });
            if (announce && status) status.textContent = `Page ${page + 1} of ${pages}`;
        };
        const restart = () => {
            clearInterval(timer);
            if (root.dataset.swnAutoplay !== '1' || userPaused || hovered || root.contains(document.activeElement)
                || document.hidden || window.elementorFrontend?.isEditMode?.() || pages < 2
                || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            timer = setInterval(() => move((page + 1) % pages, false), Math.max(3, Number(root.dataset.swnDelay) || 4.5) * 1000);
        };
        const sync = () => {
            const items = [...track.querySelectorAll('.swn-item,.swn-loop[data-e-type="e-collection-loop-item"]')].filter(item => !item.hidden);
            const gap = parseFloat(getComputedStyle(track).gap) || 0;
            const cardWidth = items[0]?.getBoundingClientRect().width || viewport.clientWidth;
            const visible = Math.max(1, Math.floor((viewport.clientWidth + gap + 1) / (cardWidth + gap)));
            const step = root.dataset.swnAdvance === 'page' ? visible : 1;
            stepDistance = Math.max(1, (cardWidth + gap) * step);
            const maximum = Math.max(0, viewport.scrollWidth - viewport.clientWidth);
            pages = Math.max(1, Math.ceil(Math.max(0, maximum - 1) / stepDistance) + 1);
            page = viewport.scrollLeft >= maximum - 2 ? pages - 1 : Math.min(pages - 1, Math.round(viewport.scrollLeft / stepDistance));
            if (root.classList.contains('swn-collection--hero')) {
                const copy = root.closest('.home-hero')?.querySelector('.home-hero-copy[data-sw-native="1"]');
                if (copy) copy.hidden = page !== 0;
            }
            if (previous) previous.disabled = page === 0;
            if (next) next.disabled = page >= pages - 1;
            if (dots) {
                if (dots.children.length !== pages) {
                    dots.replaceChildren(...Array.from({ length: pages }, (_, index) => {
                        const dot = document.createElement('button');
                        dot.type = 'button'; dot.className = 'carousel-dot';
                        dot.setAttribute('aria-label', `Go to page ${index + 1}`);
                        dot.addEventListener('click', () => { move(index); restart(); }, { signal: abort.signal });
                        return dot;
                    }));
                }
                [...dots.children].forEach((dot, index) => { dot.classList.toggle('is-active', index === page); dot.setAttribute('aria-pressed', String(index === page)); });
            }
            restart();
        };
        tabs.forEach(tab => tab.addEventListener('click', () => {
            const group = tab.dataset.swnProductTab;
            track.querySelectorAll('[data-swn-catalog-group]').forEach(item => { item.hidden = item.dataset.swnCatalogGroup !== group; });
            tabs.forEach(button => { const selected = button === tab; button.classList.toggle('is-active', selected); button.setAttribute('aria-pressed', String(selected)); });
            viewport.scrollLeft = 0; sync();
        }, { signal: abort.signal }));
        if (tabs.length && root.classList.contains('swn-collection--families')) {
            track.querySelectorAll('[data-swn-catalog-group]').forEach(item => { item.hidden = item.dataset.swnCatalogGroup !== 'general'; });
            tabs.forEach(button => {
                const selected = button.dataset.swnProductTab === 'general';
                button.classList.toggle('is-active', selected);
                button.setAttribute('aria-pressed', String(selected));
            });
        }
        previous?.addEventListener('click', () => { move(page - 1); restart(); }, { signal: abort.signal });
        next?.addEventListener('click', () => { move(page + 1); restart(); }, { signal: abort.signal });
        pause?.addEventListener('click', () => { userPaused = !userPaused; pause.setAttribute('aria-pressed', String(userPaused)); pause.textContent = userPaused ? 'Play slideshow' : 'Pause slideshow'; restart(); }, { signal: abort.signal });
        root.addEventListener('mouseenter', () => { hovered = true; restart(); }, { signal: abort.signal });
        root.addEventListener('mouseleave', () => { hovered = false; restart(); }, { signal: abort.signal });
        root.addEventListener('focusin', restart, { signal: abort.signal });
        root.addEventListener('focusout', () => queueMicrotask(restart), { signal: abort.signal });
        viewport.addEventListener('scroll', sync, { passive: true, signal: abort.signal });
        viewport.addEventListener('keydown', (event) => {
            if (event.target !== viewport || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            move(event.key === 'Home' ? 0 : event.key === 'End' ? pages - 1 : page + (event.key === 'ArrowLeft' ? -1 : 1));
            restart();
        }, { signal: abort.signal });
        document.addEventListener('visibilitychange', restart, { signal: abort.signal });
        const resize = new ResizeObserver(sync);
        resize.observe(viewport);
        controllers.set(root, () => { clearInterval(timer); resize.disconnect(); abort.abort(); });
        sync();
    };
    const mountLoopSizing = (root) => {
        if (controllers.has(root)) return;
        let swiper;
        let restore;
        const adopt = () => {
            const viewport = root.querySelector('.swiper,.swiper-container');
            const candidate = viewport?.swiper;
            if (!candidate || candidate.destroyed || candidate === swiper) return;
            restore?.();
            swiper = candidate;
            const settings = [swiper.params, ...Object.values(swiper.params.breakpoints || {})];
            const previous = settings.map(config => [config, config.slidesPerView]);
            // Swiper's public automatic-width mode measures the responsive CSS
            // cards while the native Loop still owns its query and navigation.
            settings.forEach(config => { config.slidesPerView = 'auto'; });
            viewport.querySelectorAll('.swiper-slide').forEach(slide => { slide.style.width = ''; });
            restore = () => {
                previous.forEach(([config, value]) => { config.slidesPerView = value; });
            };
            swiper.update();
        };
        const observer = new MutationObserver(adopt);
        observer.observe(root, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
        const resize = new ResizeObserver(() => { adopt(); if (swiper && !swiper.destroyed) swiper.update(); });
        resize.observe(root);
        controllers.set(root, () => { observer.disconnect(); resize.disconnect(); restore?.(); });
        adopt();
    };
    const mountProducts = (root) => {
        if (controllers.has(root)) return;
        if (root.dataset.swnCarouselName) root.dataset.carousel = root.dataset.swnCarouselName;
        const track = root.querySelector('.carousel-track');
        const viewport = root.querySelector('.carousel-window');
        if (!track || !viewport) return;
        const scope = root.closest('section') || root.parentElement;
        const tabs = [...scope.querySelectorAll('[data-swn-product-tab]')];
        const previous = root.querySelector('[data-prev],[data-company-prev]');
        const next = root.querySelector('[data-next],[data-company-next]');
        const abort = new AbortController();
        let group = 'general';
        let index = 0;
        let timer = 0;
        let pointer;
        let pointerPaused = false;
        const slides = () => [...track.querySelectorAll('[data-swn-product-group]')].filter((slide) => !slide.hidden);
        const visible = () => innerWidth <= 560 ? 1 : innerWidth <= 820 ? 2 : 4;
        const maximum = () => Math.max(0, slides().length - visible());
        const update = () => {
            if (!root.isConnected) return;
            index = Math.max(0, Math.min(index, maximum()));
            root.style.setProperty('--visible', String(visible()));
            const cards = slides();
            const gap = parseFloat(getComputedStyle(track).columnGap) || 0;
            const step = (cards[0]?.getBoundingClientRect().width || 0) + gap;
            const offset = Math.min(index * step, Math.max(0, track.scrollWidth - viewport.clientWidth));
            track.style.transform = `translateX(-${offset}px)`;
            if (previous) previous.disabled = index === 0;
            if (next) next.disabled = index >= maximum();
        };
        const restart = () => {
            clearInterval(timer);
            if (root.dataset.swnAutoplay !== 'true' || maximum() === 0 || document.hidden || pointerPaused || root.contains(document.activeElement) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            timer = setInterval(() => { index = index >= maximum() ? 0 : index + 1; update(); }, 4500);
        };
        const select = (value) => {
            group = value;
            track.querySelectorAll('[data-swn-product-group]').forEach((slide) => { slide.hidden = slide.dataset.swnProductGroup !== group; });
            tabs.forEach((tab) => {
                const active = tab.dataset.swnProductTab === group;
                tab.classList.toggle('is-active', active);
                tab.setAttribute('aria-pressed', String(active));
            });
            index = 0;
            update();
            restart();
        };
        const move = (delta) => { index = Math.max(0, Math.min(index + delta, maximum())); update(); restart(); };
        tabs.forEach((tab) => tab.addEventListener('click', () => select(tab.dataset.swnProductTab), { signal: abort.signal }));
        root.addEventListener('click', (event) => {
            const control = event.target.closest('[data-prev],[data-next],[data-company-prev],[data-company-next]');
            if (!control) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            move(control.matches('[data-prev],[data-company-prev]') ? -1 : 1);
        }, { capture: true, signal: abort.signal });
        viewport.tabIndex = 0;
        viewport.addEventListener('keydown', (event) => {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
            event.preventDefault();
            move(event.key === 'ArrowLeft' ? -1 : 1);
        }, { signal: abort.signal });
        viewport.addEventListener('pointerdown', (event) => { pointer = [event.clientX, event.clientY]; }, { signal: abort.signal });
        viewport.addEventListener('pointerup', (event) => {
            if (!pointer) return;
            const [x, y] = pointer;
            const dx = event.clientX - x;
            if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(event.clientY - y)) move(dx < 0 ? 1 : -1);
            pointer = undefined;
        }, { signal: abort.signal });
        window.addEventListener('resize', update, { passive: true, signal: abort.signal });
        root.addEventListener('pointerenter', () => { pointerPaused = true; restart(); }, { signal: abort.signal });
        root.addEventListener('pointerleave', () => { pointerPaused = false; restart(); }, { signal: abort.signal });
        root.addEventListener('focusin', restart, { signal: abort.signal });
        root.addEventListener('focusout', () => queueMicrotask(restart), { signal: abort.signal });
        document.addEventListener('visibilitychange', restart, { signal: abort.signal });
        controllers.set(root, () => { clearInterval(timer); abort.abort(); });
        select(group);
    };
    const mountBrand = (root) => {
        if (controllers.has(root)) return;
        const slides = [...root.querySelectorAll('.hero-brand-slide')];
        const dots = [...root.querySelectorAll('[data-swn-brand-dot]')];
        if (!slides.length) return;
        const abort = new AbortController();
        let index = 0;
        let timer = 0;
        let hovered = false;
        const activate = (value) => {
            index = (value + slides.length) % slides.length;
            slides.forEach((slide, i) => { slide.classList.toggle('is-active', i === index); slide.setAttribute('aria-hidden', String(i !== index)); });
            dots.forEach((dot, i) => { dot.classList.toggle('is-active', i === index); dot.setAttribute('aria-pressed', String(i === index)); });
        };
        const restart = () => {
            clearInterval(timer);
            if (root.dataset.swnBrandAutoplay === '0' || document.hidden || hovered || root.contains(document.activeElement)
                || window.elementorFrontend?.isEditMode?.() || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            timer = setInterval(() => activate(index + 1), Math.max(3, Number(root.dataset.swnBrandDelay) || 4.5) * 1000);
        };
        dots.forEach((dot, i) => dot.addEventListener('click', () => { activate(i); restart(); }, { signal: abort.signal }));
        document.addEventListener('visibilitychange', restart, { signal: abort.signal });
        root.addEventListener('mouseenter', () => { hovered = true; restart(); }, { signal: abort.signal });
        root.addEventListener('mouseleave', () => { hovered = false; restart(); }, { signal: abort.signal });
        root.addEventListener('focusin', restart, { signal: abort.signal });
        root.addEventListener('focusout', () => queueMicrotask(restart), { signal: abort.signal });
        controllers.set(root, () => { clearInterval(timer); abort.abort(); });
        activate(0);
        restart();
    };
    const mountCatalogLabels = (marker) => {
        if (controllers.has(marker)) return;
        const widget = marker.closest('.elementor-widget-swc-v4-catalog');
        if (!widget) return;
        let labels;
        try { labels = JSON.parse(marker.dataset.swnCatalogLabels || '{}'); } catch { return; }
        const apply = () => {
            Object.entries(labels).forEach(([path, label]) => {
                if (typeof label !== 'string') return;
                widget.querySelectorAll(`.sw-api-view.product-index-page .section-heading h2 [data-swc-path="${CSS.escape(path)}"]`).forEach((heading) => {
                    if (heading.textContent !== label) heading.textContent = label;
                });
            });
        };
        const observer = new MutationObserver(apply);
        observer.observe(widget, { childList: true, subtree: true });
        controllers.set(marker, () => observer.disconnect());
        apply();
    };

    const circuits = new Map();
    const circuitSvg = 'http://www.w3.org/2000/svg';
    const circuitNode = (tag, className, label = '') => {
        const element = document.createElement(tag);
        element.className = className;
        element.textContent = label;
        return element;
    };

    function readCircuitLabel(encoded, fallback) {
        if (!encoded) return fallback;
        try { return decodeURIComponent(encoded); } catch { return fallback; }
    }

    function paintCircuit(stage, art, state) {
        const frame = art.getBoundingClientRect();
        if (!frame.width || !frame.height) return;
        const image = art.querySelector('.sw-market-hotspot-image img');
        if (image) {
            const width = Number(image.getAttribute('width')) || image.naturalWidth;
            const height = Number(image.getAttribute('height')) || image.naturalHeight;
            if (width > 0 && height > 0) art.style.setProperty('--sw-hotspot-art-ratio', String(width / height));
        }
        const markers = art.querySelectorAll('.sw-circuit-marker[data-open-card], .sw-market-hotspot-image a.e-hotspot[data-sw-callout]');
        const pins = [...markers].map(pin => {
            const trigger = pin.querySelector('.e-hotspot__button') ?? pin;
            const {left, top, width, height} = trigger.getBoundingClientRect();
            const point = [
                100 * (left + width / 2 - frame.left) / frame.width,
                100 * (top + height / 2 - frame.top) / frame.height,
            ].map(value => Number(value.toFixed(3)));
            const [x, y, elbowX, elbowY, side] = (pin.dataset.swCallout || '').trim().split(/\s+/);
            const route = [x, y, elbowX, elbowY].map(Number);
            const valid = [x, y, elbowX, elbowY].every(value => value !== undefined && value !== '')
                && route.every(value => Number.isFinite(value) && value >= 0 && value <= 100)
                && ['left', 'right', 'top', 'bottom'].includes(side);
            const number = trigger.textContent.trim();
            const full = readCircuitLabel(pin.dataset.swMarketLabel, pin.dataset.swLabel || pin.getAttribute('aria-label') || number);
            const short = readCircuitLabel(pin.dataset.swMarketShort, pin.dataset.swShort || full);
            const key = pin.dataset.openCard || pin.hash?.slice(1);
            return {key, number, full, short, route, side, valid, point};
        });
        if (!pins.length) return;
        const fingerprint = JSON.stringify(pins);
        if (state.fingerprint === fingerprint) return;
        state.fingerprint = fingerprint;
        const graphic = document.createElementNS(circuitSvg, 'svg');
        graphic.setAttribute('class', 'sw-circuit-leaders');
        graphic.setAttribute('viewBox', '0 0 100 100');
        graphic.setAttribute('preserveAspectRatio', 'none');
        graphic.setAttribute('aria-hidden', 'true');
        const overlay = circuitNode('div', 'sw-circuit-overlay');
        const key = circuitNode('nav', 'sw-circuit-key');
        key.setAttribute('aria-label', stage.dataset.swDiagramKey || 'Component key');
        const list = circuitNode('ul', '');
        key.append(list);
        for (const pin of pins) {
            if (pin.valid) {
                const [x, y, elbowX, elbowY] = pin.route;
                for (const className of ['sw-circuit-halo', 'sw-circuit-stroke']) {
                    const line = document.createElementNS(circuitSvg, 'polyline');
                    line.setAttribute('class', className);
                    line.setAttribute('vector-effect', 'non-scaling-stroke');
                    line.setAttribute('points', [[x, y], [elbowX, elbowY], pin.point].map(pair => pair.join(',')).join(' '));
                    graphic.append(line);
                }
                const label = circuitNode('button', 'sw-circuit-label sw-circuit-from-' + pin.side, pin.short);
                label.type = 'button';
                label.dataset.openCard = pin.key;
                label.setAttribute('aria-label', pin.number + '. ' + pin.full);
                label.style.setProperty('--sw-label-x', x + '%');
                label.style.setProperty('--sw-label-y', y + '%');
                overlay.append(label);
            }
            const item = circuitNode('li', '');
            const target = circuitNode('button', 'sw-circuit-key-link');
            const number = circuitNode('span', 'sw-circuit-key-number', pin.number);
            number.setAttribute('aria-hidden', 'true');
            target.type = 'button';
            target.dataset.openCard = pin.key;
            target.append(number, circuitNode('span', '', pin.full));
            item.append(target);
            list.append(item);
        }
        overlay.prepend(graphic);
        state.overlay?.remove();
        state.key?.remove();
        art.append(overlay);
        stage.append(key);
        Object.assign(state, {overlay, key});
    }

    function prepareCircuits(scope) {
        for (const [stage, state] of circuits) {
            if (!stage.isConnected || !stage.contains(state.art)) {
                state.resize.disconnect();
                circuits.delete(stage);
            }
        }
        const roots = scoped(scope, '.sw-circuit-diagram');
        const parent = scope.closest?.('.sw-circuit-diagram');
        if (parent && !roots.includes(parent)) roots.push(parent);
        for (const stage of roots) {
            const art = stage.querySelector('.sw-circuit-art');
            if (!art) continue;
            let state = circuits.get(stage);
            if (!state) {
                state = {art, resize: new ResizeObserver(() => paintCircuit(stage, art, state))};
                circuits.set(stage, state);
                state.resize.observe(art);
            }
            paintCircuit(stage, art, state);
        }
    }

    const scoped = (root, selector) => [
        ...(root.matches?.(selector) ? [root] : []),
        ...root.querySelectorAll(selector),
    ];
    // The saved Atomic anchor rails are recreated after the website's initial
    // navigation mount. Mirror the public scroll-selected state in the editor
    // canvas only; do not take over Elementor clicks or change public navigation.
    // Legacy Elementor containers do not always emit their saved css_id in
    // the editor. Restore only IDs from the live model, without changing it.
    const restoredEditorIds = new WeakMap();
    const syncEditorContainerIds = () => {
        if (!document.body.classList.contains('swn-native-editor-context')) return;
        const editor = window.parent?.elementor;
        if (!editor?.getContainer) return;
        document.querySelectorAll('.elementor-element-edit-mode[data-element_type="container"][data-id]').forEach(element => {
            try {
                const previous = restoredEditorIds.get(element);
                if (element.id && element.id !== previous) return;
                const id = editor.getContainer(element.dataset.id)?.settings?.get('css_id');
                if (typeof id !== 'string' || !id || /\s/.test(id)) {
                    if (previous && element.id === previous) element.removeAttribute('id');
                    restoredEditorIds.delete(element);
                    return;
                }
                const existing = document.getElementById(id);
                if (existing && existing !== element) return;
                if (element.id !== id) element.id = id;
                restoredEditorIds.set(element, id);
            } catch (_) { /* Not all containers are attached during the first mount. */ }
        });
    };


    // Preserve normal editor selection: mirror the disabled appearance of
    // scroll controls without disabling Elementor's editable elements.
    const syncEditorScrollControls = () => {
        const pairs = [
            ['#location-category-filters', '[data-location-prev]', '[data-location-next]', 1],
            ['[data-support-location-grid]', '[data-support-location-prev]', '[data-support-location-next]', 2],
        ];
        for (const [trackSelector, previousSelector, nextSelector, tolerance] of pairs) {
            const track = document.querySelector(trackSelector);
            const previous = document.querySelector(previousSelector);
            const next = document.querySelector(nextSelector);
            if (!track || !previous || !next) continue;
            previous.toggleAttribute('data-swn-editor-disabled', track.scrollLeft <= tolerance);
            next.toggleAttribute('data-swn-editor-disabled', track.scrollLeft >= track.scrollWidth - track.clientWidth - tolerance);
        }
    };


    const syncEditorAnchors = () => {
        if (!document.body.classList.contains('swn-native-editor-context')) return;
        syncEditorContainerIds();
        syncEditorScrollControls();
        for (const nav of document.querySelectorAll('.anchor-nav')) {
            if (!nav.closest('[data-sw-native]') || nav.closest('[data-swc-ew], .sw-api-island, .sw-forms-island, .sw-series-layout')) continue;
            const track = nav.querySelector('.anchor-nav-track');
            if (!track) continue;
            const entries = [...track.querySelectorAll('a[href^="#"]')].flatMap(link => {
                let target;
                try { target = document.getElementById(decodeURIComponent(link.hash.slice(1))); } catch { return []; }
                return target?.getClientRects().length && link.getClientRects().length ? [{link, target}] : [];
            });
            if (!entries.length) continue;
            const line = (document.querySelector('.site-header')?.getBoundingClientRect().height || 0) + nav.getBoundingClientRect().height + 32;
            let active = entries[0].link;
            for (const {link, target} of entries) if (target.getBoundingClientRect().top <= line) active = link;
            for (const {link} of entries) {
                link.classList.toggle('is-active', link === active);
                if (link === active) link.setAttribute('aria-current', 'location');
                else link.removeAttribute('aria-current');
            }
        }
    };

    const syncEditorSeriesMedia = () => {
        if (!document.body.classList.contains('swn-native-editor-context')) return;
        // The engineering media is already selected from the real API by the
        // existing renderer. In the editor iframe, lazy off-screen images
        // otherwise reserve zero height until the user scrolls to each panel.
        for (const image of document.querySelectorAll('.swn-catalog-presentation[data-series-bound="true"] .a4k-series-drawing img[loading="lazy"]')) {
            if (image.getAttribute('src')) image.loading = 'eager';
        }
        for (const media of document.querySelectorAll('.swn-catalog-presentation[data-series-bound="true"] .a4k-product-media[hidden]')) {
            const image = media.querySelector('.a4k-media-panel img[data-swn-image-field="product-image"]');
            // The API controller may bind while React is still creating the
            // Atomic image. Only recover a real, successfully decoded image.
            if (image?.complete && image.naturalWidth > 0) media.hidden = false;
        }
    };


    // The public site calculates section identities from the route and heading.
    // Expose the same identity to editor-only CSS without changing the saved
    // section ID, navigation targets, or the Elementor model.
    const syncEditorSectionAliases = () => {
        if (!document.body.classList.contains('swn-native-editor-context') || !window.SuperworldWebsite?.path) return;
        const slugify = value => value.toLowerCase().replace(/&/g, ' and ').replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
        const route = window.SuperworldWebsite.path.split('/').filter(Boolean).join('_') || 'home';
        const used = new Set();
        const sections = [...document.querySelectorAll('section')].filter(section => !section.closest('[data-swc-ew], .sw-api-island, .sw-forms-island, .sw-series-layout'));
        sections.forEach((section, index) => {
            if (section.hasAttribute('data-section-id-preserve') && section.id) {
                used.add(section.id);
                section.removeAttribute('data-swn-section-alias');
                return;
            }
            const heading = section.querySelector('h1, h2, h3');
            const fallback = section.id || [...section.classList].filter(name => !['section', 'section-sm', 'section-rule'].includes(name) && !/^elementor|^e-(?:con|atomic|div|default)/.test(name)).join('_') || 'section_' + (index + 1);
            const name = slugify(heading?.textContent.trim() || fallback) || 'section_' + (index + 1);
            const base = 'superworld_electronics_' + slugify(route) + '_' + name;
            let id = base, suffix = 2;
            while (used.has(id)) id = base + '_' + suffix++;
            used.add(id);
            if (section.getAttribute('data-swn-section-alias') !== id) section.setAttribute('data-swn-section-alias', id);
        });
    };


    const syncEditorPagination = () => {
        if (!document.body.classList.contains('swn-native-editor-context')) return;
        for (const numbers of document.querySelectorAll('.swn-page-numbers[data-swn-pagination-preview]')) {
            const nav = numbers.closest('.swn-loop.e-pagination-base');
            const layoutId = numbers.dataset.swnPaginationLayout;
            if (!nav || !layoutId?.startsWith('e-collection-loop-layout-')) continue;
            const layout = nav.closest('[data-element_type="e-collection-loop"]')?.querySelector('[data-id="' + CSS.escape(layoutId.slice('e-collection-loop-layout-'.length)) + '"]');
            if (layout && !layout.id) layout.id = layoutId;
            for (const [type, selector] of [['prev', '.e-pagination-prev-base'], ['next', '.e-pagination-next-base']]) {
                const button = nav.querySelector(selector);
                if (!button) continue;
                button.setAttribute('data-e-pagination', type);
                button.setAttribute('aria-controls', layout?.id || layoutId);
                button.setAttribute('aria-disabled', type === 'prev' ? 'true' : 'false');
                if (type === 'prev') button.setAttribute('tabindex', '-1');
                else button.removeAttribute('tabindex');
            }
        }
    };


    const initialize = (root = document) => {
        syncEditorPagination();
        syncEditorSectionAliases();
        syncEditorSeriesMedia();
        syncEditorAnchors();
        prepareCircuits(root);
        controllers.forEach((dispose, element) => { if (!element.isConnected) { dispose(); controllers.delete(element); } });
        scoped(root, '[data-swn-product-carousel]').forEach(mountProducts);
        scoped(root, '[data-swn-brand-slider]').forEach(mountBrand);
        scoped(root, '[data-swn-catalog-labels]').forEach(mountCatalogLabels);
        scoped(root, '[data-swn-collection-carousel]').forEach(mountCollection);
        scoped(root, '.elementor-widget-loop-carousel.swn-peek-layout-yes').forEach(mountLoopSizing);
        if (document.body.classList.contains('swn-native-review')) {
            scoped(root, 'form[method="get"]').forEach((form) => {
                if (form.querySelector('[name="swn_native_review"]')) return;
                const input = document.createElement('input');
                input.type = 'hidden'; input.name = 'swn_native_review'; input.value = '1'; form.append(input);
            });
        }
        scoped(root, 'form[data-swn-news-group]').forEach((form) => {
            // Core preserves unrelated query parameters. Native loop page keys
            // belong to this filter workflow and must reset with its criteria.
            form.querySelectorAll('input[type="hidden"][name^="e-page-"]').forEach((input) => { input.disabled = true; });
        });
        const state = document.querySelector('[data-swn-news-group]');
        if (state) {
            const group = state.dataset.swnNewsGroup || 'latest';
            root.querySelectorAll('[data-sw-native] .anchor-nav a[href], .anchor-nav[data-sw-native] a[href]').forEach((link) => {
                const destination = new URL(link.href, location.href);
                if (!/\/news\/?$/.test(destination.pathname)) return;
                const active = (destination.searchParams.get('category') || 'latest') === group;
                link.classList.toggle('is-active', active);
                if (active) link.setAttribute('aria-current', 'page');
                else link.removeAttribute('aria-current');
            });
        }
        scoped(root, '[data-swn-url-field="product-pdf"]').forEach((link) => {
            if (link.getAttribute('href')) {
                link.removeAttribute('aria-disabled');
                link.removeAttribute('tabindex');
            } else {
                link.setAttribute('aria-disabled', 'true');
                link.setAttribute('tabindex', '-1');
            }
        });
        scoped(root, '[data-swn-text-field="event-status"]').forEach((status) => {
            status.classList.remove('event-status-upcoming', 'event-status-past', 'event-status-cancelled', 'event-status-postponed');
            const value = status.textContent.trim().toLowerCase();
            if (['upcoming', 'past', 'cancelled', 'postponed'].includes(value)) status.classList.add(`event-status-${value}`);
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => initialize(), { once: true });
    else initialize();
    window.addEventListener('pageshow', () => initialize());
    document.addEventListener('superworld:form-submitted', (event) => {
        if (!document.body.classList.contains('swn-native-review') || !event.target?.closest?.('[data-sw-form-component]')) return;
        const reference = event.detail?.reference;
        const baseUrl = window.SuperworldWebsite?.baseUrl;
        if (typeof reference !== 'string' || !reference || reference.length > 128 || !baseUrl) return;
        let base;
        try { base = new URL(baseUrl, location.href); } catch { return; }
        if (base.origin !== location.origin || base.username || base.password) return;
        const destination = new URL(`${base.pathname.replace(/\/$/, '')}/thank-you/`, base.origin);
        destination.searchParams.set('reference', reference);
        destination.searchParams.set('swn_native_review', '1');
        // The existing editorial listener performs this same navigation. In
        // authenticated draft review its destination must retain the draft.
        event.stopImmediatePropagation();
        location.assign(destination.href);
    }, true);
    document.addEventListener('click', (event) => {
        if (!document.body.classList.contains('swn-native-review')) return;
        const link = event.target.closest('a[href]');
        if (!link || link.hasAttribute('download') || link.getAttribute('href')?.startsWith('#')) return;
        const url = new URL(link.href, location.href);
        const base = new URL(window.SuperworldWebsite?.baseUrl || location.origin, location.href);
        if (url.origin !== location.origin || !url.pathname.startsWith(base.pathname) || /\/(?:wp-admin|wp-content|wp-json)\//.test(url.pathname) || /\.pdf$/i.test(url.pathname)) return;
        url.searchParams.set('swn_native_review', '1');
        link.href = url.href;
    }, true);
    let hookedFrontend;
    let editorObserver;
    let editorFrame = 0;
    const connectToEditor = () => {
        const frontend = window.elementorFrontend;
        if (!frontend?.hooks) return;
        if (hookedFrontend !== frontend) {
            hookedFrontend = frontend;
            frontend.hooks.addAction('frontend/element_ready/global', (scope) => initialize(scope?.[0] || document));
        }
        if (!editorObserver && (document.body.classList.contains('swn-native-document-view')
            || document.body.classList.contains('swn-native-editor-context')
            || document.querySelector('.swn-document.home-page[data-sw-native="1"]')) && frontend.isEditMode?.()) {
            // Atomic editor elements arrive after DOMContentLoaded and are not
            // all legacy element_ready scopes. Mount their saved native roots
            // after insertion, and dispose controllers for replaced roots.
            editorObserver = new MutationObserver(() => {
                if (editorFrame) return;
                editorFrame = requestAnimationFrame(() => { editorFrame = 0; initialize(); });
            });
            editorObserver.observe(document.body, { childList: true, subtree: true });
            let anchorFrame = 0;
            const scheduleAnchors = () => {
                if (!anchorFrame) anchorFrame = requestAnimationFrame(() => { anchorFrame = 0; syncEditorAnchors(); });
            };
            window.addEventListener('scroll', scheduleAnchors, { passive: true, capture: true });
            window.addEventListener('resize', scheduleAnchors);
            initialize();
        }
    };
    document.addEventListener("load", syncEditorSeriesMedia, true);
    connectToEditor();
    window.addEventListener('elementor/frontend/init', connectToEditor);
    window.jQuery?.(window).on('elementor/frontend/init.swnNative', connectToEditor);
})();
