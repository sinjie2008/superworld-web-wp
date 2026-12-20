import { createRequire } from 'node:module';
import { readFile, writeFile, mkdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const reference=process.env.SUPERWORLD_REFERENCE || path.resolve(root,'../../../../superworld-web-design');
const referenceOrigin=process.env.SUPERWORLD_REFERENCE_ORIGIN || 'http://127.0.0.1:4173';
const require=createRequire(path.join(reference,'package.json'));
const esbuild=require('esbuild'), sass=require('sass');
const output=path.join(root,'assets/website');
const reuseAssets=process.argv.includes('--reuse-assets');
const previousAssets=reuseAssets ? JSON.parse(await readFile(path.join(output,'asset-report.json'),'utf8')) : null;
await mkdir(path.join(output,'media'),{recursive:true});
const state={cart:[],inquiryProducts:[],inquiryQueryKey:null,inquiryResolvedKey:null};
const entry=`import {pageRegistry,header,footer,pages} from ${JSON.stringify(path.join(reference,'src/app/site/pages.js'))}; import {NEWS_ARTICLES, NEWS_CATEGORIES, NEWS_GROUPS} from ${JSON.stringify(path.join(reference,'src/app/news-catalog.js'))}; export {pageRegistry,header,footer,pages,NEWS_ARTICLES,NEWS_CATEGORIES,NEWS_GROUPS};`;
const bundled=await esbuild.build({stdin:{contents:entry,resolveDir:reference,sourcefile:'page-export.js',loader:'js'},bundle:true,platform:'node',format:'esm',write:false,loader:{'.html':'text'},define:{__CATALOG_DIAGNOSTICS__:'false'}});
const mod=await import('data:text/javascript;base64,'+Buffer.from(bundled.outputFiles[0].contents).toString('base64'));
const paths=[...mod.pages.keys(),'/products/general','/products/automotive','/products/general/emc','/products/general/emc/a4k'];
const pages={};
for(const p of paths) pages[p]=mod.pageRegistry.render(p,mod.pageRegistry.slotsForPath(p,state,''));
const data={header:mod.header,footer:mod.footer,pages,news:{articles:mod.NEWS_ARTICLES,categories:mod.NEWS_CATEGORIES,groups:mod.NEWS_GROUPS}};
let css=sass.compile(path.join(reference,'src/styles.scss'),{style:'expanded',silenceDeprecations:['import','global-builtin','color-functions']}).css;
const strings=JSON.stringify(data)+'\n'+css+'\n'+await readFile(path.join(reference,'src/app/site/enhancements.js'),'utf8');
const localAssets=[...new Set([...strings.matchAll(/\/assets\/([\w.-]+\.(?:woff2|png|webp|svg|jpg|jpeg))/g)].map(x=>x[1]))];
const placeholders=[...new Set([...strings.matchAll(/https:\/\/placehold\.co\/(\d+x\d+)/g)].map(x=>x[1]).concat(['248x134','560x292','72x72','250x194','154x86']))];
const placeholderExtensions={}; const assetTypes={};
const failures=[];
for(const name of localAssets) {try {if(reuseAssets) { await readFile(path.join(output,'media',name)); continue; } const response=await fetch(new URL('/assets/'+name,referenceOrigin)); if(!response.ok) throw Error(String(response.status)); await writeFile(path.join(output,'media',name),Buffer.from(await response.arrayBuffer()));}catch(e){failures.push({asset:name,error:String(e)});}}
for (const size of placeholders) {
  try {
    let bytes,contentType;
    if(reuseAssets) {
      const previous=previousAssets.assetTypes[size];
      if(!previous || !['svg','png','jpg','webp'].includes(previous.extension)) throw Error('No verified local asset');
      bytes=await readFile(path.join(output,'media','placeholder-'+size+'.'+previous.extension));
      contentType=previous.contentType;
    } else {
      const response=await fetch('https://placehold.co/'+size,{signal:AbortSignal.timeout(10000)});
      if(!response.ok) throw Error(String(response.status));
      bytes=Buffer.from(await response.arrayBuffer()); contentType=response.headers.get('content-type');
    }
    const head=bytes.subarray(0,256).toString('utf8').trimStart();
    let extension;
    if (/^(?:<\?xml[^>]*>\s*)?<svg\b/i.test(head)) extension='svg';
    else if (bytes.subarray(0,8).equals(Buffer.from([137,80,78,71,13,10,26,10]))) extension='png';
    else if (bytes[0]===255 && bytes[1]===216 && bytes[2]===255) extension='jpg';
    else if (bytes.subarray(0,4).toString()==='RIFF' && bytes.subarray(8,12).toString()==='WEBP') extension='webp';
    else throw Error('Unrecognized image data; declared '+contentType);
    placeholderExtensions[size]=extension;
    assetTypes[size]={extension,contentType,bytes:bytes.length};
    if(!reuseAssets) await writeFile(path.join(output,'media','placeholder-'+size+'.'+extension),bytes);
  } catch(error) { failures.push({asset:'placehold.co/'+size,error:String(error)}); }
}
if(failures.length) throw Error('Asset download/type verification failed: '+JSON.stringify(failures));
function rewrite(s,assetBase='__SW_ASSET_URL__/media/'){return s.replaceAll('/assets/',assetBase).replace(/https:\/\/placehold\.co\/(\d+x\d+)/g,(_match,size)=>assetBase+'placeholder-'+size+'.'+placeholderExtensions[size]);}
await writeFile(path.join(output,'pages.json'),rewrite(JSON.stringify(data,null,2)));
const portableCss=rewrite(css,'./media/');
await writeFile(path.join(output,'website.css'),portableCss);
await writeFile(path.join(output,'asset-report.json'),JSON.stringify({localAssets,placeholders,assetTypes,reusedAssets:reuseAssets,failures},null,2));
console.log(`Built ${paths.length} page templates, ${localAssets.length} local assets, ${placeholders.length} placeholders; ${failures.length} unresolved.`);

const interactionsPath=path.join(reference,'src/app/site/interactions.js');
const enhancementsPath=path.join(reference,'src/app/site/enhancements.js');
await esbuild.build({entryPoints:[path.join(root,'assets/js/website.js')],bundle:true,format:'iife',target:'es2020',outfile:path.join(output,'website.js'),loader:{'.html':'text'},define:{__CATALOG_DIAGNOSTICS__:'false',__SW_PLACEHOLDER_EXTENSIONS__:JSON.stringify(placeholderExtensions)},plugins:[{name:'wordpress-safe-reference',setup(build){build.onResolve({filter:/^reference-(interactions|enhancements)$/},args=>({path:args.path.endsWith('interactions')?interactionsPath:enhancementsPath}));build.onLoad({filter:/[\\/]site[\\/](interactions|enhancements)\.js$/},async ({path:source})=>{let s=await readFile(source,'utf8'); if(source===interactionsPath){for(const cls of ['Inquiry','Support','Locations','NewsEventFilters','Communication'])s=s.replace(new RegExp('\\s*new '+cls+'Controller\\((?:context)?\\),?'),'');if(!s.includes('this.setupMarketCards();')) throw new Error('Reference market initializer changed'); s=s.replace('this.setupMarketCards();',''); s=s.replace('document.querySelectorAll(".anchor-nav").forEach((nav) => {','document.querySelectorAll(".anchor-nav").forEach((nav) => { if (nav.closest("[data-swc-ew], .sw-api-island, .sw-forms-island, .sw-series-layout")) return;');}else{ s=s.replaceAll('https://placehold.co/${width}x${height}', '${(window.SuperworldWebsite?.assetUrl || "")}/media/placeholder-${width}x${height}.${__SW_PLACEHOLDER_EXTENSIONS__[width+"x"+height] || "svg"}'); s=s.replace(/https:\/\/placehold\.co\/(\d+x\d+)/g, '${(window.SuperworldWebsite?.assetUrl || "")}/media/placeholder-$1.${__SW_PLACEHOLDER_EXTENSIONS__["$1"] || "svg"}'); s=s.replaceAll('/assets/brand-responsive.png', '${(window.SuperworldWebsite?.assetUrl || "")}/media/brand-responsive.png'); s=s.replaceAll('/assets/world-map.webp', "' + (window.SuperworldWebsite?.assetUrl || '') + '/media/world-map.webp"); s=s.replace('const sections = [...document.querySelectorAll("section")];', 'const sections = [...document.querySelectorAll("section")].filter(section => !section.closest("[data-swc-ew], .sw-api-island, .sw-forms-island, .sw-series-layout"));'); s=s.replace('location.pathname.split("/")', '(window.SuperworldWebsite?.path || location.pathname).split("/")'); s=s.replace('  prepareReleaseCards();','').replace('  prepareNewsCards();',''); for (const cls of ['IndustrySelector','Milestone','QualityValidation','RegionalMap','CompanyGlobalMap']) s=s.replace(new RegExp('\\s*new '+cls+'Controller\\(\\),?'),''); s=s.replace(/location\.pathname === "\/company"/g,'(window.SuperworldWebsite?.path || location.pathname) === "/company"').replace(/location\.pathname !== "\/company"/g,'(window.SuperworldWebsite?.path || location.pathname) !== "/company"'); }
return {contents:s,loader:'js'};});}}]});
