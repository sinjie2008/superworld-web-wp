(() => {
    const wiredTabs = new WeakMap();
    const wiredRecommendations = new WeakSet();
    const wiredBundles = new WeakMap();
    const treeRequests = new Map();
    const revisions = new WeakMap();
    const summaryRequests = new Map();
    const circuitHeaders = new Map();
    const svgNamespace = 'http://www.w3.org/2000/svg';

    function requestJson(url) {
        return fetch(url, { credentials: 'same-origin', signal: AbortSignal.timeout(15000) }).then(response => {
            if (!response.ok || !['upstream','snapshot'].includes(response.headers.get('X-Superworld-Catalog-Source'))) {
                throw new Error('Live catalog request failed');
            }
            return response.json().then(data => {
                revisions.set(data, response.headers.get('X-Superworld-Catalog-Revision'));
                return data;
            });
        });
    }

    function getSeries(url) {
        if (!treeRequests.has(url)) {
            const pending = requestJson(url).then(tree => {
                const series = new Map();
                revisions.set(series, revisions.get(tree));
                const visit = (nodes, root, parent) => nodes.forEach(node => {
                    const scope = root ?? node.id;
                    if (node.type === 'series' && node.partCount > 0) series.set(node.path, {...node, root: scope, parentName: parent});
                    if (Array.isArray(node.children)) visit(node.children, scope, node.name);
                });
                visit(tree);
                return series;
            }).catch(error => {
                treeRequests.delete(url);
                throw error;
            });
            treeRequests.set(url, pending);
        }
        return treeRequests.get(url);
    }

    function node(tag, text) {
        const element = document.createElement(tag);
        element.textContent = text;
        return element;
    }

    function seriesSummary(root, path) {
        const url = new URL(root.dataset.summary, location.href);
        url.searchParams.set('path', path);
        const key = url.href;
        if (!summaryRequests.has(key)) {
            summaryRequests.set(key, requestJson(url).catch(error => {
                summaryRequests.delete(key);
                throw error;
            }));
        }
        return summaryRequests.get(key).then(async summary => {
            const catalog = await getSeries(root.dataset.tree);
            if (revisions.get(catalog) !== revisions.get(summary)) {
                treeRequests.clear();
                summaryRequests.clear();
                wiredRecommendations.delete(root);
                await renderRecommendations(root);
                throw new Error('Catalogue source changed. Recommendations refreshed.');
            }
            return summary;
        });
    }

    function fillDetails(series, path, root, host, catalog) {
        const download = document.createElement('a');
        const loading = node('p', 'Loading series details\u2026');
        loading.className = 'swn-loading-region';
        loading.setAttribute('role', 'status');
        loading.setAttribute('aria-busy', 'true');
        host.replaceChildren(loading);
        return seriesSummary(root, path).then(result => {
            const detail = document.createDocumentFragment();
            for (const row of result.specificationSummary ?? []) {
                if (row.status === 'available' && row.display) {
                    detail.append(node('p', row.label + ': ' + row.display));
                }
            }
            if (result.media?.series_product_spec) {
                download.href = result.media.series_product_spec;
                download.textContent = root.dataset.labelDatasheet || 'Download datasheet';
                detail.append(download);
            }
            const compatible = window.SuperworldExactCatalogLink(root.dataset.searchUrl, [series], [...catalog.values()]);
            if (compatible) {
                const link = node('a', root.dataset.labelSpec || 'View series in Specification Search');
                link.href = compatible;
                detail.append(link);
            }
            host.replaceChildren(detail);
        }).catch(() => {
            host.replaceChildren(node('p', 'Series details are temporarily unavailable.'));
            throw new Error('Series details not loaded');
        });
    }

    function showManagedSeriesImage(host, root, result) {
        const unavailable = () => {
            host.classList.remove('has-catalog-photo');
            host.textContent = 'Product image unavailable';
        };
        const source = result?.media?.series_product_image;
        if (typeof source !== 'string' || !source || !root.dataset.uploadBase) return unavailable();
        const imageUrl = new URL(source, location.href);
        if (!['http:', 'https:'].includes(imageUrl.protocol) || imageUrl.username || imageUrl.password) {
            return unavailable();
        }
        if (host.firstElementChild?.src === imageUrl.href) return;
        const image = document.createElement('img');
        image.alt = result.series?.name ? result.series.name + ' product photo' : 'Catalog product photo';
        image.loading = 'lazy';
        image.addEventListener('error', () => { if (host.firstElementChild === image) unavailable(); }, {once: true});
        image.src = imageUrl.href;
        host.classList.add('has-catalog-photo');
        host.replaceChildren(image);
    }

    function renderSeriesChips(root, host, catalog, paths) {
        const image = root.querySelector('.sw-market-series-image');
        const category = root.querySelector('.sw-market-series-category');
        const detail = document.createElement('div');
        detail.id = root.dataset.detailId;
        detail.className = 'sw-market-chip-detail';
        detail.setAttribute('aria-live', 'polite');
        detail.hidden = true;
        root.append(detail);
        const categories = [...new Set(paths.map(path => catalog.get(path).parentName).filter(Boolean))];
        category.hidden = categories.length === 0;
        category.textContent = categories.join(' / ');
        let pinned = '';
        let shown = '';
        let version = 0;
        const buttons = new Map();

        function show(path) {
            for (const [key, button] of buttons) {
                button.setAttribute('aria-expanded', String(key === path));
                button.setAttribute('aria-pressed', String(key === pinned));
            }
            if (shown === path && version) return;
            shown = path;
            const active = ++version;
            detail.hidden = !path;
            if (path) detail.textContent = 'Loading dimensions…';
            const current = path || paths[0];
            if (!current) return;
            void seriesSummary(root, current).then(result => {
                if (active !== version || !root.isConnected) return;
                showManagedSeriesImage(image, root, result);
                if (!path) return;
                const content = [node('strong', 'Dimensions Range : LWH(mm)'), node('span', result.dimensions?.display || 'Catalog dimensions unavailable')];
                const actions = document.createElement('div');
                const compatible = window.SuperworldExactCatalogLink(root.dataset.searchUrl, [catalog.get(path)], [...catalog.values()]);
                if (compatible) {
                    const search = node('a', root.dataset.labelSpec || 'Search compatible products');
                    search.href = compatible;
                    actions.append(search);
                }
                if (result.media?.series_product_spec) {
                    const pdf = node('a', root.dataset.labelDatasheet || 'Series datasheet');
                    pdf.href = result.media.series_product_spec;
                    actions.append(pdf);
                }
                if (actions.childElementCount) content.push(actions);
                detail.replaceChildren(...content);
            }).catch(() => {
                if (active !== version) return;
                showManagedSeriesImage(image, root, null);
                if (path) detail.textContent = 'Catalog dimensions unavailable';
                shown = null;
            });
        }

        for (const path of paths) {
            const button = node('button', catalog.get(path).name);
            button.type = 'button';
            button.className = 'sw-market-series-chip';
            button.dataset.seriesPath = path;
            button.setAttribute('aria-controls', detail.id);
            button.addEventListener('pointerenter', event => { if (event.pointerType === 'mouse') show(path); });
            button.addEventListener('pointerleave', event => { if (event.pointerType === 'mouse') show(pinned); });
            button.addEventListener('focus', () => show(path));
            button.addEventListener('blur', () => show(pinned));
            button.addEventListener('click', () => {
                pinned = pinned === path ? '' : path;
                button.setAttribute('aria-pressed', String(pinned === path));
                show(pinned);
            });
            buttons.set(path, button);
        }
        host.replaceChildren(...buttons.values());
        show('');
    }

    async function renderRecommendations(root) {
        const host = root.querySelector('.sw-market-series');
        if (!host || wiredRecommendations.has(root)) return;
        wiredRecommendations.add(root);
        try {
            const catalog = await getSeries(root.dataset.tree);
            const choices = JSON.parse(root.dataset.paths).filter(path => catalog.has(path));
            if (root.classList.contains('sw-market-recommendation--chips')) {
                renderSeriesChips(root, host, catalog, choices);
                return;
            }
            host.replaceChildren(...choices.map(path => {
                const series = catalog.get(path);
                const details = document.createElement('details');
                const body = document.createElement('div');
                let loaded = false;
                let pending = false;
                details.append(node('summary', series.name), body);
                details.addEventListener('toggle', async () => {
                    if (!details.open || loaded || pending) return;
                    pending = true;
                    try {
                        await fillDetails(series, path, root, body, catalog);
                        loaded = true;
                    } catch {
                        loaded = false;
                    } finally {
                        pending = false;
                    }
                });
                return details;
            }));
        } catch {
            wiredRecommendations.delete(root);
            host.replaceChildren(node('p', 'Catalog recommendations are temporarily unavailable.'));
        }
    }

    function resolveBundle(button) {
        const item = button.closest('.e-n-accordion-item') ?? document.getElementById(button.dataset.circuitId || '');
        const layers = [...item?.querySelectorAll('.sw-market-recommendation') ?? []];
        if (!layers.length) return;
        const paths = [...new Set(layers.flatMap(layer => JSON.parse(layer.dataset.paths || '[]')))];
        const key = JSON.stringify(paths);
        if (wiredBundles.get(button) === key) return;
        wiredBundles.set(button, key);
        button.removeAttribute('href');
        button.setAttribute('aria-disabled', 'true');
        button.title = 'Loading matching series';
        const host = layers[0];
        void getSeries(host.dataset.tree).then(catalog => {
            const series = paths.map(path => catalog.get(path));
            if (!button.isConnected || wiredBundles.get(button) !== key) return;
            const compatible = series.every(Boolean)
                && window.SuperworldExactCatalogLink(host.dataset.searchUrl, series, [...catalog.values()]);
            if (compatible) {
                button.href = compatible;
                button.removeAttribute('aria-disabled');
                button.title = 'Open the matching series in Specification Search';
                return;
            }
            button.title = 'Matching series unavailable';
        }).catch(() => {
            if (wiredBundles.get(button) === key) wiredBundles.delete(button);
            button.title = 'Matching series temporarily unavailable';
        });
    }

    function mountCircuitHeaders(scope = document) {
        for (const [accordion, observer] of circuitHeaders) {
            if (!accordion.isConnected) {
                observer.disconnect();
                circuitHeaders.delete(accordion);
            }
        }
        const roots = scope.querySelectorAll('.sw-market-circuit-accordion .e-n-accordion');
        for (const accordion of roots) {
            if (circuitHeaders.has(accordion)) continue;
            const rows = [];
            const details = [...accordion.querySelectorAll(':scope > details.e-n-accordion-item')];
            for (const [index, card] of details.entries()) {
                const summary = card.querySelector(':scope > summary');
                const title = summary?.querySelector('.e-n-accordion-item-title-header');
                const source = card.querySelector('.sw-market-circuit-illustration img');
                const synopsis = card.querySelector('.sw-market-circuit-synopsis p');
                const actionSource = card.querySelector('.sw-market-bundle .elementor-button, .sw-market-support-action .elementor-button');
                if (!title || !source?.getAttribute('src') || !synopsis || !actionSource) continue;

                const number = node('span', String(index + 1).padStart(2, '0'));
                number.className = 'sw-market-card-number';
                number.setAttribute('aria-hidden', 'true');
                const thumbnail = document.createElement('span');
                thumbnail.className = 'sw-market-card-thumbnail';
                thumbnail.setAttribute('aria-hidden', 'true');
                const image = document.createElement('img');
                image.alt = '';
                image.loading = 'lazy';
                image.src = source.getAttribute('src');
                if (source.getAttribute('srcset')) {
                    image.srcset = source.getAttribute('srcset');
                    image.sizes = '(max-width: 760px) 72px, 86px';
                }
                thumbnail.append(image);
                const description = node('span', synopsis.textContent.trim());
                description.className = 'sw-market-card-summary';
                title.prepend(number, thumbnail);
                title.append(description);

                const action = node('a', actionSource.textContent.trim());
                action.className = 'sw-market-card-action';
                if (actionSource.closest('.sw-market-bundle')) {
                    action.dataset.circuitId = card.id;
                    resolveBundle(action);
                } else if (actionSource.getAttribute('href')) {
                    action.href = actionSource.href;
                }
                if (window.elementorFrontend?.isEditMode?.()) action.tabIndex = -1;
                card.after(action);
                card.classList.add('sw-market-card-enhanced');
                rows.push({summary, action});
            }
            if (!rows.length) continue;
            const reposition = () => {
                const top = accordion.getBoundingClientRect().top;
                const compact = window.matchMedia('(max-width: 760px)').matches;
                for (const {summary, action} of rows) {
                    const rect = summary.getBoundingClientRect();
                    const center = compact ? rect.bottom - 38 : rect.top + rect.height / 2;
                    action.style.top = (center - top) + 'px';
                }
            };
            const observer = new ResizeObserver(reposition);
            circuitHeaders.set(accordion, observer);
            observer.observe(accordion);
            rows.forEach(({summary}) => observer.observe(summary));
            reposition();
        }
    }

    function openVisibleRecommendations(scope = document) {
        scope.querySelectorAll('.sw-market-bundle a').forEach(resolveBundle);
        scope.querySelectorAll('.sw-market-recommendation').forEach(root => {
            if (!wiredRecommendations.has(root) && root.getClientRects().length) renderRecommendations(root);
        });
    }

    function drawVisibleLeaders(scope = document) {
        scope.querySelectorAll('.sw-market-hotspot-image').forEach(root => {
            const pins = [...root.querySelectorAll('.e-hotspot[data-sw-leader-x][data-sw-leader-y]')];
            if (!pins.length) return;
            const image = root.querySelector('img');
            const bounds = image?.getBoundingClientRect();
            if (!bounds?.width || !bounds.height) return;

            const lines = pins.flatMap(pin => {
                const x = Number(pin.dataset.swLeaderX);
                const y = Number(pin.dataset.swLeaderY);
                const marker = pin.querySelector('.e-hotspot__button')?.getBoundingClientRect();
                if (![x, y].every(value => Number.isFinite(value) && value >= 0 && value <= 100) || !marker?.width) return [];

                const line = document.createElementNS(svgNamespace, 'line');
                line.setAttribute('x1', String(x));
                line.setAttribute('y1', String(y));
                line.setAttribute('x2', String((marker.left + marker.width / 2 - bounds.left) / bounds.width * 100));
                line.setAttribute('y2', String((marker.top + marker.height / 2 - bounds.top) / bounds.height * 100));
                line.setAttribute('vector-effect', 'non-scaling-stroke');
                return [line];
            });
            let overlay = root.querySelector('.sw-market-hotspot-leaders');
            if (!overlay) {
                overlay = document.createElementNS(svgNamespace, 'svg');
                overlay.setAttribute('class', 'sw-market-hotspot-leaders');
                overlay.setAttribute('viewBox', '0 0 100 100');
                overlay.setAttribute('preserveAspectRatio', 'none');
                overlay.setAttribute('aria-hidden', 'true');
                image.parentElement.append(overlay);
            }
            overlay.replaceChildren(...lines);
        });
    }

    function wireTabs(widget, refresh) {
        const buttons = [...widget.querySelectorAll('button.e-n-tab-title[id^="market-tab-"]')];
        if (!buttons.length) return;
        if (wiredTabs.has(widget)) {
            if (refresh) wiredTabs.get(widget)();
            return;
        }
        const slug = button => button.id.slice('market-tab-'.length);
        let restoring = false;
        const restore = () => {
            const url = new URL(location.href);
            const chosen = buttons.find(button => slug(button) === url.searchParams.get('system')) ?? buttons[0];
            if (url.searchParams.get('system') !== slug(chosen)) {
                url.searchParams.set('system', slug(chosen));
                history.replaceState(history.state, '', url);
            }
            if (chosen.getAttribute('aria-selected') !== 'true') {
                restoring = true;
                chosen.click();
                restoring = false;
            }
            requestAnimationFrame(() => drawVisibleLeaders(widget));
        };
        wiredTabs.set(widget, restore);
        requestAnimationFrame(restore);
        widget.addEventListener('click', event => {
            const button = event.target.closest('button.e-n-tab-title[id^="market-tab-"]');
            if (!button || !buttons.includes(button) || restoring) return;
            const url = new URL(location.href);
            if (url.searchParams.get('system') !== slug(button)) {
                url.searchParams.set('system', slug(button));
                history.pushState(history.state, '', url);
            }
            requestAnimationFrame(() => {
                openVisibleRecommendations(widget);
                drawVisibleLeaders(widget);
            });
        });
    }

    function activateCircuit(event) {
        const link = event.target instanceof Element
            ? event.target.closest('a[href^="#"], button[data-open-card]')
            : null;
        if (!link?.closest('.sw-market-systems')) return;
        const group = link.closest('.sw-market-expand, .sw-market-collapse');
        if (group) {
            event.preventDefault();
            const open = group.classList.contains('sw-market-expand');
            group.closest('.sw-market-system')?.querySelectorAll('details.e-n-accordion-item').forEach(item => {
                if (item.open !== open) item.querySelector(':scope > summary')?.click();
            });
            return;
        }
        const fragment = link.dataset.openCard || link.hash?.slice(1);
        const target = fragment ? document.getElementById(fragment) : null;
        const accordion = target?.closest('details.e-n-accordion-item');
        if (!accordion) return;
        event.preventDefault();
        const control = accordion.querySelector(':scope > summary');
        if (!accordion.open) control?.click();
        control?.focus({ preventScroll: true });
        accordion.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    function initialize(refresh = false) {
        if (!window.elementorFrontend?.isEditMode?.()) {
            document.querySelectorAll('.sw-market-systems').forEach(widget => wireTabs(widget, refresh === true));
        }
        openVisibleRecommendations();
        mountCircuitHeaders();
        drawVisibleLeaders();
    }

    window.addEventListener('popstate', () => {
        document.querySelectorAll('.sw-market-systems').forEach(widget => wiredTabs.get(widget)?.());
    });
    document.addEventListener('click', activateCircuit);
    document.addEventListener('load', event => {
        const stage = event.target instanceof HTMLImageElement ? event.target.closest('.sw-market-hotspot-image') : null;
        if (stage?.parentElement) drawVisibleLeaders(stage.parentElement);
    }, true);
    let leaderFrame = 0;
    window.addEventListener('resize', () => {
        if (leaderFrame) cancelAnimationFrame(leaderFrame);
        leaderFrame = requestAnimationFrame(() => {
            leaderFrame = 0;
            drawVisibleLeaders();
        });
    });
    document.addEventListener('toggle', event => {
        if (event.target.open && event.target.closest('.sw-market-systems')) {
            openVisibleRecommendations(event.target);
        }
    }, true);
    if (window.jQuery) {
        window.jQuery(window).on('elementor/frontend/init', () => {
            window.elementorFrontend.hooks.addAction('frontend/element_ready/nested-tabs.default', initialize);
            window.elementorFrontend.hooks.addAction('frontend/element_ready/nested-accordion.default', initialize);
            window.elementorFrontend.hooks.addAction('frontend/element_ready/swn-market-recommendations.default', initialize);
        });
    }
    const ready = () => requestAnimationFrame(() => initialize(true));
    if (document.readyState === 'complete') ready();
    else window.addEventListener('load', ready, { once: true });
})();
