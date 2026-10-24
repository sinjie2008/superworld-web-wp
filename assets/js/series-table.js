import { escapeHtml as esc } from './catalog-component.js';

const labels = {'acf.length':'Length (mm)','acf.width':'Width (mm)','acf.height':'Height (mm)','acf.impedance':'Impedance (Ω)','acf.dcr':'DCR (mΩ)','acf.irms':'Irms (mA)','acf.isat':'Isat (mA)','acf.inductance':'Inductance (μH)'};
export const fieldLabel = field => labels[field.key] || String(field.label || field.key).replace(/^Acf\s+/i,'').replace(/\b\w/g,letter=>letter.toUpperCase());
const display = value => value === '' || value === null || value === undefined ? '—' : esc(value);

export function seriesMarkup() {
    return `<div data-a4k-product-table><div class="a4k-table-tools"><div class="a4k-table-search"><input type="search" data-a4k-search maxlength="200" aria-label="Search specifications" placeholder="Search part number, impedance, DCR, current..."></div><button type="button" data-a4k-search-action>Search</button><button class="a4k-primary" type="button" data-a4k-inquiry disabled>Inquire Selected</button><button type="button" data-a4k-losses disabled>Analyze Losses</button></div><p>Choose the products you need, then submit an inquiry or compare their losses.</p><div class="a4k-table-wrap"><table role="table"><thead role="rowgroup"></thead><tbody role="rowgroup"></tbody></table></div><div class="a4k-table-footer"><label class="a4k-page-size">Show <select data-catalog-page-size aria-label="Parts per page">${[10,25,50,100].map(size=>`<option value="${size}">${size}</option>`).join('')}</select> entries</label><span data-catalog-page-info role="status" aria-live="polite"></span><nav class="a4k-pagination" aria-label="Product pages"><button type="button" data-catalog-prev>Previous</button><span data-catalog-page-label></span><button type="button" data-catalog-next>Next</button></nav></div><div class="a4k-compare-bar"><span><b>Selected parts:</b> <span data-a4k-selected-parts>None</span></span><button class="a4k-primary" type="button" data-a4k-inquiry disabled>Send Selected Parts to Inquiry</button></div><p data-swc-table-status role="status" aria-live="polite"></p><div data-a4k-losses-output role="status" aria-live="polite"></div></div>`;
}

export class SeriesTable {
    constructor(wrapper, context) {
        this.wrapper=wrapper;this.context=context;this.events=new AbortController();this.selected=new Map();
        this.page=context.page;this.pageSize=this.page.pagination.per_page;
        this.rows=wrapper.querySelector('tbody');this.table=wrapper.querySelector('table');
        const fields=context.fields, dimensions=['acf.length','acf.width','acf.height'];
        const electrical=fields.filter(field=>!dimensions.includes(field.key));
        this.columns=['acf.impedance',null,'acf.dcr','acf.irms'].map(key=>key?fields.find(field=>field.key===key):fields.find(field=>/test[\s_]*frequency/i.test(field.key+' '+field.label)));
        const unused=[...electrical.filter(field=>!this.columns.includes(field)),...fields.filter(field=>dimensions.includes(field.key))];
        this.columns=this.columns.map((field,index)=>field || (index===1?null:unused.shift() || null));
        this.extra=electrical.filter(field=>!this.columns.includes(field));
        this.extraColumn=this.columns.findIndex(Boolean);
        this.headings=this.columns.map((field,index)=>field?fieldLabel(field):['Specification','Test Frequency','DCR','Rated Current'][index]);
        this.table.setAttribute('aria-label',context.name+' Electrical Characteristics');
        this.table.querySelector('thead').innerHTML=`<tr role="row"><th class="a4k-select-cell" scope="col">Inquire / Losses Compare</th><th scope="col">Part Number</th>${this.headings.map(label=>`<th scope="col">${esc(label)}</th>`).join('')}<th scope="col">Download</th></tr>`;
        const options={signal:this.events.signal};
        wrapper.addEventListener('change',event=>{
            if(event.target.matches('[data-a4k-select]')){
                const part=this.page.parts.find(part=>part.id===Number(event.target.closest('tr').dataset.productId));
                if(part){
                    if(event.target.checked){
                        this.selected.set(part.id,part);
                        wrapper.dispatchEvent(new CustomEvent('superworld:selection',{bubbles:true,detail:{items:[{id:part.id,sku:part.sku,path:this.context.path,categoryId:this.context.categoryId}],selected:true}}));
                    }else this.selected.delete(part.id);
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
    syncSelection() {
        const parts=[...this.selected.values()];
        this.wrapper.querySelector('[data-a4k-selected-parts]').textContent=parts.map(part=>part.sku).join(', ') || 'None';
        this.wrapper.querySelectorAll('[data-a4k-inquiry]').forEach(button=>button.disabled=!parts.length);
        this.wrapper.querySelector('[data-a4k-losses]').disabled=!parts.length || !this.context.lossSupported;
    }
    syncPagination(busy=false) {
        const {page,per_page:perPage,total,last_page:lastPage}=this.page.pagination;
        const start=total?(page-1)*perPage+1:0,end=total?Math.min(start+this.page.parts.length-1,total):0;
        this.wrapper.querySelector('[data-catalog-page-info]').textContent=`Showing ${start} to ${end} of ${total} entries`;
        this.wrapper.querySelector('[data-catalog-page-label]').textContent=`Page ${page} of ${lastPage}`;
        this.wrapper.querySelector('[data-catalog-prev]').disabled=busy||page<=1;
        this.wrapper.querySelector('[data-catalog-next]').disabled=busy||page>=lastPage;
    }
    paint(page) {
        this.page=page;
        this.rows.innerHTML=page.parts.length?page.parts.map(part=>`<tr role="row" data-a4k-row data-product-id="${part.id}" data-product-sku="${esc(part.sku)}"><td role="cell" class="a4k-select-cell"><input type="checkbox" data-a4k-select aria-label="Select ${esc(part.sku)} for inquiry or loss analysis"${this.selected.has(part.id)?' checked':''}></td><td role="cell" data-label="Product"><img class="a4k-part-image" src="${esc(this.context.image)}" alt="" width="80" height="80"><a class="a4k-part-link" href="#${esc(this.context.anchor)}">${esc(part.sku || part.name)}</a></td>${this.columns.map((field,index)=>`<td role="cell" data-label="${esc(this.headings[index])}"${field?` data-product-field="${esc(field.key)}"`:''}><span class="a4k-cell-value">${field?display(part.values[field.key]):'—'}${index===this.extraColumn?this.extra.map(extra=>`<br><small data-product-field="${esc(extra.key)}">${esc(fieldLabel(extra))}: ${display(part.values[extra.key])}</small>`).join(''):''}</span></td>`).join('')}<td role="cell" data-label="Download"><span class="button small" aria-disabled="true" title="No specification download is available from the API">PDF</span></td></tr>`).join(''):'<tr role="row" data-a4k-empty><td role="cell" colspan="7">No matching parts.</td></tr>';
        this.syncSelection();this.syncPagination();
    }
    async load(page) {
        clearTimeout(this.timer);
        if(this.context.signal.aborted || this.events.signal.aborted)return;
        this.pending?.abort();const controller=this.pending=new AbortController();
        const abort=()=>controller.abort();this.context.signal.addEventListener('abort',abort,{once:true});
        this.rows.setAttribute('aria-busy','true');this.syncPagination(true);
        const status=this.wrapper.querySelector('[data-swc-table-status]');status.setAttribute('role','status');status.textContent='';
        try {
            const data=await this.context.api.parts(this.context.path,{signal:controller.signal,page,perPage:this.pageSize,search:this.wrapper.querySelector('[data-a4k-search]').value.trim()});
            if(!controller.signal.aborted && !this.context.signal.aborted && this.pending===controller)this.paint(data);
        } catch(error) {
            if(controller.signal.aborted)return;
            this.pageSize=this.page.pagination.per_page;this.wrapper.querySelector('[data-catalog-page-size]').value=String(this.pageSize);
            status.setAttribute('role','alert');status.textContent='Product data is unavailable. The previous results are retained. Please try again.';
        } finally {
            this.context.signal.removeEventListener('abort',abort);
            if(this.pending===controller){this.rows.removeAttribute('aria-busy');this.syncPagination();}
        }
    }
    inquire() {
        if(!this.selected.size)return;
        const url=new URL(this.context.inquiryUrl,location.href);
        for(const key of ['series','root','category','inquiry','sku'])url.searchParams.delete(key);
        url.searchParams.set('series',this.context.path);
        if(this.context.rootId)url.searchParams.set('root',String(this.context.rootId));
        if(this.context.categoryId)url.searchParams.append('category',String(this.context.categoryId));
        this.selected.forEach(part=>{url.searchParams.append('inquiry',String(part.id));url.searchParams.append('sku',part.sku);});
        if(this.wrapper.dispatchEvent(new CustomEvent('superworld:inquiry',{bubbles:true,cancelable:true,detail:{url:url.href}})))location.assign(url.href);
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
    destroy(){this.events.abort();this.pending?.abort();clearTimeout(this.timer);}
}
