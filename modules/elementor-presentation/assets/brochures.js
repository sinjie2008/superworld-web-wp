(() => {
    'use strict';
    const script = document.currentScript;
    const vendor = new URL('vendor/pdfjs/', script.src);
    const url = (path) => new URL(path, vendor).href;
    let modulePromise, dialog, active;
    const make = () => {
        const el = document.createElement('dialog');
        el.className = 'swn-brochure-dialog';
        el.setAttribute('aria-labelledby', 'swn-brochure-dialog-title');
        el.innerHTML = '<header class="swn-pdf-header"><h2 id="swn-brochure-dialog-title"></h2><button type="button" data-pdf-command="close" aria-label="Close PDF viewer" autofocus>Close</button></header>'
            + '<div class="swn-pdf-tools" aria-label="PDF controls"><button type="button" data-pdf-command="previous" aria-label="Previous PDF page">Prev</button><output aria-label="Current PDF page" data-pdf-number>0 / 0</output><button type="button" data-pdf-command="next" aria-label="Next PDF page">Next</button>'
            + '<button type="button" data-pdf-command="out" aria-label="Zoom out">−</button><output aria-label="Zoom level" data-pdf-zoom>100%</output><button type="button" data-pdf-command="in" aria-label="Zoom in">+</button><button type="button" data-pdf-command="full">Full screen</button><a data-pdf-download download>Download PDF</a></div>'
            + '<p class="swn-pdf-status" role="status" data-pdf-status>Loading PDF…</p><div class="swn-pdf-scroll" tabindex="0" aria-label="PDF document pages" hidden><div data-pdf-pages></div></div><a class="swn-pdf-fallback" data-pdf-fallback target="_blank" rel="noopener" hidden>Open the PDF directly</a>';
        document.body.append(el);
        return el;
    };
    const node = (selector) => dialog.querySelector(selector);
    const scrollbox = () => node('.swn-pdf-scroll');
    const report = (message) => { const n = node('[data-pdf-status]'); n.textContent = message; n.hidden = !message; };
    const update = () => {
        const ready = !!active?.pdf;
        const page = ready ? active.current : 0;
        node('[data-pdf-number]').textContent = page + ' / ' + (active?.pdf?.numPages || 0);
        node('[data-pdf-zoom]').textContent = Math.round((active?.zoom || 1) * 100) + '%';
        node('[data-pdf-command="previous"]').disabled = !ready || page <= 1;
        node('[data-pdf-command="next"]').disabled = !ready || page >= active.pdf.numPages;
        node('[data-pdf-command="out"]').disabled = !ready || active.zoom <= .6;
        node('[data-pdf-command="in"]').disabled = !ready || active.zoom >= 2;
    };
    const widthFor = (s) => Math.max(220, Math.min(900, scrollbox().clientWidth - 32)) * s.zoom;
    const render = async (s, pageNo) => {
        const item = s.pages[pageNo - 1];
        if (!item || item.running || item.canvas || s !== active || !s.pdf) return;
        const revision = s.epoch;
        item.running = true;
        let task, canvas;
        try {
            const pdfPage = await s.pdf.getPage(pageNo);
            if (s !== active || revision !== s.epoch) return;
            const basis = pdfPage.getViewport({scale:1});
            const vw = widthFor(s);
            item.el.style.aspectRatio = basis.width + '/' + basis.height;
            const viewport = pdfPage.getViewport({scale:vw / basis.width});
            const dpr = Math.min(window.devicePixelRatio || 1, 2, 2200 / viewport.width, 3000 / viewport.height);
            canvas = document.createElement('canvas');
            canvas.setAttribute('role', 'img');
            canvas.setAttribute('aria-label', 'Page ' + pageNo + ' of ' + s.pdf.numPages);
            canvas.width = Math.ceil(viewport.width * dpr);
            canvas.height = Math.ceil(viewport.height * dpr);
            task = pdfPage.render({canvas, canvasContext:canvas.getContext('2d'), viewport, transform:[dpr,0,0,dpr,0,0]});
            item.task = task;
            await task.promise;
            if (s !== active || revision !== s.epoch) return;
            item.el.append(canvas);
            item.canvas = canvas;
            item.el.dataset.rendered = 'true';
            if (pageNo === s.current) {
                clearTimeout(s.slow);
                report('');
                node('[data-pdf-fallback]').hidden = true;
            }
        } catch (e) {
            if (s === active && revision === s.epoch && e?.name !== 'RenderingCancelledException') {
                item.el.dataset.error = 'true';
                if (pageNo === s.current) {
                    clearTimeout(s.slow);
                    node('[data-pdf-fallback]').hidden = false;
                    report('This page could not be displayed. You can open or download the PDF instead.');
                }
            }
        } finally {
            if (item.task === task) item.task = null;
            item.running = false;
            if (s === active && revision !== s.epoch && Math.abs(pageNo - s.current) <= 1) void render(s,pageNo);
        }
    };
    const prune = (s) => { for (let i = 0; i < s.pages.length; i++) {
        const x = s.pages[i];
        if (!x.canvas || Math.abs(i + 1 - s.current) <= 3) continue;
        x.canvas.width = 0; x.canvas.remove(); x.canvas = null; delete x.el.dataset.rendered;
    }};
    const paint = (s) => {
        void render(s,s.current);
        if (s.current > 1) void render(s,s.current - 1);
        if (s.current < s.pdf.numPages) void render(s,s.current + 1);
        prune(s);
    };
    const go = (n) => {
        if (!active?.pdf) return;
        const s = active;
        s.current = Math.min(s.pdf.numPages,Math.max(1,n));
        const page = s.pages[s.current - 1].el;
        scrollbox().scrollTop += page.getBoundingClientRect().top - scrollbox().getBoundingClientRect().top - 10;
        update(); paint(s);
    };
    const reflow = (s) => {
        s.epoch++;
        const w = widthFor(s);
        for (const page of s.pages) {
            page.task?.cancel();
            if (page.canvas) {page.canvas.width = 0; page.canvas.remove(); page.canvas = null;}
            delete page.el.dataset.rendered;
            page.el.style.width = w + 'px';
        }
        go(s.current);
    };
    const stop = () => {
        const s = active;
        active = null;
        if (!s) return;
        if (document.fullscreenElement === dialog) document.exitFullscreen().catch(() => {});
        dialog.classList.remove('is-expanded');
        clearTimeout(s.slow);
        s.resize?.disconnect();
        for (const page of s.pages) page.task?.cancel();
        s.load?.destroy().catch(() => {});
        node('[data-pdf-pages]').replaceChildren();
        if (s.trigger?.isConnected) s.trigger.focus({preventScroll:true});
    };
    const open = async (trigger, destination) => {
        if (!dialog) {
            dialog = make();
            dialog.addEventListener('close', stop);
            dialog.addEventListener('click', (e) => {
                if (e.target === dialog) {dialog.close(); return;}
                const cmd = e.target.closest('[data-pdf-command]')?.dataset.pdfCommand;
                if (cmd === 'close') {dialog.close(); return;}
                if (cmd === 'full') {
                    if (document.fullscreenElement === dialog) {document.exitFullscreen().catch(() => {}); return;}
                    if (dialog.classList.contains('is-expanded')) {dialog.classList.remove('is-expanded'); return;}
                    const fallback = () => dialog.classList.add('is-expanded');
                    if (dialog.requestFullscreen) dialog.requestFullscreen().catch(fallback); else fallback();
                    return;
                }
                if (!active?.pdf) return;
                if (cmd === 'previous' || cmd === 'next') go(active.current + (cmd === 'next' ? 1 : -1));
                if (cmd === 'in' || cmd === 'out') {
                    active.zoom = Math.min(2,Math.max(.6,Math.round((active.zoom + (cmd === 'in' ? .2 : -.2))*10)/10));
                    reflow(active);
                }
            });
            scrollbox().addEventListener('scroll', () => {
                const s = active;
                if (!s?.pdf || s.raf) return;
                s.raf = requestAnimationFrame(() => {
                    s.raf = 0;
                    if (active !== s) return;
                    const b = scrollbox().getBoundingClientRect();
                    const y = b.top + Math.min(130,b.height*.24);
                    const viewport = scrollbox();
                    const scrolling = viewport.scrollHeight - viewport.clientHeight;
                    const atEnd = scrolling > 2 && scrolling - viewport.scrollTop < 2;
                    const i = atEnd ? s.pages.length - 1 : s.pages.findIndex(x => { const r=x.el.getBoundingClientRect();return r.top<=y && r.bottom>=y; });
                    if (i >= 0 && s.current !== i + 1) {s.current = i + 1;update();paint(s);}
                });
            }, {passive:true});
        }
        if (dialog.open) return;
        const s = {trigger,pages:[],current:1,zoom:1,epoch:0};
        active = s;
        node('#swn-brochure-dialog-title').textContent = trigger.closest('article').querySelector('h2').textContent;
        for (const k of ['download','fallback']) node('[data-pdf-'+k+']').href = destination.href;
        node('[data-pdf-download]').download = trigger.dataset.pdfName;
        node('[data-pdf-fallback]').hidden = true;
        scrollbox().hidden = true;
        report('Loading PDF…'); update(); dialog.showModal();
        s.slow = setTimeout(() => {
            if (s === active && !s.pages[s.current - 1]?.canvas) node('[data-pdf-fallback]').hidden = false;
        }, 9000);
        try {
            modulePromise ||= import(url('pdf.min.mjs')).catch(error => {modulePromise = null;throw error;});
            const pdfjs = await modulePromise;
            if (s !== active) return;
            pdfjs.GlobalWorkerOptions.workerSrc = url('pdf.worker.min.mjs');
            s.load = pdfjs.getDocument({
                url:destination.href, isEvalSupported:false, enableXfa:false,
                cMapUrl:url('cmaps/'), cMapPacked:true, standardFontDataUrl:url('standard_fonts/'),
                wasmUrl:url('wasm/'), iccUrl:url('iccs/'), disableAutoFetch:true, disableStream:true
            });
            s.pdf = await s.load.promise;
            if (s !== active) return;
            const first = (await s.pdf.getPage(1)).getViewport({scale:1});
            if (s !== active) return;
            scrollbox().hidden = false;
            const side = widthFor(s);
            const fragment = document.createDocumentFragment();
            for (let i = 1; i <= s.pdf.numPages; i++) {
                const figure = document.createElement('figure');
                figure.style.width = side + 'px';
                figure.style.aspectRatio = first.width + '/' + first.height;
                figure.dataset.pdfPage = String(i);
                s.pages.push({el:figure});
                fragment.append(figure);
            }
            node('[data-pdf-pages]').replaceChildren(fragment);
            scrollbox().scrollTop = 0;
            update();
            void render(s,1).then(() => {if (s === active) paint(s);});
            if ('ResizeObserver' in window) {
                let old = scrollbox().clientWidth;
                s.resize = new ResizeObserver(() => {
                    if (s !== active || Math.abs(old-scrollbox().clientWidth) < 2) return;
                    old=scrollbox().clientWidth; reflow(s);
                });
                s.resize.observe(scrollbox());
            }
        } catch (e) {
            if (s !== active) return;
            else {
                clearTimeout(s.slow);
                report('The preview is unavailable. You can still open or download the PDF.');
                node('[data-pdf-fallback]').hidden = false;
            }
        }
    };
    document.addEventListener('change', (event) => {
        const field = event.target;
        if (field.matches?.('[data-swn-brochure-filters] select')) field.form.requestSubmit();
    });
    document.addEventListener('click', (event) => {
        const trigger = event.target.closest?.('[data-brochure-view]');
        if (!trigger || event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey || !('HTMLDialogElement' in window)) return;
        const target = new URL(trigger.href,location.href);
        if (target.origin !== location.origin || !target.pathname.toLowerCase().endsWith('.pdf')) return;
        event.preventDefault();
        void open(trigger,target);
    });
})();
