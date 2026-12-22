(() => {
    const config = window.SuperworldApplicationCatalog;
    if (!config) return;

    const requests = new Map();
    const revisions = new WeakMap();
    const mounts = new Map();
    const active = new WeakMap();

    function liveJson(url) {
        const key = url.toString();
        const cached = requests.get(key);
        if (cached && cached.expires > Date.now()) return cached.pending;
        const entry = {expires: Infinity};
        entry.pending = fetch(url, {credentials: 'same-origin', signal: AbortSignal.timeout(15000)})
            .then(response => {
                if (!response.ok || !['upstream','snapshot'].includes(response.headers.get('X-Superworld-Catalog-Source'))) {
                    throw new Error('Live catalog unavailable');
                }
                entry.expires = Date.now() + 300000;
                return response.json().then(data => {
                    revisions.set(data, response.headers.get('X-Superworld-Catalog-Revision'));
                    return data;
                });
            }).catch(error => {
                if (requests.get(key) === entry) requests.delete(key);
                throw error;
            });
        requests.set(key, entry);
        return entry.pending;
    }

    function flatten(tree) {
        const series = [];
        function append(nodes, rootId) {
            for (const node of nodes) {
                const root = rootId ?? node.id;
                if (node.type === 'series') {
                    if (node.partCount > 0) series.push({...node, root});
                } else {
                    append(node.children ?? [], root);
                }
            }
        }
        append(tree, null);
        return series;
    }

    function matches(rule, node) {
        if (!rule || node.path.slice(0, node.path.lastIndexOf('/')) !== rule.category) return false;
        if (rule.exact) return rule.exact.includes(node.path);
        if (!rule.prefix || !node.name.startsWith(rule.prefix)) return false;
        return !rule.numbered || /^\d/.test(node.name.slice(rule.prefix.length));
    }


    async function summaries(category, revision) {
        const output = [];
        for (let page = 1; page <= 12; page++) {
            const url = new URL(config.summaries);
            url.searchParams.set('path', category);
            url.searchParams.set('page', page);
            url.searchParams.set('per_page', 100);
            const result = await liveJson(url);
            if (revision && revisions.get(result) !== revision) {
                throw Object.assign(new Error('Catalogue source changed'), { changedSource: true });
            }
            output.push(...result.groups.flatMap(group => group.series));
            if (page >= result.pagination.last_page) return new Map(output.map(row => [row.series.path, row]));
        }
        throw new Error('Catalog summary exceeds the request bound');
    }

    function dimensionRange(rows) {
        const low = [], high = [];
        for (const axis of ['length', 'width', 'height']) {
            const ranges = rows.map(row => row?.dimensions?.[axis]).filter(item =>
                item?.unit === 'mm' && item.status === 'available'
                && Number.isFinite(item.min) && item.min > 0 && Number.isFinite(item.max) && item.max >= item.min);
            if (!ranges.length) return null;
            low.push(Math.min(...ranges.map(item => item.min)));
            high.push(Math.max(...ranges.map(item => item.max)));
        }
        return low.every((value, index) => value === high[index])
            ? low.join(' × ') : low.join(' × ') + ' ~ ' + high.join(' × ');
    }

    function setPhoto(row, selected, eager = false) {
        const previous = row.querySelector('.sw-application-photo');
        const host = previous ?? row.querySelector('[data-market-series-image],.component-image,.component-image-placeholder');
        if (!host) return;
        const shell = document.createElement('div');
        shell.className = 'sw-application-photo component-image-placeholder';
        shell.textContent = 'Product image unavailable';
        for (const item of selected.slice(0, 3)) {
            const imageUrl = item?.media?.series_product_image;
            if (!imageUrl) continue;
            const source = new URL(imageUrl, location.href);
            if (!['http:', 'https:'].includes(source.protocol) || source.username || source.password) continue;
            const image = document.createElement('img');
            image.className = 'component-image';
            image.alt = item.series.name + ' product photo';
            image.loading = eager ? 'eager' : 'lazy';
            image.addEventListener('error', () => { shell.textContent = 'Product image unavailable'; }, {once: true});
            image.src = source.href;
            shell.replaceChildren(image);
            break;
        }
        host.replaceWith(shell);
    }

    function decorateDetail(detail, label, link, action = 'Search compatible products') {
        const heading = document.createElement('strong');
        heading.textContent = 'Dimensions Range : LWH(mm)';
        const range = document.createElement('span');
        range.dataset.dimensionRange = '';
        range.textContent = label;
        detail.setAttribute('aria-label', 'Series dimensions');
        detail.replaceChildren(heading, range);
        if (link) {
            const search = document.createElement('a');
            search.href = link;
            search.textContent = action;
            detail.append(search);
        }
        return range;
    }

    function mount(root) {
        const input = root.dataset.swApplicationRules;
        const existing = mounts.get(root);
        if (existing?.input === input) return;
        existing?.dispose();
        const rules = new Map(Object.entries(JSON.parse(input || '{}')));
        const properties = new Map();
        const controller = new AbortController();
        const mounted = {input, dispose: () => { controller.abort(); observer.disconnect(); }};
        mounts.set(root, mounted);
        let treeRequest, revision;
        const catalog = () => treeRequest ??= liveJson(config.tree).then(tree => {
            revision = revisions.get(tree);
            return flatten(tree);
        }).catch(error => {
            treeRequest = null;
            throw error;
        });
        const panelRules = label => rules.get(label);
        const select = async label => {
            const rule = panelRules(label);
            if (!rule || rule.support) return [];
            return (await catalog()).filter(node => matches(rule, node));
        };
        const rowsFor = async (label, selection) => {
            const rule = panelRules(label);
            if (!rule || rule.support || !selection.length) return [];
            if (!properties.has(rule.category)) {
                properties.set(rule.category, summaries(rule.category, revision).catch(error => {
                    if (error.changedSource && mounts.get(root) === mounted) {
                        requests.clear();
                        mounted.dispose();
                        mounts.delete(root);
                        mount(root);
                    }
                    properties.delete(rule.category);
                    throw error;
                }));
            }
            const rows = await properties.get(rule.category);
            return selection.map(node => rows.get(node.path)).filter(Boolean);
        };
        const labelOf = el => el.textContent.trim();
        const defaultPhoto = async row => {
            for (const chip of row.querySelectorAll('.series-chip')) {
                const name = labelOf(chip);
                const items = await rowsFor(name, await select(name));
                if (items.slice(0, 3).some(item => item.media?.series_product_image)) return items;
            }
            return [];
        };
        const defaults = new WeakMap();
        const restore = row => {
            if (!defaults.has(row)) defaults.set(row, defaultPhoto(row).catch(() => []));
            void defaults.get(row).then(items => {
                if (row.isConnected && !active.get(row)) setPhoto(row, items);
            });
        };
        const observer = new IntersectionObserver(entries => {
            for (const item of entries) {
                if (!item.isIntersecting) continue;
                observer.unobserve(item.target);
                if (!active.get(item.target)) restore(item.target);
            }
        }, {rootMargin: '120px'});

        for (const row of root.querySelectorAll('.mapping-row')) observer.observe(row);

        root.addEventListener('superworld:application-series', event => {
            const row = event.target;
            const {chip, detail} = event.detail;
            if (active.get(row) === chip) return;
            active.set(row, chip);
            if (!chip || !detail) {
                restore(row);
                return;
            }
            const name = labelOf(chip);
            const support = panelRules(name)?.support;
            const output = decorateDetail(detail, support ? 'Catalog dimensions unavailable' : 'Loading dimensions…',
                support ? config.support : null, row.closest('[data-swn-support-label]')?.dataset.swnSupportLabel || 'Technical Support');
            setPhoto(row, []);
            if (support) return;
            const stillActive = () => row.isConnected && active.get(row) === chip;
            void select(name).then(async selection => {
                const link = window.SuperworldExactCatalogLink(config.search, selection, await catalog());
                const sets = await rowsFor(name, selection);
                if (!stillActive()) return;
                const range = sets.length === selection.length ? dimensionRange(sets) : null;
                decorateDetail(detail, range || 'Catalog dimensions unavailable', link,
                    row.closest('[data-swn-search-label]')?.dataset.swnSearchLabel);
                setPhoto(row, sets, true);
            }).catch(() => {
                if (stillActive()) output.textContent = 'Catalog dimensions unavailable';
            });
        }, {signal: controller.signal});

        for (const bundle of root.querySelectorAll('.bundle-btn')) {
            if (!(bundle instanceof HTMLAnchorElement)) continue;
            const card = bundle.closest('.subapp-card');
            const labels = [...new Set([...card.querySelectorAll('.series-chip')].map(labelOf))].filter(name => !panelRules(name)?.support);
            bundle.removeAttribute('href');
            bundle.setAttribute('aria-disabled', 'true');
            bundle.title = 'Loading matching series';
            void Promise.all(labels.map(select)).then(async groups => {
                if (!bundle.isConnected || controller.signal.aborted) return;
                const link = groups.every(group => group.length) && window.SuperworldExactCatalogLink(config.search, groups.flat(), await catalog());
                if (link) {
                    bundle.href = link;
                    bundle.removeAttribute('aria-disabled');
                    bundle.title = 'Open the matching series in Specification Search';
                } else {
                    bundle.title = 'Matching series unavailable';
                }
            }).catch(() => {
                bundle.title = 'Matching series unavailable';
            });
        }
    }

    function initialize() {
        for (const [root, state] of mounts) {
            if (root.isConnected) continue;
            state.dispose();
            mounts.delete(root);
        }
        for (const root of document.querySelectorAll('[data-sw-application-rules]')) mount(root);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once: true});
    else initialize();
    window.jQuery?.(window).on('elementor/frontend/init.swnApplicationCatalog', () => {
        window.elementorFrontend?.hooks.addAction('frontend/element_ready/global', initialize);
    });
})();
