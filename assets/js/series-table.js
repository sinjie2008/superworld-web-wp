import { escapeHtml as esc, headingMarkup } from './catalog-component.js';

const labels = {'acf.length':'Length (mm)','acf.width':'Width (mm)','acf.height':'Height (mm)','acf.impedance':'Impedance (Ω)','acf.dcr':'DCR (mΩ)','acf.irms':'Irms (mA)','acf.isat':'Isat (mA)','acf.inductance':'Inductance (μH)'};
export const fieldLabel = field => labels[field.key] || String(field.label || field.key).replace(/^Acf\s+/i,'').replace(/\b\w/g,letter=>letter.toUpperCase());
const display = value => value === '' || value === null || value === undefined ? '—' : esc(value);
const mediaAlias = /^__library__\/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\/[^/\\\u0000-\u001f]+$/i;
const pdfType = /^application\/pdf$/i;
const pdfExtension = /\.pdf$/i;

export function pdfMediaAsset(source, key, requireDetails = false) {
    const reference = source?.media?.[key];
    if (typeof reference !== 'string') return null;
    let url;
    try { url = new URL(reference, location.href); } catch { return null; }
    if (!['http:', 'https:'].includes(url.protocol) || url.username || url.password) return null;
    const synchronized = /\/superworld-catalog\/(?:production|staging)\/pdf\/(?:series|products|categories|banners|applications)\/[a-f0-9]{24}\/[a-f0-9]{64}\.pdf$/.test(url.pathname) && !url.search && !url.hash;
    if (!synchronized && !url.pathname.endsWith('/api/media/public.php')) return null;
    const parameters = [...url.searchParams.entries()];
    if (!synchronized && (parameters.length !== 1 || parameters[0][0] !== 'path' || !mediaAlias.test(parameters[0][1]))) return null;
    const storedName = (synchronized ? url.pathname : parameters[0][1]).split('/').at(-1);
    const hasDetails = Object.prototype.hasOwnProperty.call(source || {}, 'mediaDetails');
    const details = hasDetails
        ? (Object.prototype.hasOwnProperty.call(source.mediaDetails || {}, key) ? source.mediaDetails[key] : null)
        : (requireDetails ? null : undefined);
    if (details === null) return null;
    const mimeType = typeof details?.mimeType === 'string' ? details.mimeType.trim() : '';
    if (mimeType ? !pdfType.test(mimeType) : !pdfExtension.test(storedName)) return null;
    const label = typeof details?.filename === 'string' ? details.filename.trim() : '';
    let filename = label && !/[\/\\\u0000-\u001f\u007f]/.test(label) ? label : storedName;
    if (!pdfExtension.test(filename)) filename = filename.replace(/\.[^.]+$/, '') + '.pdf';
    return { url: url.href, filename };
}

function partPdfAssets(part, fields, requireDetails) {
    const assets = [];
    for (const field of fields || []) {
        if (field.type !== 'file' || field.public === false) continue;
        const asset = pdfMediaAsset(part, field.key, requireDetails);
        if (asset && !assets.some(item => item.url === asset.url)) assets.push(asset);
    }
    return assets;
}

function fullGroupPdfCount(facets) {
    const candidates = [facets?.validPdfCount, ...(Array.isArray(facets?.facets) ? facets.facets.map(facet => facet.validPdfCount) : [])];
    const counts = candidates.map(Number).filter(value => Number.isInteger(value) && value >= 0);
    return counts.length ? Math.max(...counts) : 0;
}

export function seriesMarkup() {
    return `<div data-a4k-product-table><div class="a4k-table-tools"><div class="a4k-table-search"><input type="search" data-a4k-search maxlength="200" aria-label="Search specifications" placeholder="Search part number, impedance, DCR, current..."></div><button type="button" data-a4k-search-action>Search</button><button class="a4k-primary" type="button" data-a4k-inquiry disabled>Inquire Selected</button><button type="button" data-a4k-losses disabled>Analyze Losses</button></div><p>Choose the products you need, then submit an inquiry or compare their losses.</p><div class="a4k-table-wrap"><table role="table"><thead role="rowgroup"></thead><tbody role="rowgroup"></tbody></table></div><div class="a4k-table-footer"><label class="a4k-page-size">Show <select data-catalog-page-size aria-label="Parts per page">${[10,25,50,100].map(size=>`<option value="${size}">${size}</option>`).join('')}</select> entries</label><span data-catalog-page-info role="status" aria-live="polite"></span><nav class="a4k-pagination" aria-label="Product pages"><button type="button" data-catalog-prev>Previous</button><span data-catalog-page-label></span><button type="button" data-catalog-next>Next</button></nav></div><div class="a4k-compare-bar"><span><b>Selected parts:</b> <span data-a4k-selected-parts>None</span></span><button class="a4k-primary" type="button" data-a4k-inquiry disabled>Send Selected Parts to Inquiry</button></div><p data-swc-table-status role="status" aria-live="polite"></p><div data-a4k-losses-output role="status" aria-live="polite"></div></div>`;
}

export class SeriesTable {
    constructor(wrapper, context) {
        this.wrapper=wrapper;this.context=context;this.events=new AbortController();this.selected=new Map();
        this.filters = new Map();
        this.page=context.page;this.pageSize=this.page.pagination.per_page;
        this.rows=wrapper.querySelector('tbody');this.table=wrapper.querySelector('table');
        this.seriesPdf=context.showDimensions===true?pdfMediaAsset(context.series,'series_product_spec'):null;
        this.hasPartDownloads=context.showDimensions===true && (fullGroupPdfCount(context.facets)>0
            || this.page.parts.some(part=>partPdfAssets(part,context.allFields,context.series?.mediaDetails!==undefined).length>0));
        this.hasDownloadColumn=context.showDimensions!==true || Boolean(this.seriesPdf) || this.hasPartDownloads;
        if (context.combinedSources) {
            this.hasDownloadColumn = [...context.combinedSources.values()].some(source =>
                pdfMediaAsset(source.detail, 'series_product_spec') || fullGroupPdfCount(source.facets) > 0
                || source.detail.fields.some(field => field.type === 'file' && field.public !== false));
        }
        const fields=context.fields, dimensions=['acf.length','acf.width','acf.height'];
        const electrical=fields.filter(field=>!dimensions.includes(field.key));
        if (context.combinedSources && context.showDimensions !== true) {
            this.columns = electrical;
            this.extra = [];
        } else if (context.combinedSources || (context.showFilters && context.showDimensions === true)) {
            // The native catalog follows the public API's field order.
            this.columns = fields;
            this.extra = [];
        } else if (context.showDimensions === true) {
            const byKey = new Map(fields.map(field=>[field.key,field]));
            const dimensionFields = dimensions.map(key=>byKey.get(key)).filter(Boolean);
            const frequency = electrical.find(field=>/test[\s_]*frequency/i.test(field.key+' '+field.label));
            const preferred = ['acf.impedance','acf.inductance','acf.dcr','acf.dcr_typ','acf.irms','acf.isat','acf.power','acf.insertion_loss'];
            const orderedElectrical = preferred.map(key=>byKey.get(key)).filter(Boolean);
            const remaining = electrical.filter(field=>!orderedElectrical.includes(field));
            if (frequency && !orderedElectrical.includes(frequency)) {
                const impedanceIndex = orderedElectrical.findIndex(field=>field.key==='acf.impedance');
                orderedElectrical.splice(impedanceIndex < 0 ? 0 : impedanceIndex + 1, 0, frequency);
            }
            this.columns = [...dimensionFields,...orderedElectrical,...remaining];
            this.extra = [];
        } else {
            this.columns=['acf.impedance',null,'acf.dcr','acf.irms'].map(key=>key?fields.find(field=>field.key===key):fields.find(field=>/test[\s_]*frequency/i.test(field.key+' '+field.label)));
            const unused=[...electrical.filter(field=>!this.columns.includes(field)),...fields.filter(field=>dimensions.includes(field.key))];
            this.columns=this.columns.map((field,index)=>field || (index===1?null:unused.shift() || null));
            this.extra=electrical.filter(field=>!this.columns.includes(field));
        }
        this.extraColumn=this.columns.findIndex(Boolean);
        this.headings=this.columns.map((field,index)=>field?fieldLabel(field):['Specification','Test Frequency','DCR','Rated Current'][index]);
        this.table.setAttribute('aria-label',context.name+(context.showDimensions === true?' Parts and Specifications':' Electrical Characteristics'));
        this.table.querySelector('thead').innerHTML=`<tr role="row"><th class="a4k-select-cell" scope="col">Inquire / Losses Compare</th><th scope="col">Part Number</th>${this.headings.map(label=>`<th scope="col">${headingMarkup(label)}</th>`).join('')}${this.hasDownloadColumn?'<th scope="col">Download</th>':''}</tr>`;
        const options={signal:this.events.signal};
        this.labels = context.labels || {};
        for (const [key, selector] of Object.entries({
            search: '[data-a4k-search-action]', inquire: '.a4k-table-tools [data-a4k-inquiry]',
            losses: '[data-a4k-losses]', send: '.a4k-compare-bar [data-a4k-inquiry]',
            previous: '[data-catalog-prev]', next: '[data-catalog-next]',
        })) {
            if (this.labels[key]) wrapper.querySelector(selector).textContent = this.labels[key];
        }
        this.bindInquiryLink(context.inquiryLink, options);
        if (context.showFilters) {
            this.table.querySelector('.a4k-select-cell').textContent = 'Select';
            const selected = document.createElement('span');
            selected.dataset.a4kSelectedParts = '';
            const help = wrapper.querySelector('.a4k-table-tools + p');
            help.className = 'a4k-selection-status';
            help.setAttribute('role', 'status');
            help.replaceChildren('Selected: ', selected);
            const action = document.createElement('a');
            action.className = 'button a4k-primary';
            action.href = context.inquiryUrl;
            action.addEventListener('click', event => {
                if (!this.selected.size || event.defaultPrevented || event.button !== 0 ||
                    event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                this.inquire();
            }, options);
            wrapper.querySelector('.a4k-compare-bar [data-a4k-inquiry]').replaceWith(action);
            const search = wrapper.querySelector('[data-a4k-search]');
            search.placeholder = 'Search part number and specifications';
            search.setAttribute('aria-label', `Search ${context.name} parts`);
            this.mountFilters();
        }
        wrapper.addEventListener('change',event=>{
            if (event.target.matches('[data-catalog-facet]')) {
                const {catalogFacet} = event.target.dataset;
                if (event.target.value === '') this.filters.delete(catalogFacet);
                else this.filters.set(catalogFacet, event.target.value);
                void this.load(1);
            }
            if(event.target.matches('[data-a4k-select]')){
                const part=this.page.parts.find(part=>part.id===Number(event.target.closest('tr').dataset.productId));
                if(part){
                    if(event.target.checked){
                        this.selected.set(part.id,part);
                        if (!context.deferCartSelection) {
                            wrapper.dispatchEvent(new CustomEvent('superworld:selection',{bubbles:true,detail:{items:[{id:part.id,sku:part.sku,path:part.newsSeriesPath || this.context.path,categoryId:this.context.combinedSources?.get(part.newsSeriesPath)?.categoryId || this.context.categoryId}],selected:true}}));
                        }
                    }else this.selected.delete(part.id);
                    if (context.deferCartSelection) wrapper.querySelector('[data-a4k-losses-output]').textContent = '';
                    this.syncSelection();
                }
            }
            if(event.target.matches('[data-catalog-page-size]')){this.pageSize=Number(event.target.value);void this.load(1);}
        },options);
        wrapper.addEventListener('input',event=>{if(event.target.matches('[data-a4k-search]')){clearTimeout(this.timer);this.timer=setTimeout(()=>void this.load(1),200);}},options);
        wrapper.addEventListener('keydown',event=>{if(event.key==='Enter' && event.target.matches('[data-a4k-search]')){event.preventDefault();void this.load(1);}},options);
        wrapper.addEventListener('click',event=>{
            const button=event.target.closest('button');if(!button||button.disabled)return;
            if(button.matches('[data-a4k-search-action]'))void this.load(1);
            if(button.matches('[data-catalog-prev]'))void this.load(this.page.pagination.page-1);
            if(button.matches('[data-catalog-next]'))void this.load(this.page.pagination.page+1);
            if(button.matches('[data-a4k-inquiry]'))this.inquire();
            if(button.matches('[data-a4k-losses]'))this.analyze();
        },options);
        this.paint(this.page);
    }
    bindInquiryLink(link, options) {
        if (!link) return;
        const authored = new URL(link.href);
        const configured = new URL(this.context.inquiryUrl, location.href);
        if (authored.origin !== configured.origin ||
            authored.pathname.replace(/\/$/, '') !== configured.pathname.replace(/\/$/, '')) return;
        this.inquiryLink = link;
        this.initialInquiryHref = authored.href;
        link.addEventListener('click',event=>{
            if (!this.selected.size || event.defaultPrevented || event.button !== 0 ||
                event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target === '_blank') return;
            event.preventDefault();
            this.inquire(this.initialInquiryHref);
        }, options);
    }
    mountFilters() {
        const details = document.createElement('details');
        details.className = 'a4k-spec-filters';
        const summary = document.createElement('summary');
        summary.textContent = 'Filter specifications';
        const grid = document.createElement('div');
        grid.className = 'a4k-spec-filter-grid';
        for (const facet of this.context.facets.facets) {
            if (facet.public === false || !this.columns.some(column => column?.key === facet.key)
                || !Array.isArray(facet.values)) continue;
            const select = document.createElement('select');
            select.dataset.catalogFacet = facet.key;
            select.add(new Option('All', ''));
            const values = new Set();
            for (const option of facet.values) {
                const bucket = option && typeof option === 'object' ? option : null;
                if (bucket?.count !== undefined && !(Number(bucket.count) > 0)) continue;
                const raw = bucket ? bucket.value ?? bucket.key : option;
                if (!['string', 'number', 'boolean'].includes(typeof raw) || String(raw).trim() === '') continue;
                const value = String(raw);
                if (values.has(value)) continue;
                values.add(value);
                select.add(new Option(bucket?.label || value, value));
            }
            if (!values.size) continue;
            const label = document.createElement('label');
            const field = this.columns.find(column => column?.key === facet.key) || facet;
            label.append(fieldLabel(field), select);
            grid.append(label);
        }
        if (grid.childElementCount) {
            details.append(summary, grid);
            this.wrapper.querySelector('.a4k-table-tools').after(details);
        }
    }
    syncSelection() {
        const parts=[...this.selected.values()];
        const names = parts.map(part => part.sku).join(', ') || 'None';
        this.wrapper.querySelectorAll('[data-a4k-selected-parts]').forEach(label => label.textContent = names);
        if (this.context.showFilters) {
            const compare = this.wrapper.querySelector('.a4k-compare-bar');
            compare.firstElementChild.textContent = parts.length ? 'Selected: ' + names : 'No parts selected';
            const action = compare.querySelector('a');
            action.textContent = parts.length ? (this.labels.inquire || 'Inquire Selected') : (this.labels.inquiry || 'Go to Inquiry');
            action.href = parts.length ? this.selectedInquiryUrl(this.context.inquiryUrl) : this.context.inquiryUrl;
            this.wrapper.querySelector('[data-a4k-losses]').hidden = !this.context.lossSupported;
        }
        this.wrapper.querySelectorAll('[data-a4k-inquiry]').forEach(button=>button.disabled=!parts.length);
        this.wrapper.querySelector('[data-a4k-losses]').disabled=!parts.length || !this.context.lossSupported;
        if (this.inquiryLink) {
            this.inquiryLink.href = parts.length ? this.selectedInquiryUrl(this.initialInquiryHref) : this.initialInquiryHref;
        }
    }
    syncPagination(busy=false) {
        const {page,per_page:perPage,total,last_page:lastPage}=this.page.pagination;
        const start=total?(page-1)*perPage+1:0,end=total?Math.min(start+this.page.parts.length-1,total):0;
        this.wrapper.querySelector('[data-catalog-page-info]').textContent=`Showing ${start} to ${end} of ${total} entries`;
        this.wrapper.querySelector('[data-catalog-page-label]').textContent=`Page ${page} of ${lastPage}`;
        this.wrapper.querySelector('[data-catalog-prev]').disabled=busy||page<=1;
        this.wrapper.querySelector('[data-catalog-next]').disabled=busy||page>=lastPage;
    }
    downloadMarkup(part) {
        if (!this.context.combinedSources && this.context.showDimensions !== true) {
            return `<td role="cell" data-label="Download"><span class="button small" aria-disabled="true" title="No specification download is available from the API">${esc(this.labels.pdf || 'PDF')}</span></td>`;
        }
        if (!this.hasDownloadColumn) return '';
        const source = this.context.combinedSources?.get(part.newsSeriesPath);
        const detail = source?.detail ?? this.context.series;
        const seriesPdf = source ? pdfMediaAsset(detail, 'series_product_spec') : this.seriesPdf;
        const partPdfs=partPdfAssets(part,source?.detail.fields ?? this.context.allFields,detail?.mediaDetails!==undefined);
        const assets=partPdfs.length?partPdfs:(seriesPdf?[seriesPdf]:[]);
        const usesSeriesFallback=partPdfs.length===0 && Boolean(seriesPdf);
        return `<td role="cell" data-label="Download">${assets.map(asset=>{
            const seriesLabel = usesSeriesFallback && !this.context.showFilters;
            const custom = seriesLabel ? this.labels.series_pdf : assets.length === 1 && this.labels.pdf;
            const label = custom || (seriesLabel ? 'Series PDF' : assets.length > 1 ? asset.filename : 'PDF');
            const accessible=usesSeriesFallback?`Download series datasheet for ${part.sku || part.name}`:`Download ${asset.filename} for ${part.sku || part.name}`;
            return `<a class="button small" href="${esc(asset.url)}" download="${esc(asset.filename)}" aria-label="${esc(custom ? custom + ': ' + accessible : accessible)}">${esc(label)}</a>`;
        }).join('')}</td>`;
    }
    paint(page) {
        this.page=page;
        const rowImage = part => {
            const image = this.context.combinedSources
                ? this.context.combinedSources.get(part.newsSeriesPath)?.image
                : this.context.image;
            return image ? `<img class="a4k-part-image" src="${esc(image)}" alt="" width="80" height="80" decoding="async">` : '';
        };
        const partLabel = this.context.showFilters ? 'Part Number' : 'Product';
        this.rows.innerHTML=page.parts.length?page.parts.map(part=>`<tr role="row" data-a4k-row data-product-id="${part.id}" data-product-sku="${esc(part.sku)}"><td role="cell" class="a4k-select-cell"><input type="checkbox" data-a4k-select aria-label="Select ${esc(part.sku)} for inquiry or loss analysis"${this.selected.has(part.id)?' checked':''}></td><td role="cell" data-label="${partLabel}">${rowImage(part)}<a class="a4k-part-link" href="${esc(this.context.combinedSources?.get(part.newsSeriesPath)?.partHref || this.context.partHref || `#${this.context.anchor}`)}">${esc(part.sku || part.name)}</a>${this.context.combinedSources ? '<br><small>' + esc(this.context.combinedSources.get(part.newsSeriesPath)?.name) + '</small>' : ''}</td>${this.columns.map((field,index)=>`<td role="cell" data-label="${esc(this.headings[index])}"${field?` data-product-field="${esc(field.key)}"`:''}><span class="a4k-cell-value">${field?display(part.values[field.key]):'—'}${index===this.extraColumn?this.extra.map(extra=>`<br><small data-product-field="${esc(extra.key)}">${esc(fieldLabel(extra))}: ${display(part.values[extra.key])}</small>`).join(''):''}</span></td>`).join('')}${this.downloadMarkup(part)}</tr>`).join(''):`<tr role="row" data-a4k-empty><td role="cell" colspan="${this.columns.length+2+(this.hasDownloadColumn?1:0)}">No matching parts.</td></tr>`;
        this.syncSelection();this.syncPagination();
    }
    async load(page, retry = true) {
        clearTimeout(this.timer);
        if(this.context.signal.aborted || this.events.signal.aborted)return;
        this.pending?.abort();const controller=this.pending=new AbortController();
        const abort=()=>controller.abort();this.context.signal.addEventListener('abort',abort,{once:true});
        this.rows.setAttribute('aria-busy','true');this.syncPagination(true);
        const status=this.wrapper.querySelector('[data-swc-table-status]');status.setAttribute('role','status');status.textContent='';
        try {
            const options = {
                signal:controller.signal,
                page,
                perPage:this.pageSize,
                search:this.wrapper.querySelector('[data-a4k-search]').value.trim(),
                filters:Object.fromEntries(this.filters),
            };
            const data=await (this.context.loadParts ? this.context.loadParts(options) : this.context.api.parts(this.context.path, options));
            if(!controller.signal.aborted && !this.context.signal.aborted && this.pending===controller)this.paint(data);
        } catch(error) {
            if(controller.signal.aborted)return;
            if(retry && error.code === 'catalog_source_changed') return this.load(page, false);
            this.pageSize=this.page.pagination.per_page;this.wrapper.querySelector('[data-catalog-page-size]').value=String(this.pageSize);
            status.setAttribute('role','alert');status.textContent='Product data is unavailable. The previous results are retained. Please try again.';
        } finally {
            this.context.signal.removeEventListener('abort',abort);
            if(this.pending===controller){this.rows.removeAttribute('aria-busy');this.syncPagination();}
        }
    }
    selectedInquiryUrl(base) {
        const url=new URL(base,location.href);
        for(const key of ['series','root','category','inquiry','sku'])url.searchParams.delete(key);
        if (!this.context.combinedSources) {
            url.searchParams.set('series',this.context.path);
            if(this.context.rootId)url.searchParams.set('root',String(this.context.rootId));
            if(this.context.categoryId)url.searchParams.append('category',String(this.context.categoryId));
        }
        this.selected.forEach(part=>{
            if (this.context.combinedSources) url.searchParams.append('series',part.newsSeriesPath);
            url.searchParams.append('inquiry',String(part.id));
            url.searchParams.append('sku',part.sku);
        });
        return url.href;
    }
    inquire(base = this.context.inquiryUrl) {
        if(!this.selected.size)return;
        const url = this.selectedInquiryUrl(base);
        if(this.wrapper.dispatchEvent(new CustomEvent('superworld:inquiry',{bubbles:true,cancelable:true,detail:{url}})))location.assign(url);
    }
    analyze() {
        if(!this.context.lossSupported)return;
        const calculations=[...this.selected.values()].map(part=>{
            const dcr=part.values['acf.dcr'],current=part.values['acf.irms'];
            return dcr===null||current===null||dcr===''||current===''||!Number.isFinite(Number(dcr))||!Number.isFinite(Number(current))
                ? `${part.sku}: unavailable` : `${part.sku}: ${((Number(current)/1000)**2*Number(dcr)).toFixed(2)} mW`;
        });
        this.wrapper.querySelector('[data-a4k-losses-output]').textContent=calculations.length?'Estimated I²R loss at rated current: '+calculations.join(' · '):'Loss analysis is unavailable for the selected parts.';
    }
    destroy(){
        this.events.abort();this.pending?.abort();clearTimeout(this.timer);
        if (this.inquiryLink) this.inquiryLink.href = this.initialInquiryHref;
    }
}
