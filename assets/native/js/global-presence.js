(function () {
  'use strict';
  window.SuperworldNativeWidgets.register('swc-ew-global-presence', (root, context) => {
    const stage = root.querySelector('.swc-ew-global-presence__map-stage');
    if (!stage) return () => {};
    const pins = [...stage.querySelectorAll('[data-company-region-pin]')];
    if (!pins.length) return () => {};
    let active = 0;
    let timer = 0;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const activate = (index) => {
      active = (index + pins.length) % pins.length;
      pins.forEach((pin, i) => {
        const selected = i === active;
        pin.classList.toggle('is-active', selected);
        pin.setAttribute('aria-pressed', String(selected));
      });
    };
    const stop = () => { window.clearInterval(timer); timer = 0; };
    const start = () => {
      stop();
      if (!reducedMotion && !document.hidden && pins.length > 1) {
        timer = window.setInterval(() => activate(active + 1), 3000);
      }
    };
    context.on(stage, 'click', (event) => {
      const pin = event.target.closest('[data-company-region-pin]');
      if (!pin || !stage.contains(pin)) return;
      activate(Number(pin.dataset.companyRegionPin));
      start();
    });
    context.on(document, 'visibilitychange', start);
    activate(0);
    start();
    return stop;
  });
})();
