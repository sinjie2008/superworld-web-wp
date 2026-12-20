(() => {
  'use strict';
  if (window.__superworldEditorialReady) return;
  window.__superworldEditorialReady = true;
  const config = window.SuperworldWebsite || {};
  const websitePath = new URL(config.baseUrl || '/superworld-wp-pro/', location.href).pathname.replace(/\/$/, '');
  function unavailableDownloads(root = document) {
    const links = root.matches?.('a[href]') ? [root] : [...root.querySelectorAll?.('a[href]') || []];
    for (const link of links) {
      let url; try { url = new URL(link.getAttribute('href'), location.href); } catch { continue; }
      if (url.origin !== location.origin || !url.pathname.startsWith(`${websitePath}/downloads/`)) continue;
      link.removeAttribute('href'); link.removeAttribute('download');
      link.setAttribute('aria-disabled', 'true'); link.setAttribute('tabindex', '-1');
      link.title = 'The official document is currently unavailable.';
      link.classList.add('sw-download-unavailable');
    }
  }
  const categoryFromUrl = () => {
    const category = new URLSearchParams(location.search).get('category');
    return ['office', 'agent', 'distributor'].includes(category) ? category : 'all';
  };
  const isPaginationKey = name => name === 'page' || name === 'sw_page' || name.startsWith('e-page-');
  function prepareFilters(form) {
    if (form.dataset.swEditorialReady) return;
    form.dataset.swEditorialReady = 'true';
    const owned = new Set([...form.elements].map(element => element.name).filter(Boolean));
    owned.add('page');
    owned.add('sw_page');
    for (const [name, value] of new URLSearchParams(location.search)) {
      if (owned.has(name) || isPaginationKey(name)) continue;
      const input = document.createElement('input');
      input.type = 'hidden'; input.name = name; input.value = value;
      input.dataset.swPreservedQuery = 'true'; form.append(input);
    }
    const reset = form.querySelector('[data-sw-editorial-reset]');
    if (reset) {
      const target = new URL(reset.href, location.href);
      for (const [name, value] of new URLSearchParams(location.search)) {
        if (!owned.has(name) && !isPaginationKey(name) && !target.searchParams.has(name)) target.searchParams.append(name, value);
      }
      [...target.searchParams.keys()].filter(isPaginationKey).forEach(name => target.searchParams.delete(name));
      reset.href = target.href;
    }
    const resetPagination = () => {
      [...form.elements].filter(element => isPaginationKey(element.name || '')).forEach(element => { element.disabled = true; });
    };
    form.querySelectorAll('select').forEach(select => select.addEventListener('change', () => {
      resetPagination();
      if (form.requestSubmit) form.requestSubmit(); else form.submit();
    }));
    form.addEventListener('submit', () => {
      resetPagination();
    });
  }
  function prepareEditorialNavigation() {
    document.querySelectorAll('.news-page .anchor-nav-track').forEach(track => {
      if (track.dataset.swEditorialNavigationReady) return;
      track.dataset.swEditorialNavigationReady = 'true';
      const reveal = (link = track.querySelector('[aria-current="page"], .is-active')) => {
        if (!link || track.scrollWidth <= track.clientWidth) return;
        const bounds = link.getBoundingClientRect();
        const viewport = track.getBoundingClientRect();
        const delta = bounds.left + bounds.width / 2 - viewport.left - viewport.width / 2;
        if (Math.abs(delta) > 1) track.scrollBy({ left: delta, behavior: 'instant' });
      };
      let frame = 0;
      window.addEventListener('resize', () => {
        window.cancelAnimationFrame(frame);
        frame = window.requestAnimationFrame(() => reveal());
      }, { passive: true });
      track.addEventListener('focusin', event => {
        const link = event.target.closest('a');
        if (link) reveal(link);
      });
      window.requestAnimationFrame(() => reveal());
      document.fonts?.ready.then(() => reveal());
    });
  }
  function prepareDirectory(root) {
    if (root.dataset.swDirectoryReady) return;
    root.dataset.swDirectoryReady = 'true';
    const buttons = [...root.querySelectorAll('[data-location-filter]')];
    const cards = [...root.querySelectorAll('[data-location-groups] .location-card')];
    const groups = [...root.querySelectorAll('[data-location-group]')];
    const search = root.querySelector('[data-location-search]');
    const empty = root.querySelector('[data-location-empty]');
    let active = categoryFromUrl();
    const render = () => {
      const query = (search?.value || '').trim().toLowerCase();
      let count = 0;
      for (const card of cards) {
        const shown = (active === 'all' || card.dataset.locationType === active) && (!query || card.textContent.toLowerCase().includes(query));
        card.hidden = !shown; if (shown) count++;
      }
      groups.forEach(group => { group.hidden = ![...group.querySelectorAll('.location-card')].some(card => !card.hidden); });
      if (empty) empty.hidden = count !== 0;
      buttons.forEach(button => { const selected = button.dataset.locationFilter === active; button.classList.toggle('is-active', selected); button.setAttribute('aria-pressed', String(selected)); });
    };
    search?.addEventListener('input', render);
    buttons.forEach(button => button.addEventListener('click', () => {
      active = button.dataset.locationFilter;
      const url = new URL(location.href);
      if (active === 'all') url.searchParams.delete('category'); else url.searchParams.set('category', active);
      history.pushState({}, '', url); render();
    }));
    root.querySelector('[data-location-reset]')?.addEventListener('click', event => {
      event.preventDefault(); active = 'all'; if (search) search.value = '';
      const url = new URL(location.href); url.searchParams.delete('category'); history.pushState({}, '', url); render();
    });
    window.addEventListener('popstate', () => { active = categoryFromUrl(); render(); });
    render();
  }
  function prepareSupportLocations() {
    const grid = document.querySelector('[data-support-location-grid]');
    const previous = document.querySelector('[data-support-location-prev]');
    const next = document.querySelector('[data-support-location-next]');
    if (!grid || !previous || !next || grid.dataset.swSupportLocationsReady) return;
    grid.dataset.swSupportLocationsReady = 'true';
    if (!grid.hasAttribute('tabindex')) grid.tabIndex = 0;
    const cards = [...grid.querySelectorAll('[data-support-location-card]')];
    const section = grid.closest('.support-locations');
    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
    let timer = 0;
    let hoverPaused = false;
    let focusPaused = false;
    const metrics = () => {
      const card = cards[0];
      const gap = parseFloat(getComputedStyle(grid).columnGap) || 0;
      const step = (card?.getBoundingClientRect().width || grid.clientWidth) + gap;
      const visible = Math.max(1, Math.round((grid.clientWidth + gap) / Math.max(1, step)));
      const maxScroll = Math.max(0, grid.scrollWidth - grid.clientWidth);
      return { step, visible, maxScroll };
    };
    const updateControls = () => {
      const { maxScroll } = metrics();
      previous.disabled = grid.scrollLeft <= 2;
      next.disabled = grid.scrollLeft >= maxScroll - 2;
    };
    const move = direction => {
      if (!grid.isConnected) return;
      const { step, maxScroll } = metrics();
      const atStart = grid.scrollLeft <= 2;
      const atEnd = grid.scrollLeft >= maxScroll - 2;
      if (direction > 0 && atEnd) { grid.scrollTo({ left: 0, behavior: 'smooth' }); return; }
      if (direction < 0 && atStart) { grid.scrollTo({ left: maxScroll, behavior: 'smooth' }); return; }
      grid.scrollBy({ left: step * direction, behavior: 'smooth' });
    };
    const stopAuto = () => { window.clearInterval(timer); timer = 0; };
    const startAuto = () => {
      stopAuto();
      if (reducedMotion || hoverPaused || focusPaused || document.hidden || cards.length < 2) return;
      timer = window.setInterval(() => move(1), 4500);
    };
    const resetAuto = () => { stopAuto(); startAuto(); };
    const onScroll = () => window.requestAnimationFrame(updateControls);
    const onResize = () => { updateControls(); resetAuto(); };
    const onPointerEnter = () => { hoverPaused = true; stopAuto(); };
    const onPointerLeave = () => { hoverPaused = false; startAuto(); };
    const onFocusIn = () => { focusPaused = true; stopAuto(); };
    const onFocusOut = event => {
      if (section?.contains(event.relatedTarget)) return;
      focusPaused = false;
      startAuto();
    };
    const onVisibilityChange = () => { if (document.hidden) stopAuto(); else startAuto(); };
    previous.addEventListener('click', () => { move(-1); resetAuto(); });
    next.addEventListener('click', () => { move(1); resetAuto(); });
    grid.addEventListener('scroll', onScroll, { passive: true });
    section?.addEventListener('pointerenter', onPointerEnter);
    section?.addEventListener('pointerleave', onPointerLeave);
    section?.addEventListener('focusin', onFocusIn);
    section?.addEventListener('focusout', onFocusOut);
    document.addEventListener('visibilitychange', onVisibilityChange);
    window.addEventListener('resize', onResize, { passive: true });
    updateControls();
    startAuto();
  }
  function prepareAutomotive(root) {
    if (config.path !== '/applications/automotive' || root.dataset.swAutomotiveReady) return;
    root.dataset.swAutomotiveReady = 'true';
    const setCard = (card, open) => {
      const panel = card.querySelector('.subapp-panel');
      card.classList.toggle('is-open', open); panel?.classList.toggle('is-open', open);
      if (panel) panel.hidden = !open;
      card.querySelector('.subapp-trigger')?.setAttribute('aria-expanded', String(open));
      const icon = card.querySelector('.accordion-icon'); if (icon) icon.textContent = open ? '−' : '+';
    };
    const showChip = (row, selected) => {
      row.querySelectorAll('.series-chip').forEach(chip => { const active = chip === selected; chip.classList.toggle('is-active', active); chip.setAttribute('aria-expanded', String(active)); });
      const detail = row.querySelector('.series-detail'); if (detail) detail.hidden = !selected;
      if (root.hasAttribute('data-sw-application-rules')) {
        row.dispatchEvent(new CustomEvent('superworld:application-series', {bubbles:true,detail:{chip:selected, detail}}));
      }
    };
    const params = new URLSearchParams(location.search);
    const application = params.get('application');
    const card = application && document.getElementById(`automotive-${application}`);
    const valid = card && root.contains(card) && card.matches('.subapp-card');
    if (valid) {
      root.querySelectorAll('.subapp-card').forEach(item => setCard(item, item === card));
      requestAnimationFrame(() => card.scrollIntoView({ behavior: 'instant', block: 'start' }));
    }
    if (params.has('system') || (application && !valid)) {
      params.delete('system'); if (application && !valid) params.delete('application');
      const url = new URL(location.href); url.search = params.toString(); history.replaceState({}, '', url);
    }
    root.addEventListener('pointerover', event => { const chip = event.target.closest('.series-chip'); if (chip) showChip(chip.closest('.mapping-row'), chip); });
    root.addEventListener('pointerout', event => { const row = event.target.closest('.mapping-row'); if (row && !row.contains(event.relatedTarget)) showChip(row, row.querySelector('.series-chip.is-selected')); });
    root.addEventListener('focusin', event => { const chip = event.target.closest('.series-chip'); if (chip) showChip(chip.closest('.mapping-row'), chip); });
    root.addEventListener('focusout', event => { const row = event.target.closest('.mapping-row'); if (row && !row.contains(event.relatedTarget)) showChip(row, row.querySelector('.series-chip.is-selected')); });
    root.addEventListener('click', event => {
      const chip = event.target.closest('.series-chip');
      if (chip) { const row = chip.closest('.mapping-row'); const selected = !chip.classList.contains('is-selected'); row.querySelectorAll('.series-chip').forEach(item => item.classList.remove('is-selected')); if (selected) chip.classList.add('is-selected'); showChip(row, selected ? chip : null); return; }
      const hotspot = event.target.closest('[data-open-card]');
      if (hotspot) { event.preventDefault(); const item = document.getElementById(hotspot.dataset.openCard); if (item && root.contains(item)) { setCard(item, true); item.scrollIntoView({ behavior: 'smooth', block: 'start' }); } return; }
      const toggle = event.target.closest('.subapp-trigger,.accordion-icon');
      if (toggle) { event.preventDefault(); const item = toggle.closest('.subapp-card'); if (item) setCard(item, !item.classList.contains('is-open')); return; }
      const all = event.target.closest('.show-all-btn,.collapse-all-btn');
      if (all) all.closest('.system-panel')?.querySelectorAll('.subapp-card').forEach(item => setCard(item, all.classList.contains('show-all-btn')));
    });
  }
  function initialize() {
    unavailableDownloads();
    document.querySelectorAll('[data-language]').forEach(button => {
      const current = button.dataset.language === 'English';
      button.disabled = true;
      button.setAttribute('aria-disabled', 'true');
      button.setAttribute('aria-label', `${button.dataset.language} (${current ? 'current language' : 'unavailable'})`);
      if (current) button.setAttribute('aria-current', 'true');
      button.title = current ? 'Current language' : 'This translation is unavailable.';
    });
    document.querySelectorAll('[data-sw-editorial-filters]').forEach(prepareFilters);
    prepareEditorialNavigation();
    document.querySelectorAll('.locations-directory').forEach(prepareDirectory);
    prepareSupportLocations();
    const automotive = document.getElementById('systemTabsRoot'); if (automotive) prepareAutomotive(automotive);
    const reference = new URLSearchParams(location.search).get('reference');
    if (reference) document.querySelectorAll('[data-sw-confirmation-reference]').forEach(element => { element.textContent = reference; });
  }
  document.addEventListener('superworld:form-submitted', event => {
    const reference = event.detail?.reference;
    if (!reference) return;
    const base = (config.baseUrl || '/superworld-wp-pro').replace(/\/$/, '');
    location.assign(`${base}/thank-you/?reference=${encodeURIComponent(String(reference))}`);
  });
  document.addEventListener('click', event => {
    if (event.target.closest('.sw-download-unavailable')) { event.preventDefault(); event.stopImmediatePropagation(); }
  }, true);
  new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(node => {
    if (node.nodeType === 1) unavailableDownloads(node);
  }))).observe(document.documentElement, {childList: true, subtree: true});
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, { once: true }); else initialize();
  window.addEventListener('elementor/frontend/init', initialize);
})();
