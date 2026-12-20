(function () {
  'use strict';
  const id = 'swc-ew-industries';
  window.SuperworldNativeWidgets.register(id, (root, context) => {
    const layout = root.querySelector('.swc-ew-industries__layout');
    if (!layout) return () => {};
    const items = [...layout.querySelectorAll('.swc-ew-industries__item')];
    const track = layout.querySelector('.swc-ew-industries__track');
    const slides = [...layout.querySelectorAll('.swc-ew-industries__slide')];
    if (!items.length || !track || !slides.length) return () => {};
    let active = 0;
    let timer = 0;
    let paused = false;
    let disposed = false;
    let fitFrame = 0;
    const list = layout.querySelector('.swc-ew-industries__list');
    const expandedClass = 'swc-ew-industries__list--expanded';
    const fitCopy = () => {
      if (disposed || !root.isConnected || !list) return;
      // Keep the reference rows compact, expanding for extra items or overflowing copy.
      list.classList.remove(expandedClass);
      const expand = items.length > 6 || items.some((button) => {
        const bounds = button.getBoundingClientRect();
        return [...button.querySelectorAll('.swc-ew-industries__copy > *')].some((text) => {
          const rect = text.getBoundingClientRect();
          return rect.top < bounds.top + 1 || rect.bottom > bounds.bottom - 1;
        });
      });
      list.classList.toggle(expandedClass, expand);
    };
    const scheduleFit = () => {
      if (disposed) return;
      cancelAnimationFrame(fitFrame);
      fitFrame = requestAnimationFrame(fitCopy);
    };
    const sizeObserver = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(scheduleFit) : null;
    sizeObserver?.observe(layout);
    items.forEach((button) => button.querySelectorAll('.swc-ew-industries__copy > *').forEach((text) => sizeObserver?.observe(text)));
    if (document.fonts) {
      document.fonts.ready.then(scheduleFit);
      context.on(document.fonts, 'loadingdone', scheduleFit);
    }
    const interval = Math.max(1500, Number(layout.dataset.interval) || 4500);
    const render = () => {
      active = (active + items.length) % items.length;
      track.style.transform = `translateX(-${active * 100}%)`;
      items.forEach((button, index) => {
        const selected = index === active;
        button.classList.toggle('is-active', selected);
        button.setAttribute('aria-pressed', String(selected));
      });
    };
    const stop = () => { window.clearInterval(timer); timer = 0; };
    const start = () => {
      stop();
      if (!paused && layout.dataset.autoplay === 'yes' && items.length > 1) timer = window.setInterval(() => { active += 1; render(); }, interval);
    };
    context.on(layout, 'click', (event) => {
      const button = event.target.closest('.swc-ew-industries__item');
      if (!button || !layout.contains(button)) return;
      active = items.indexOf(button); render(); start();
    });
    context.on(layout, 'pointerenter', () => { paused = true; stop(); });
    context.on(layout, 'pointerleave', () => { paused = false; start(); });
    context.on(layout, 'focusin', () => { paused = true; stop(); });
    context.on(layout, 'focusout', (event) => { if (!layout.contains(event.relatedTarget)) { paused = false; start(); } });
    render(); start(); fitCopy();
    return () => { disposed = true; stop(); cancelAnimationFrame(fitFrame); sizeObserver?.disconnect(); };
  });
})();
