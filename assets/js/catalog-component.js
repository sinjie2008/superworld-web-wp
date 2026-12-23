import { combinedParts, fetchInBatches } from './combined-series.js';
import { CatalogApi } from './catalog-api.js';
import { CatalogTreeStore, resolveCatalogRoute, PRODUCT_ROUTES } from './product-catalog.js';
import { pdfMediaAsset, SeriesTable, seriesMarkup } from './series-table.js';
import { bindSeriesPresentation, publicSeriesFacets, publicSeriesFields } from './series-presentation.js';

export const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
export const headingMarkup = label => escapeHtml(label).replace(/\([^)]*\)/g, unit => `<span class="swc-unit-case">${unit}</span>`);
export const countSeries = node => node.type === 'series' ? 1 : (node.children || []).reduce((sum, child) => sum + countSeries(child), 0);

function safeMedia(value) {
    if (!value) return false;
    try {
        const url = new URL(value, location.href);
        return ['https:', 'http:'].includes(url.protocol) && !url.username && !url.password;
    } catch {
        return false;
    }
}

export class CatalogComponent {
    constructor(root, config) {
        this.root = root;
        this.config = config;
        this.view = root.querySelector('[data-sw-view]');
        this.status = root.querySelector('[data-sw-status]');
        this.api = new CatalogApi(config.urls);
        this.store = new CatalogTreeStore(this.api);
        this.allowQuery = config.allowQuery !== false;
        this.fixedPath = config.path;
        this.path = config.path;
        this.events = new AbortController();
        const activateLink = event => {
            const link = event.target.closest('a[data-swc-path]');
            if (!link || !root.contains(link)) return;
            link.href = this.link(link.dataset.swcPath, link.dataset.swcTarget);
            const url = new URL(link.href);
            if (event.type !== 'click' || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
            if (!this.allowQuery || url.origin !== location.origin || url.pathname !== location.pathname || config.catalogQueryKey !== config.queryKey) return;
            event.preventDefault();
            history.pushState(null, '', url.href);
            void this.load(link.dataset.swcPath, link.dataset.swcTarget);
        };
        for (const type of ['click','auxclick','contextmenu']) root.addEventListener(type, activateLink, {signal:this.events.signal});
        window.addEventListener('popstate', () => {
            const path = this.allowQuery ? new URL(location.href).searchParams.get(config.queryKey) ?? config.path : this.fixedPath;
            if (path !== this.path) void this.load(path);
            else this.scrollTarget();
        }, { signal: this.events.signal });
        void this.load(this.path);
    }

    link(path, target) {
        if (this.config.routeUrls?.[path]) {
            const routed = new URL(this.config.routeUrls[path], location.href);
            routed.hash = target ? `swc-${this.config.catalogKey}-category-${target}` : '';
            return routed.href;
        }
        const url = new URL(this.config.catalogUrl, location.href);
        // Retain sibling widget/query state when using this page as the catalog.
        if (url.origin === location.origin && url.pathname === location.pathname) url.search = location.search;
        url.searchParams.set(this.config.catalogQueryKey, path);
        url.hash = target ? `swc-${this.config.catalogKey}-category-${target}` : '';
        return url.href;
    }
    anchor(id) { return `swc-${this.config.key}-category-${id}`; }
    navigationOffset(nav = this.view.querySelector('.anchor-nav')) {
        return nav ? (Number.parseFloat(getComputedStyle(nav).top) || 0) + nav.offsetHeight : 0;
    }
    scrollTarget(target) {
        let id = target ? this.anchor(target) : '';
        if (!id) {
            try { id = decodeURIComponent(location.hash.slice(1)); } catch { return; }
        }
        const element = document.getElementById(id)
            ?? [...this.view.querySelectorAll('[data-reference-anchor]')].find(section =>
                section.dataset.referenceAnchor === id || section.dataset.referenceAnchor.replaceAll('-', '_') === id);
        if (element && this.view.contains(element)) {
            window.scrollTo({top:Math.max(0,element.getBoundingClientRect().top+scrollY-this.navigationOffset()-16),behavior:'instant'});
        }
    }
    pathLink(node, text = node.name, target) {
        return `<a${node.type === 'series' ? ' class="product-series"' : ''} href="${escapeHtml(this.link(node.path, target))}" data-swc-path="${escapeHtml(node.path)}"${target ? ` data-swc-target="${target}"` : ''}>${node.type === 'series' ? `<u>${escapeHtml(text)}</u>` : escapeHtml(text)}</a>`;
    }
    find(index, path) {
        if (!path) return { type: 'root', nodes: index.tree };
        let found;
        const visit = (nodes, depth = 0) => nodes.forEach(node => {
            if (node.path === path) found = { type: node.type === 'series' ? 'series' : depth === 0 ? 'group' : 'family', node };
            if (!found) visit(node.children || [], depth + 1);
        });
        visit(index.tree);
        return found || resolveCatalogRoute(index, '/products/' + path);
    }
    async load(path, target, allowReplay = true) {
        if (!this.allowQuery) path = this.fixedPath;
        this.controller?.abort();
        this.pageCleanup?.();
        this.pageCleanup = null;
        const controller = this.controller = new AbortController();
        this.path = path;
        this.root.setAttribute('aria-busy', 'true');
        this.status.setAttribute('role', 'status');
        this.status.textContent = 'Loading product data…';
        try {
            if (this.config.seriesPaths?.length > 1) {
                await this.renderCombinedSeries(controller.signal);
                if (!controller.signal.aborted) {
                    this.status.textContent = '';
                    this.root.dataset.swReady = 'series';
                }
                return;
            }
            const index = await this.store.load({signal:controller.signal});
            if (controller.signal.aborted) return;
            const route = this.find(index, path);
            if (!route || (route.type !== 'root' && !route.node)) throw new Error('The requested product category was not found.');
            this.view.className = 'sw-api-view ' + ({root:'product-index-page',group:'product-group-page',family:'product-family-page',series:'a4k-page'}[route.type]);
            if (route.type === 'root') {
                this.renderRoot(index.tree);
                void this.loadReleaseImages(controller.signal);
            }
            else if (route.type === 'group') this.renderGroup(route.node, controller.signal);
            else if (route.type === 'family') await this.renderFamily(route.node, controller.signal);
            else await this.renderSeries(route.node, controller.signal);
            if (controller.signal.aborted) return;
            if (this.config.managedCategoryMedia && (route.type === 'root' || route.type === 'group')) {
                // A valid icon can fail in transit. Retry its original URL once, only on this view.
                for (const icon of this.view.querySelectorAll('.category-index-icon img, .family-icon img')) {
                    const src = icon.src;
                    icon.addEventListener('error', () => {
                        setTimeout(() => {
                            if (!controller.signal.aborted && icon.isConnected && icon.src === src) icon.src = src;
                        }, 300);
                    }, {once: true, signal: controller.signal});
                }
            }
            this.status.textContent = '';
            this.root.dataset.swReady = route.type;
            this.scrollTarget(target);
        } catch (error) {
            if (controller.signal.aborted) return;
            if (allowReplay && error.code === 'catalog_source_changed') {
                this.store = new CatalogTreeStore(this.api);
                return this.load(path, target, false);
            }
            this.status.setAttribute('role', 'alert');
            this.status.textContent = 'Product data is unavailable. Please try again.';
            const retry = document.createElement('button');
            retry.type = 'button'; retry.textContent = this.config.buttonLabels?.retry || 'Retry';
            retry.addEventListener('click', () => void this.load(path, target), { once: true });
            this.status.append(' ', retry);
        } finally {
            if (this.controller === controller) this.root.removeAttribute('aria-busy');
        }
    }
    renderRoot(tree) {
        const order = Object.values(PRODUCT_ROUTES).map(config=>config.rootSlug);
        const rank = node=>order.includes(node.slug)?order.indexOf(node.slug):order.length;
        const managedIcons = Boolean(this.root.closest('.swn-catalog-presentation'));
        const hint = managedIcons ? '<span class="product-heading-hint" aria-hidden="true">Click Me</span>' : '';
        const groups = tree.filter(node => node.type === 'category').sort((a,b)=>rank(a)-rank(b));
        this.view.innerHTML = groups.map(root => {
            const families = (root.children || []).filter(node => node.type === 'category').map(family => {
                const links = (family.children || []).filter(node => node.type === 'category').map(category => {
                    const image = managedIcons ? this.image(category, 20, 20) : '';
                    const marker = image ? 'check-square category-index-icon' : 'check-square';
                    return `<li><span class="${marker}" aria-hidden="true">${image}</span>${this.pathLink(family,category.name,category.id)}</li>`;
                }).join('');
                return `<div><h3>${this.pathLink(family)}${hint}</h3><ul>${links}</ul></div>`;
            }).join('');
            return `<section class="section"><div class="container">
                <div class="section-heading"><h2>${this.pathLink(root,root.name.toUpperCase())}${hint}</h2>
                    <a class="link-arrow" href="${escapeHtml(this.link(root.path))}" data-swc-path="${escapeHtml(root.path)}">${escapeHtml(this.config.buttonLabels?.more || 'View More')}</a></div>
                <div class="category-columns">${families}</div>
            </div></section>`;
        }).join('') || '<div class="container"><p>No catalog entries found.</p></div>';
    }
    async loadReleaseImages(signal) {
        const presentation = this.root.closest('.swn-catalog-presentation');
        const slides = presentation?.querySelectorAll('[data-catalog-api-path]:has([data-swc-release-image])') || [];
        for (const slide of slides) {
            if (signal.aborted) return;
            const path = slide.dataset.catalogApiPath;
            try {
                const detail = await this.api.series(path, {signal});
                const url = detail.media?.series_product_image;
                if (signal.aborted || !slide.isConnected || detail.resource?.path !== path || !safeMedia(url)) continue;
                const image = new Image(320, 220);
                image.loading = 'lazy';
                image.alt = detail.mediaDetails?.series_product_image?.alt || detail.resource.name;
                image.addEventListener('error', () => image.remove(), {once:true});
                image.src = url;
                slide.querySelector('[data-swc-release-image]').replaceChildren(image);
            } catch {
                // Keep the release visible if its optional image is unavailable.
            }
        }
    }
    nav(nodes) {
        return `<nav class="anchor-nav" aria-label="Product sections"><button class="anchor-nav-control" type="button" data-swc-nav="-1" aria-label="Previous sections">‹</button><div class="anchor-nav-track">${nodes.map(node => `<a href="#${this.anchor(node.id)}">${escapeHtml(node.name)}</a>`).join('')}</div><button class="anchor-nav-control" type="button" data-swc-nav="1" aria-label="Next sections">›</button></nav>`;
    }
    setupNav() {
        const events = new AbortController();
        const options = {signal:events.signal};
        const nav = this.view.querySelector('.anchor-nav');
        const rail = nav.querySelector('.anchor-nav-track');
        const links = [...rail.querySelectorAll('a')];
        const previous = nav.querySelector('[data-swc-nav="-1"]'),next = nav.querySelector('[data-swc-nav="1"]');
        const header = this.root.closest('.swn-catalog-presentation') ? document.querySelector('.site-header') : null;
        const updateHeaderInset = () => {
            if (!header) return;
            const top = Number.parseFloat(getComputedStyle(header).top) || 0;
            nav.style.setProperty('--site-header-height', `${top + header.offsetHeight}px`);
        };
        let active = null,frame = 0;
        const reveal = link => {
            if (!link || rail.scrollWidth <= rail.clientWidth) return;
            const bounds = link.getBoundingClientRect(),viewport = rail.getBoundingClientRect();
            rail.scrollBy({left:bounds.left+bounds.width/2-viewport.left-viewport.width/2,behavior:'instant'});
        };
        const boundaries = () => {previous.disabled=rail.scrollLeft<=1;next.disabled=rail.scrollLeft>=rail.scrollWidth-rail.clientWidth-1;};
        const select = (link,force=false) => {
            const changed = active!==link;active=link;
            links.forEach(item=>{item.classList.toggle('is-active',item===link);if(item===link)item.setAttribute('aria-current','location');else item.removeAttribute('aria-current');});
            if(changed || force)reveal(link);
            boundaries();
        };
        const sync = (force=false) => {
            const line = this.navigationOffset(nav)+32;
            let link = links[0];
            links.forEach(item=>{const target=document.getElementById(item.hash.slice(1));if(target&&this.view.contains(target)&&target.getBoundingClientRect().top<=line)link=item;});
            select(link,force);
        };
        for(const button of [previous,next])button.addEventListener('click',()=>rail.scrollBy({left:Number(button.dataset.swcNav)*Math.max(184,rail.clientWidth*.8),behavior:'smooth'}),options);
        rail.addEventListener('scroll',boundaries,{...options,passive:true});
        rail.addEventListener('focusin',event=>reveal(event.target.closest('a')),options);
        nav.addEventListener('click',event=>{
            const link=event.target.closest('.anchor-nav-track a');if(!links.includes(link))return;
            const target=document.getElementById(link.hash.slice(1));if(!target||!this.view.contains(target))return;
            event.preventDefault();
            window.scrollTo({top:Math.max(0,target.getBoundingClientRect().top+scrollY-this.navigationOffset(nav)-16),behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});
            if(location.hash!==link.hash)history.pushState(history.state,'',location.pathname+location.search+link.hash);
            select(link,true);
        },options);
        window.addEventListener('scroll',()=>{if(!frame)frame=requestAnimationFrame(()=>{frame=0;sync();});},{...options,passive:true});
        const resize = () => { updateHeaderInset(); sync(true); };
        window.addEventListener('resize',resize,options);
        const headerObserver = header && typeof ResizeObserver === 'function' ? new ResizeObserver(resize) : null;
        headerObserver?.observe(header);
        updateHeaderInset();
        sync();
        this.pageCleanup = () => {events.abort();headerObserver?.disconnect();cancelAnimationFrame(frame);};
    }
    image(node, width = 86, height = 66, responsive = false) {
        const image = this.config.categoryMedia?.[node.path];
        return safeMedia(image) ? `<img class="product-thumb" src="${escapeHtml(image)}" alt="${escapeHtml(node.name)}" width="${width}" height="${height}" loading="lazy">` : '';
    }
    renderGroup(node, signal) {
        const families = (node.children || []).filter(child => child.type === 'category');
        const liveBanners = Boolean(this.root.closest('.swn-catalog-presentation'));
        const group = Object.keys(PRODUCT_ROUTES).find(key => PRODUCT_ROUTES[key].rootSlug === node.slug);
        this.view.innerHTML = this.nav(families) + families.map(family => {
            const title = escapeHtml(family.name);
            const route = new URL(this.link(family.path));
            const familySlug = route.pathname.match(/\/products\/[^/]+\/([^/]+)/)?.[1];
            const suffix = ['emc', 'magnetic'].includes(familySlug) ? '_components' : '';
            const alias = group && familySlug
                ? `superworld_electronics_products_${group}_${familySlug.replaceAll('-', '_')}${suffix}`
                : '';
            const icons = (family.children || []).filter(child => child.type === 'category').map(category =>
                `<a class="family-icon" data-swc-path="${escapeHtml(family.path)}" data-swc-target="${category.id}" href="${escapeHtml(this.link(family.path,category.id))}">${this.image(category)}<span>${escapeHtml(category.name)}</span></a>`).join('');
            const heading = liveBanners
                ? `<div class="section-heading center"><h2>${this.pathLink(family)}<span class="product-heading-hint" aria-hidden="true">Click Me</span></h2><p data-swc-family-intro hidden></p><p data-catalog-series-count>${countSeries(family)} current series</p></div><div class="ph tall image-cover product-family-visual" data-swc-family-banner hidden><picture><img width="1320" height="420" loading="lazy" alt=""></picture></div>`
                : this.config.familyVisual
                    ? `<div class="section-heading center"><h2>${title}</h2><p>${countSeries(family)} current series</p></div><div class="ph tall image-cover product-family-visual"><img src="${escapeHtml(this.config.familyVisual)}" width="1320" height="420" alt="${title} product family"></div>`
                    : `<div class="section-heading"><div><h2>${title}</h2><p>${countSeries(family)} current series</p></div></div>`;
            return `<section class="product-family" id="${this.anchor(family.id)}"${alias ? ` data-reference-anchor="${escapeHtml(alias)}"` : ''}><div class="container">${heading}<div class="family-icons">${icons}</div></div></section>`;
        }).join('');
        this.setupNav();
        if (liveBanners) this.loadFamilyBanners(families, signal);
    }
    loadFamilyBanners(families, signal) {
        for (const family of families) {
            const section = this.view.querySelector(`#${this.anchor(family.id)}`);
            this.api.category(family.path, {signal}).then(data => {
                if (signal.aborted || !section?.isConnected || data.resource?.path !== family.path) return;
                const text = data.content?.category_banner_description;
                const intro = section.querySelector('[data-swc-family-intro]');
                if (typeof text === 'string' && text.trim()) {
                    intro.textContent = text.trim();
                    intro.hidden = false;
                }
                const image = data.media?.category_banner_image_media_id;
                const mobile = data.media?.category_banner_mobile_image_media_id;
                if (!safeMedia(image) && !safeMedia(mobile)) return;
                const banner = section.querySelector('[data-swc-family-banner]');
                const graphic = banner.querySelector('img');
                graphic.alt = data.content?.category_banner_image_alt || `${family.name} banner`;
                graphic.addEventListener('error', () => { banner.hidden = true; }, {once:true});
                if (safeMedia(image) && safeMedia(mobile)) {
                    const source = document.createElement('source');
                    source.media = '(max-width: 560px)';
                    source.srcset = mobile;
                    graphic.before(source);
                }
                graphic.src = safeMedia(image) ? image : mobile;
                banner.hidden = false;
            }).catch(() => {
                // WordPress continues to show valid categories when optional banner data is unavailable.
            });
        }
    }
    async renderFamily(family, signal) {
        const groups = new Map();
        let page = 1;
        let lastPage = 1;
        do {
            const result = await this.api.categorySummaries(family.path, {signal, page});
            if (signal.aborted) return;
            if (result.category?.path !== family.path || !Array.isArray(result.groups)
                || result.pagination?.page !== page || !Number.isInteger(result.pagination.last_page)
                || result.pagination.last_page > 100) {
                throw new Error('The product service returned an invalid summary.');
            }
            lastPage = result.pagination.last_page;
            for (const group of result.groups) {
                if (!groups.has(group.category.id)) {
                    groups.set(group.category.id, {category:group.category, columns:new Map(), rows:[]});
                }
                const current = groups.get(group.category.id);
                group.columns.forEach(column => current.columns.set(column.key, column));
                current.rows.push(...group.series);
            }
            page++;
        } while (page <= lastPage);

        const layout = [...groups.values()];
        if (!layout.length) {
            this.view.innerHTML = '<div class="container"><p>No series found.</p></div>';
            return;
        }
        const route = new URL(this.config.routeUrls?.[family.path] || location.href, location.href);
        const [, groupSlug = '', familySlug = ''] = route.pathname.match(/\/products\/([^/]+)\/([^/]+)/) || [];
        const useFileDownloads = Boolean(this.root.closest('.swn-catalog-presentation'));
        this.view.innerHTML = this.nav(layout.map(item => item.category)) + layout.map(group => {
            const columns = [...group.columns.values()];
            const alias = `superworld_electronics_products_${groupSlug}_${familySlug}_${group.category.slug.replaceAll('-', '_')}`;
            const head = columns.map(column => `<th scope="col" role="columnheader">${headingMarkup(column.label)}</th>`).join('');
            const rows = group.rows.map(row => {
                const cells = columns.map(column => `<td role="cell" data-label="${escapeHtml(column.label)}">${this.summaryCell(row, column, useFileDownloads)}</td>`).join('');
                return `<tr role="row" data-catalog-api-path="${escapeHtml(row.series.path)}">${cells}</tr>`;
            }).join('');
            return `<section class="section-sm" id="${this.anchor(group.category.id)}" data-reference-anchor="${escapeHtml(alias)}">
                <div class="container">
                    <h2>${escapeHtml(group.category.name)}</h2>
                    <p data-swc-category-intro hidden></p>
                    <div class="table-wrap"><table role="table" aria-label="${escapeHtml(group.category.name)} series">
                        <thead role="rowgroup"><tr role="row">${head}</tr></thead>
                        <tbody role="rowgroup">${rows}</tbody>
                    </table></div>
                </div>
            </section>`;
        }).join('');
        this.setupNav();
        this.loadCategoryIntroductions(layout, signal);
    }

    loadCategoryIntroductions(groups, signal) {
        let cursor = 0;
        const load = async () => {
            while (!signal.aborted && cursor < groups.length) {
                const {category} = groups[cursor++];
                const intro = this.view.querySelector(`#${this.anchor(category.id)} [data-swc-category-intro]`);
                try {
                    const data = await this.api.category(category.path, {signal});
                    const text = data.resource?.path === category.path ? data.content?.category_introduction : '';
                    if (!signal.aborted && intro?.isConnected && typeof text === 'string' && text.trim()) {
                        intro.textContent = text;
                        intro.hidden = false;
                    }
                } catch {
                    // Optional text stays hidden when the live catalog cannot supply it.
                }
            }
        };
        for (let worker = 0; worker < Math.min(3, groups.length); worker++) void load();
    }

    summaryCell(row, column, useFileDownloads) {
        if (column.type === 'series') return this.pathLink(row.series) + `<small> ${row.partCount} parts</small>`;
        if (column.type === 'dimension') return escapeHtml(row.dimensions?.display || '—');
        const key = column.key.replace(/^media\./, '');
        const source = row.media?.[key];
        if (column.type === 'image') {
            return safeMedia(source) ? `<img class="product-thumb" src="${escapeHtml(source)}" alt="${escapeHtml(row.mediaDetails?.[key]?.alt || row.series.name)}" width="86" height="66" loading="lazy">` : '';
        }
        if (column.type === 'download') {
            if (!safeMedia(source)) return '—';
            const pdf = useFileDownloads ? pdfMediaAsset(row, key) : null;
            const download = pdf ? ` download="${escapeHtml(pdf.filename)}"` : '';
            return `<a class="button small" href="${escapeHtml(pdf?.url ?? source)}"${download}>${escapeHtml(this.config.buttonLabels?.download || 'Download')}</a>`;
        }
        return escapeHtml(row.specifications?.[column.key]?.display || '—');
    }
    async renderCombinedSeries(signal) {
        const paths = [...new Set(this.config.seriesPaths)];
        const sources = await fetchInBatches(paths, async path => {
            const [detail, facets] = await Promise.all([this.api.series(path, {signal}), this.api.facets(path, {signal})]);
            if (detail.resource?.path !== path || facets.series?.path !== path || String(detail.resource.id) !== String(facets.series.id)) {
                throw new Error('The requested series does not match the API response.');
            }
            const href = this.config.routeUrls?.[path] ? new URL(this.config.routeUrls[path], location.href) : null;
            if (href) href.hash = 'specifications';
            const image = safeMedia(detail.media?.series_product_image) ? detail.media.series_product_image : '';
            return {path, name: detail.resource.name, detail, facets, image, partHref: href?.href, categoryId: detail.breadcrumb.at(-2)?.id};
        });
        const page = await combinedParts(this.api, sources, {signal});
        if (signal.aborted) return;
        const fields = new Map();
        const dimension = new Set(['acf.length','acf.width','acf.height']);
        for (const source of sources) {
            const populated = new Set(source.facets.facets.filter(f => f.values.length).map(f => f.key));
            for (const field of source.detail.fields) {
                if (field.public === false || ['file','image'].includes(field.type) || (!this.config.showDimensions && dimension.has(field.key))) continue;
                if ((field.required || populated.has(field.key)) && !fields.has(field.key)) fields.set(field.key, field);
            }
        }
        this.view.className = 'sw-api-view a4k-page';
        this.view.innerHTML = '<div class="container a4k-shell sw-series-fragment" data-series-section="table"><section class="a4k-section">' + seriesMarkup() + '</section></div>';
        const wrapper = this.view.querySelector('[data-a4k-product-table]');
        const table = new SeriesTable(wrapper, {
            labels: this.config.buttonLabels,
            name: 'Selected series', signal, page, fields: [...fields.values()], showFilters: false,
            combinedSources: new Map(sources.map(source => [source.path, source])),
            loadParts: options => combinedParts(this.api, sources, options),
            showDimensions: this.config.showDimensions === true, inquiryUrl: this.config.inquiryUrl,
            lossSupported: fields.has('acf.dcr') && fields.has('acf.irms'),
        });
        this.pageCleanup = () => table.destroy();
    }

    async renderSeries(node, signal) {
        const [detail,page,facets,fullSummary]=await Promise.all([this.api.series(node.path,{signal}),this.api.parts(node.path,{signal,perPage:10}),this.api.facets(node.path,{signal}),this.api.summary(node.path,{signal})]);
        if(signal.aborted)return;
        if (![detail.resource, fullSummary.series, page.series, facets.series].every(series =>
            series?.path === node.path && String(series.id) === String(node.id))) {
            throw new Error('The requested series does not match the API response.');
        }
        const crumbs=detail.breadcrumb,category=crumbs.at(-2);
        const presentation = this.root.closest('.swn-catalog-presentation.a4k-page');
        const tableFacets = presentation ? {...facets, facets:publicSeriesFacets(facets.facets)} : facets;
        let activeFields;
        if (presentation) {
            activeFields = publicSeriesFields(detail.fields, tableFacets.facets);
        } else {
            const populated = new Set(facets.facets.filter(facet => facet.values.length).map(facet => facet.key));
            page.parts.forEach(part => Object.entries(part.values).forEach(([key, value]) => {
                if (value !== null && value !== '') populated.add(key);
            }));
            activeFields = detail.fields.filter(field => field.required || populated.has(field.key));
        }
        const notes=detail.metadata.find(field=>field.key==='series_notes')?.value;
        const image=safeMedia(detail.media?.series_product_image) ? detail.media.series_product_image : '';
        const dimensions=['acf.length','acf.width','acf.height'].map((key,index)=>`<div><span>${['Length','Width','Height'][index]}</span><b>${escapeHtml(fullSummary.specifications?.[key]?.display||'—')}</b></div>`).join('');
        const anchor=`swc-${this.config.key}-specifications`;
        const section=this.config.section || 'all';
        const overview=`<section class="a4k-series-overview"><div class="a4k-heading-row"><h1><span>${escapeHtml(detail.resource.name)}</span><small>${escapeHtml(category?.name || '')}</small></h1><span class="tag">${escapeHtml(crumbs.at(-3)?.name || '')}</span></div><div class="a4k-intro"><strong>Introduction</strong><p>${escapeHtml(notes || `${detail.resource.name} is listed under ${category?.name || ''} with ${detail.partCount} current parts.`)}</p></div></section>`;
        const mini=`<div class="a4k-spec-mini">${dimensions}</div>`;
        const summary=`<div class="a4k-summary-grid">${fullSummary.specificationSummary.filter(item=>item.status==='available')
            .map(item=>`<div><span>${escapeHtml(item.label)}</span><b>${escapeHtml(item.display)}</b></div>`).join('')}</div>`;
        const specification=`<section class="a4k-section" id="${anchor}">${section==='table'?'':'<h2>Specifications</h2>'}${section==='table'?'':summary}${section==='summary'?'':seriesMarkup()}</section>`;
        const content=section==='all'?overview+mini+specification:section==='overview'?overview:section==='dimensions'?mini:specification;
        this.view.innerHTML=`<div class="container a4k-shell${section!=='all'?' sw-series-fragment':''}" data-series-section="${escapeHtml(section)}">${content}</div>`;
        this.root.dataset.catalogSeriesId=String(node.id);
        const wrapper=this.view.querySelector('[data-a4k-product-table]');
        if(!wrapper)return;
        if (presentation) bindSeriesPresentation(presentation, detail, fullSummary, signal, this.config.buttonLabels);
        // News part numbers lead to their live series specifications, as in the demo.
        const articleRoute = this.root.closest('.news-detail-page') && this.config.routeUrls?.[node.path];
        const partHref = articleRoute ? new URL(articleRoute, location.href) : null;
        if (partHref) partHref.hash = 'specifications';
        const table=new SeriesTable(wrapper,{
            labels: this.config.buttonLabels,
            partHref:partHref?.href,
            api:this.api,path:node.path,fields:activeFields,allFields:detail.fields,page,signal,
            name:detail.resource.name,image,anchor:presentation ? 'specifications' : anchor,inquiryUrl:this.config.inquiryUrl,
            inquiryLink:presentation?.querySelector('a[data-series-enquiry][href]'),
            deferCartSelection:Boolean(presentation),rootId:crumbs[0]?.id,categoryId:category?.id,
            lossSupported:activeFields.some(field=>field.key==='acf.dcr')&&activeFields.some(field=>field.key==='acf.irms'),
            showDimensions:this.config.showDimensions===true,showFilters:Boolean(presentation),series:detail,facets:tableFacets,
        });
        this.pageCleanup=()=>table.destroy();
    }
    destroy() { this.events.abort(); this.controller?.abort(); this.pageCleanup?.(); }
}

export function facetRange(facets, key, unit, divisor = 1) {
    const values = facets.find(facet=>facet.key===key)?.values?.map(option=>option.value) || [];
    if (!values.length || (divisor!==1 && values.some(value=>!Number.isFinite(Number(value))))) return null;
    const sorted=values.map(value=>divisor===1?value:Number((Number(value)/divisor).toPrecision(12))).sort((a,b)=>Number(a)-Number(b));
    return `${sorted.length===1?sorted[0]:`${sorted[0]}–${sorted.at(-1)}`}${unit?' '+unit:''}`;
}
