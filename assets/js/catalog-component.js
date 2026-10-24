import { CatalogApi } from './catalog-api.js';
import { CatalogTreeStore, resolveCatalogRoute, PRODUCT_ROUTES } from './product-catalog.js';
import { SeriesTable, seriesMarkup } from './series-table.js';

export const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
export const countSeries = node => node.type === 'series' ? 1 : (node.children || []).reduce((sum, child) => sum + countSeries(child), 0);

export class CatalogComponent {
    constructor(root, config) {
        this.root = root;
        this.config = config;
        this.view = root.querySelector('[data-sw-view]');
        this.status = root.querySelector('[data-sw-status]');
        this.api = new CatalogApi(config.urls);
        this.store = new CatalogTreeStore(this.api);
        this.familyFacetCache = new Map();
        this.path = config.path;
        this.events = new AbortController();
        const activateLink = event => {
            const link = event.target.closest('a[data-swc-path]');
            if (!link || !root.contains(link)) return;
            link.href = this.link(link.dataset.swcPath, link.dataset.swcTarget);
            const url = new URL(link.href);
            if (event.type !== 'click' || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
            if (url.origin !== location.origin || url.pathname !== location.pathname || config.catalogQueryKey !== config.queryKey) return;
            event.preventDefault();
            history.pushState(null, '', url.href);
            void this.load(link.dataset.swcPath, link.dataset.swcTarget);
        };
        for (const type of ['click','auxclick','contextmenu']) root.addEventListener(type, activateLink, {signal:this.events.signal});
        window.addEventListener('popstate', () => {
            const path = new URL(location.href).searchParams.get(config.queryKey) ?? config.path;
            if (path !== this.path) void this.load(path);
            else this.scrollTarget();
        }, { signal: this.events.signal });
        void this.load(this.path);
    }

    link(path, target) {
        const url = new URL(this.config.catalogUrl, location.href);
        // Retain sibling widget/query state when using this page as the catalog.
        if (url.origin === location.origin && url.pathname === location.pathname) url.search = location.search;
        url.searchParams.set(this.config.catalogQueryKey, path);
        url.hash = target ? `swc-${this.config.catalogKey}-category-${target}` : '';
        return url.href;
    }
    anchor(id) { return `swc-${this.config.key}-category-${id}`; }
    scrollTarget(target) {
        let id = target ? this.anchor(target) : '';
        if (!id) {
            try { id = decodeURIComponent(location.hash.slice(1)); } catch { return; }
        }
        const element = document.getElementById(id);
        if (element && this.view.contains(element)) {
            const header = Number.parseFloat(getComputedStyle(this.root).getPropertyValue('--site-header-height')) || 0;
            const nav = this.view.querySelector('.anchor-nav')?.getBoundingClientRect().height || 0;
            window.scrollTo({top:Math.max(0,element.getBoundingClientRect().top+scrollY-header-nav-16),behavior:'instant'});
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
    async load(path, target) {
        this.controller?.abort();
        this.pageCleanup?.();
        this.pageCleanup = null;
        const controller = this.controller = new AbortController();
        this.path = path;
        this.root.setAttribute('aria-busy', 'true');
        this.status.setAttribute('role', 'status');
        this.status.textContent = 'Loading product data…';
        try {
            const index = await this.store.load({signal:controller.signal});
            if (controller.signal.aborted) return;
            const route = this.find(index, path);
            if (!route || (route.type !== 'root' && !route.node)) throw new Error('The requested product category was not found.');
            this.view.className = 'sw-api-view ' + ({root:'product-index-page',group:'product-group-page',family:'product-family-page',series:'a4k-page'}[route.type]);
            if (route.type === 'root') this.renderRoot(index.tree);
            else if (route.type === 'group') await this.renderGroup(route.node);
            else if (route.type === 'family') await this.renderFamily(route.node, controller.signal);
            else await this.renderSeries(route.node, controller.signal);
            if (controller.signal.aborted) return;
            this.status.textContent = '';
            this.root.dataset.swReady = route.type;
            this.scrollTarget(target);
        } catch (error) {
            if (controller.signal.aborted) return;
            this.status.setAttribute('role', 'alert');
            this.status.textContent = 'Product data is unavailable. Please try again.';
            const retry = document.createElement('button');
            retry.type = 'button'; retry.textContent = 'Retry';
            retry.addEventListener('click', () => void this.load(path, target), { once: true });
            this.status.append(' ', retry);
        } finally {
            if (this.controller === controller) this.root.removeAttribute('aria-busy');
        }
    }
    renderRoot(tree) {
        const order = Object.values(PRODUCT_ROUTES).map(config=>config.rootSlug);
        const rank = node=>order.includes(node.slug)?order.indexOf(node.slug):order.length;
        this.view.innerHTML = tree.filter(node => node.type === 'category').sort((a,b)=>rank(a)-rank(b)).map(root => `<section class="section"><div class="container"><div class="section-heading"><h2>${this.pathLink(root,root.name.toUpperCase())}</h2><a class="link-arrow" href="${escapeHtml(this.link(root.path))}" data-swc-path="${escapeHtml(root.path)}">View More</a></div><div class="category-columns">${(root.children || []).filter(n => n.type === 'category').map(family => `<div><h3>${this.pathLink(family)}</h3><ul>${(family.children || []).filter(n => n.type === 'category').map(category => `<li><span class="check-square" aria-hidden="true"></span>${this.pathLink(family,category.name,category.id)}</li>`).join('')}</ul></div>`).join('')}</div></div></section>`).join('') || '<div class="container"><p>No catalog entries found.</p></div>';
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
            const header = Number.parseFloat(getComputedStyle(this.root).getPropertyValue('--site-header-height')) || 0;
            const line = header+nav.getBoundingClientRect().height+32;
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
            const header=Number.parseFloat(getComputedStyle(this.root).getPropertyValue('--site-header-height'))||0;
            window.scrollTo({top:Math.max(0,target.getBoundingClientRect().top+scrollY-header-nav.getBoundingClientRect().height-16),behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});
            if(location.hash!==link.hash)history.pushState(history.state,'',location.pathname+location.search+link.hash);
            select(link,true);
        },options);
        window.addEventListener('scroll',()=>{if(!frame)frame=requestAnimationFrame(()=>{frame=0;sync();});},{...options,passive:true});
        window.addEventListener('resize',()=>sync(true),options);
        sync();
        this.pageCleanup = () => {events.abort();cancelAnimationFrame(frame);};
    }
    image(node, width = 86, height = 66, responsive = false) {
        const known = ['a4k-series', 'chip-array-ferrite-bead'].includes(node.slug);
        return known ? `<img class="product-thumb" src="${escapeHtml(this.config.assets)}a4k-product.webp" alt="" width="255" height="195">`
            : `<div class="ph">${responsive?`<picture><source media="(max-width: 1024px)" srcset="${escapeHtml(this.config.assets)}placeholder-80x80.svg">`:''}<img src="${escapeHtml(this.config.assets)}placeholder-${width}x${height}.svg" alt="" width="${width}" height="${height}">${responsive?'</picture>':''}</div>`;
    }
    renderGroup(node) {
        const families = (node.children || []).filter(child => child.type === 'category');
        this.view.innerHTML = this.nav(families) + families.map(family => `<section class="product-family" id="${this.anchor(family.id)}"><div class="container"><div class="section-heading"><div><h2>${escapeHtml(family.name)}</h2><p>${countSeries(family)} current series</p></div></div><div class="family-icons">${(family.children || []).filter(child => child.type === 'category').map(category => `<a class="family-icon" data-swc-path="${escapeHtml(family.path)}" data-swc-target="${category.id}" href="${escapeHtml(this.link(family.path,category.id))}">${this.image(category)}<span>${escapeHtml(category.name)}</span></a>`).join('')}</div></div></section>`).join('');
        this.setupNav();
    }
    renderFamily(family, signal) {
        const groups = [];
        const visit = node => {
            const series = (node.children || []).filter(child => child.type === 'series');
            if (series.length) groups.push({node,series});
            (node.children || []).filter(child => child.type === 'category').forEach(visit);
        };
        visit(family);
        const headings = ['Product','Series','Dimension','Impedance Range (ohm)','DCR Range (ohm)','Current Range (mA)','Specification'];
        this.view.innerHTML = this.nav(groups.map(group => group.node)) + groups.map(({node,series}) => `<section class="section-sm" id="${this.anchor(node.id)}"><div class="container"><h2>${escapeHtml(node.name)}</h2><div class="table-wrap"><table role="table" aria-label="${escapeHtml(node.name)} series"><thead role="rowgroup"><tr role="row">${headings.map(label => `<th scope="col" role="columnheader">${label}</th>`).join('')}</tr></thead><tbody role="rowgroup">${series.map(node => `<tr role="row" data-catalog-api-path="${escapeHtml(node.path)}"><td role="cell" data-label="Product">${this.image(node,86,66,true)}</td><td role="cell" data-label="Series">${this.pathLink(node)}<small> ${node.partCount ?? 0} parts</small></td>${headings.slice(2,6).map(label => `<td role="cell" data-label="${label}">—</td>`).join('')}<td role="cell" data-label="Specification"><button class="button small" type="button" disabled aria-label="Download unavailable">Download</button></td></tr>`).join('')}</tbody></table></div></div></section>`).join('') || '<div class="container"><p>No series found.</p></div>';
        this.setupNav();
        const navCleanup = this.pageCleanup;
        const rows = [...this.view.querySelectorAll('[data-catalog-api-path]')];
        const queue = [], timers = new Map(), queued = new Set();
        let active = 0;
        let observer;
        const process = () => {
            while (!signal.aborted && active < 4 && queue.length) {
                const row = queue.shift();
                const bounds=row.getBoundingClientRect();
                if(observer && (bounds.bottom < -200 || bounds.top > innerHeight+200)){queued.delete(row);row.removeAttribute('aria-busy');observer.observe(row);continue;}
                active++;
                row.setAttribute('aria-busy','true');
                const path=row.dataset.catalogApiPath,cached=this.familyFacetCache.get(path);
                const fresh=cached&&Date.now()-cached.loadedAt<15000;
                const response=fresh?Promise.resolve(cached.result):this.api.facets(path,{signal});
                response.then(result => {
                    if (signal.aborted) return;
                    if(!fresh)this.familyFacetCache.set(path,{result,loadedAt:Date.now()});
                    if(this.familyFacetCache.size>64)this.familyFacetCache.delete(this.familyFacetCache.keys().next().value);
                    const facets = result.facets;
                    const dimensions = ['acf.length','acf.width','acf.height'].map(key => facetRange(facets,key,''));
                    const values = [dimensions.some(Boolean) ? dimensions.map(value=>value || '—').join(' × ')+' mm' : '—',facetRange(facets,'acf.impedance','Ω'),facetRange(facets,'acf.dcr','Ω',1000),facetRange(facets,'acf.irms','mA')];
                    values.forEach((value,index)=>row.cells[index+2].textContent=value || '—');
                    row.dataset.swRowReady='true';
                }).catch(()=>{row.dataset.swRowReady='error';}).finally(()=>{active--;row.removeAttribute('aria-busy');process();});
            }
        };
        observer = typeof IntersectionObserver === 'function' ? new IntersectionObserver(entries=>entries.forEach(entry=>{
            const row=entry.target;
            if(!entry.isIntersecting){clearTimeout(timers.get(row));timers.delete(row);return;}
            if(queued.has(row)||timers.has(row))return;
            const timer=setTimeout(()=>{timers.delete(row);if(signal.aborted||!row.isConnected)return;queued.add(row);observer.unobserve(row);queue.push(row);process();},200);
            timers.set(row,timer);
        }),{rootMargin:'200px'}) : null;
        if (observer) rows.forEach(row=>observer.observe(row));
        else { queue.push(...rows.slice(0,8)); process(); }
        this.pageCleanup=()=>{navCleanup();observer?.disconnect();timers.forEach(clearTimeout);queue.length=0;};
    }
    async renderSeries(node, signal) {
        const [resolved,detail,fields,page,facets]=await Promise.all([this.api.resolve(node.path,{signal}),this.api.series(node.path,{signal}),this.api.fields(node.path,{signal}),this.api.parts(node.path,{signal,perPage:10}),this.api.facets(node.path,{signal})]);
        if(signal.aborted)return;
        if (resolved.resource?.path !== node.path || detail.resource?.path !== node.path) throw new Error('The requested series does not match the API response.');
        const crumbs=detail.breadcrumb || resolved.breadcrumb,category=crumbs.at(-2);
        const populated=new Set(facets.facets.filter(facet=>facet.values.length).map(facet=>facet.key));
        page.parts.forEach(part=>Object.entries(part.values).forEach(([key,value])=>{if(value!==null&&value!=='')populated.add(key);}));
        const activeFields=fields.filter(field=>field.required||populated.has(field.key));
        const notes=detail.metadata.find(field=>field.key==='series_notes')?.value;
        const image=this.config.assets+(node.slug==='a4k-series'?'a4k-product.webp':'placeholder-255x195.svg');
        const dimensions=['acf.length','acf.width','acf.height'].map((key,index)=>`<div><span>${['Length','Width','Height'][index]}</span><b>${escapeHtml(facetRange(facets.facets,key,'mm')||'—')}</b></div>`).join('');
        const anchor=`swc-${this.config.key}-specifications`;
        const section=this.config.section || 'all';
        const overview=`<section class="a4k-series-overview"><div class="a4k-heading-row"><h1><span>${escapeHtml(detail.resource.name)}</span><small>${escapeHtml(category?.name || '')}</small></h1><span class="tag">${escapeHtml(crumbs.at(-3)?.name || '')}</span></div><div class="a4k-intro"><strong>Introduction</strong><p>${escapeHtml(notes || `${detail.resource.name} is listed under ${category?.name || ''} with ${detail.partCount} current parts.`)}</p></div></section>`;
        const mini=`<div class="a4k-spec-mini">${dimensions}</div>`;
        const summary=`<div class="a4k-summary-grid"><div><span>Product Type</span><b>${escapeHtml(category?.name || '')}</b></div><div><span>Impedance Range</span><b>${escapeHtml(facetRange(facets.facets,'acf.impedance','Ω') || '—')}</b></div></div>`;
        const specification=`<section class="a4k-section" id="${anchor}">${section==='table'?'':'<h2>Specifications</h2>'}${section==='table'?'':summary}${section==='summary'?'':seriesMarkup()}</section>`;
        const content=section==='all'?overview+mini+specification:section==='overview'?overview:section==='dimensions'?mini:specification;
        this.view.innerHTML=`<div class="container a4k-shell${section!=='all'?' sw-series-fragment':''}" data-series-section="${escapeHtml(section)}">${content}</div>`;
        this.root.dataset.catalogSeriesId=String(node.id);
        const wrapper=this.view.querySelector('[data-a4k-product-table]');
        if(!wrapper)return;
        const table=new SeriesTable(wrapper,{api:this.api,path:node.path,fields:activeFields,page,signal,name:detail.resource.name,image,anchor,inquiryUrl:this.config.inquiryUrl,rootId:crumbs[0]?.id,categoryId:category?.id,lossSupported:activeFields.some(field=>field.key==='acf.dcr')&&activeFields.some(field=>field.key==='acf.irms')});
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
