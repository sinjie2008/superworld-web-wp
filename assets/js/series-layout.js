(() => {
  'use strict';
  if (window.__superworldSeriesNavigation) return;
  const mounted = new Map();
  const behavior = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
  function mount(main) {
    if (mounted.has(main)) return;
    const nav = main.querySelector('.a4k-section-nav');
    const wrap = main.querySelector('.a4k-section-nav-wrap');
    const enquiryLabel = () => {
      const island = main.querySelector('.elementor-widget-swc-v4-product-series [data-sw-component]');
      try { return JSON.parse(island?.dataset.config || '{}').buttonLabels?.enquiry || 'Enquiry'; }
      catch { return 'Enquiry'; }
    };
    let enquiry;
    if (nav && main.matches('.swn-catalog-presentation') && main.querySelector('#enquiry')
        && !nav.querySelector('[data-a4k-section="enquiry"]')) {
      enquiry = document.createElement('button');
      enquiry.type = 'button';
      enquiry.dataset.a4kSection = 'enquiry';
      enquiry.textContent = enquiryLabel();
      nav.append(enquiry);
    }
    const buttons = [...main.querySelectorAll('[data-a4k-section]')];
    if (!nav || !wrap || !buttons.length) return;
    const controller = new AbortController();
    const options = { signal: controller.signal };
    const header = document.querySelector('.site-header');
    let active = buttons.find(button => button.classList.contains('is-active'))?.dataset.a4kSection || 'overview';
    let frame = 0;
    const sectionFor = id => {
      const section = document.getElementById(id);
      return section && main.contains(section) && !section.hidden && section.getClientRects().length ? section : null;
    };
    const center = (button, movement = behavior()) => {
      if (!button) return;
      const viewport = nav.getBoundingClientRect();
      const bounds = button.getBoundingClientRect();
      const delta = bounds.left + bounds.width / 2 - (viewport.left + viewport.width / 2);
      nav.scrollTo({ left: nav.scrollLeft + delta, behavior: movement });
    };
    const activate = (id, shouldCenter = false) => {
      active = id;
      buttons.forEach(button => {
        const selected = button.dataset.a4kSection === id;
        button.classList.toggle('is-active', selected);
        if (selected) button.setAttribute('aria-current', 'location'); else button.removeAttribute('aria-current');
        if (selected && shouldCenter) center(button);
      });
    };
    const headerBottom = () => {
      const headerTop = header ? parseFloat(getComputedStyle(header).top) || 0 : 0;
      return (header?.offsetHeight || 0) + headerTop;
    };
    const offset = () => {
      const stickyTop = parseFloat(getComputedStyle(wrap).top) || 0;
      return Math.max(stickyTop, headerBottom()) + wrap.offsetHeight + 16;
    };
    const updateHeaderInset = () => {
      if (main.matches('.swn-catalog-presentation')) {
        wrap.style.setProperty('--swc-series-header-bottom', `${headerBottom()}px`);
      }
    };
    const go = (id, updateHash = true) => {
      const section = sectionFor(id); if (!section) return;
      window.scrollTo({ top: Math.max(0, section.getBoundingClientRect().top + window.scrollY - offset()), behavior: behavior() });
      activate(id, true);
      if (updateHash && location.hash !== '#' + id) history.replaceState(history.state, '', location.pathname + location.search + '#' + id);
    };
    nav.addEventListener('click', event => {
      const button = event.target.closest('[data-a4k-section]');
      if (button) go(button.dataset.a4kSection);
    }, options);
    nav.addEventListener('focusin', event => center(event.target.closest('[data-a4k-section]')), options);
    const refresh = () => {
      if (enquiry) {
        const label = enquiryLabel();
        if (enquiry.textContent !== label) enquiry.textContent = label;
      }
      buttons.splice(0, buttons.length, ...nav.querySelectorAll('[data-a4k-section]'));
      buttons.forEach(button => { button.hidden = !sectionFor(button.dataset.a4kSection); });
      if (!sectionFor(active)) activate('overview');
      schedule();
    };
    main.addEventListener('superworld:series-sections', refresh, options);
    main.querySelectorAll('[data-a4k-nav-step]').forEach(button => button.addEventListener('click', () => {
      nav.scrollBy({ left: Number(button.dataset.a4kNavStep) * Math.max(184, nav.clientWidth * 0.8), behavior: behavior() });
    }, options));
    const sync = () => {
      const current = buttons.map(button => sectionFor(button.dataset.a4kSection)).filter(section => section && section.getBoundingClientRect().top <= offset() + 1).at(-1);
      if (current && current.id !== active) activate(current.id, true);
    };
    const schedule = () => {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(() => { updateHeaderInset(); sync(); center(buttons.find(button => button.dataset.a4kSection === active), 'auto'); });
    };
    window.addEventListener('scroll', sync, { ...options, passive: true });
    window.addEventListener('resize', schedule, options);
    window.addEventListener('hashchange', () => { const id = decodeURIComponent(location.hash.slice(1)); if (buttons.some(button => button.dataset.a4kSection === id)) go(id, false); }, options);
    const observer = typeof ResizeObserver === 'function' ? new ResizeObserver(schedule) : null;
    observer?.observe(nav);
    if (header) observer?.observe(header);
    mounted.set(main, () => { controller.abort(); observer?.disconnect(); cancelAnimationFrame(frame); });
    updateHeaderInset();
    activate(active);
    refresh();
    const initial = decodeURIComponent(location.hash.slice(1));
    if (buttons.some(button => button.dataset.a4kSection === initial)) requestAnimationFrame(() => go(initial, false)); else schedule();
  }
  function boot() { document.querySelectorAll('.sw-series-layout').forEach(mount); }
  function cleanup() { mounted.forEach(dispose => dispose()); mounted.clear(); }
  window.__superworldSeriesNavigation = { boot, cleanup };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, { once: true }); else boot();
  window.addEventListener('pagehide', cleanup);
  window.addEventListener('pageshow', event => { if (event.persisted) boot(); });
})();
