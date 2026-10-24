import { SpecificationSearchApplication } from './spec-search/app.js';
import { ApiDataProvider, SpecificationSearchDataService } from './spec-search/data-service.js';
import { SpecificationSearchDom } from './spec-search/dom.js';
import { SpecificationSearchState } from './spec-search/state.js';
import { SpecificationSearchQuery } from './spec-search/query.js';
import { CatalogTreeStore } from './product-catalog.js';
import { CatalogApi } from './catalog-api.js';

export class SpecificationComponent {
    constructor(root, config) {
        this.root=root;this.config=config;
        this.events=new AbortController();
        const activateLink=event=>{
            const link=event.target.closest('a[data-swc-series]');
            if(!link || !root.contains(link))return;
            const url=new URL(link.href,location.href);
            if(url.origin!==location.origin || url.pathname!==location.pathname)return;
            const path=url.searchParams.get(config.catalogQueryKey);
            if(!path)return;
            url.search=location.search;
            url.searchParams.set(config.catalogQueryKey,path);
            link.href=url.href;
        };
        for(const type of ['click','auxclick','contextmenu'])root.addEventListener(type,activateLink,{signal:this.events.signal});
        const state=new SpecificationSearchState();
        const dom=new SpecificationSearchDom(document,root,root.id);
        const query=new SpecificationSearchQuery(state,window,config);
        const provider=new ApiDataProvider({...config,dataSource:'api'},window,window.fetch.bind(window));
        const dataService=new SpecificationSearchDataService(provider,new CatalogTreeStore(new CatalogApi(config.urls)));
        this.application=new SpecificationSearchApplication({config:{...config,dataSource:'api',defaultRootId:1},window,document,state,dom,query,provider,dataService});
        this.application.initialize();
        root.dataset.swReady='spec';
    }
    destroy(){this.events.abort();this.application.destroy();}
}
