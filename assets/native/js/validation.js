(function () {
  'use strict';
  window.SuperworldNativeWidgets.register('swc-ew-validation', (root, context) => {
    const shell = root.querySelector('.swc-ew-validation__inner');
    const tabs = [...root.querySelectorAll('[data-tab]')];
    const panels = [...root.querySelectorAll('[data-panel]')];
    if (!shell || !tabs.length || !panels.length) return () => {};
    const state = new Map(panels.map((panel) => [panel.dataset.panel, 0]));
    let activeKey = tabs[0].dataset.tab;
    let timer = 0;
    let paused = false;
    let interacting = false;
    const interval = Math.max(1500, Number(shell.dataset.interval) || 4500);
    const getPanel = (key) => panels.find((panel) => panel.dataset.panel === key);
    const updateSlide = (panel, index) => {
      const content = [...panel.querySelectorAll('.swc-ew-validation__slide')];
      const visuals = [...panel.querySelectorAll('.swc-ew-validation__visual-slide')];
      if (!content.length) return;
      const selected = (index + content.length) % content.length;
      state.set(panel.dataset.panel, selected);
      content.forEach((slide, i) => { const on = i === selected; slide.hidden = !on; slide.classList.toggle('is-active', on); });
      visuals.forEach((slide) => { slide.hidden = false; });
      const track = panel.querySelector('.swc-ew-validation__track');
      if (track) track.style.transform = `translateX(-${selected * 100}%)`;
      panel.querySelectorAll('[data-dot]').forEach((dot) => dot.setAttribute('aria-current', String(Number(dot.dataset.dot) === selected)));
      panel.querySelectorAll('[data-go]').forEach((button) => button.classList.toggle('is-active', Number(button.dataset.go) === selected));
    };
    const setTab = (key, reset = false) => {
      const panel = getPanel(key);
      if (!panel) return;
      activeKey = key;
      tabs.forEach((button) => { const on = button.dataset.tab === key; button.classList.toggle('is-active', on); button.setAttribute('aria-selected', String(on)); button.tabIndex = on ? 0 : -1; });
      panels.forEach((node) => { const on = node === panel; node.hidden = !on; node.classList.toggle('is-active', on); });
      updateSlide(panel, reset ? 0 : state.get(key) || 0);
    };
    const stop = () => { clearInterval(timer); timer = 0; };
    const start = () => {
      stop();
      if (paused || interacting || shell.dataset.autoplay !== 'yes' || document.hidden) return;
      timer = window.setInterval(() => {
        const panel = getPanel(activeKey);
        if (!panel) return;
        const index = state.get(activeKey) || 0;
        if (index < panel.querySelectorAll('.swc-ew-validation__slide').length - 1) updateSlide(panel, index + 1);
        else { const i = tabs.findIndex((button) => button.dataset.tab === activeKey); setTab(tabs[(i + 1) % tabs.length].dataset.tab, true); }
      }, interval);
    };
    context.on(shell, 'click', (event) => {
      const tab = event.target.closest('[data-tab]');
      if (tab) setTab(tab.dataset.tab, true);
      const panel = event.target.closest('[data-panel]');
      if (panel) {
        const current = state.get(panel.dataset.panel) || 0;
        if (event.target.closest('[data-dot]')) updateSlide(panel, Number(event.target.closest('[data-dot]').dataset.dot));
        if (event.target.closest('[data-prev]')) updateSlide(panel, current - 1);
        if (event.target.closest('[data-next]')) updateSlide(panel, current + 1);
        if (event.target.closest('[data-go]')) updateSlide(panel, Number(event.target.closest('[data-go]').dataset.go));
        const pause = event.target.closest('[data-pause]');
        if (pause) { paused = !paused; pause.textContent = paused ? 'Play' : 'Pause'; pause.setAttribute('aria-label', paused ? 'Resume autoplay' : 'Pause autoplay'); }
      }
      start();
    });
    context.on(shell, 'keydown', (event) => {
      const route = event.target.closest('[data-go]');
      if (route && (event.key === 'Enter' || event.key === ' ')) {
        event.preventDefault();
        const panel = route.closest('[data-panel]');
        if (panel) updateSlide(panel, Number(route.dataset.go));
        start();
        return;
      }
      const tab = event.target.closest('[role=tab]');
      if (!tab || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
      event.preventDefault();
      const index = tabs.indexOf(tab);
      const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length;
      tabs[next].focus(); setTab(tabs[next].dataset.tab, true); start();
    });
    context.on(shell, 'pointerenter', () => { interacting = true; stop(); });
    context.on(shell, 'pointerleave', () => { interacting = false; start(); });
    context.on(shell, 'focusin', () => { interacting = true; stop(); });
    context.on(shell, 'focusout', (event) => { if (!shell.contains(event.relatedTarget)) { interacting = false; start(); } });
    context.on(document, 'visibilitychange', start);
    setTab(activeKey); start();
    return () => { stop(); };
  });
})();
