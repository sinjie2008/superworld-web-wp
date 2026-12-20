(function () {
  'use strict';
  window.SuperworldNativeWidgets.register('swc-ew-locations', (root, context) => {
    const map = root.querySelector('.swc-ew-locations__map');
    const stage = root.querySelector('.swc-ew-locations__map-stage');
    const regions = root.querySelector('.swc-ew-locations__regions');
    if (!map || !stage || !regions) return () => {};
    const pins = [...stage.querySelectorAll('[data-region-pin]')];
    const cards = [...regions.querySelectorAll('[data-region-card]')];
    if (!pins.length || pins.length !== cards.length) return () => {};
    let active = 0;
    let timer = 0;
    let visible = false;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const activate = (index) => {
      active = (index + pins.length) % pins.length;
      pins.forEach((pin, i) => {
        const selected = i === active;
        pin.classList.toggle('is-active', selected);
        pin.setAttribute('aria-pressed', String(selected));
      });
      cards.forEach((card, i) => {
        const selected = i === active;
        card.classList.toggle('is-active', selected);
        card.setAttribute('aria-pressed', String(selected));
      });
      regions.dataset.activeRegion = String(active);
    };
    const stop = () => { window.clearInterval(timer); timer = 0; };
    const start = () => {
      stop();
      if (visible && !reducedMotion && !document.hidden && pins.length > 1) timer = window.setInterval(() => activate(active + 1), 3000);
    };
    context.on(root, 'click', (event) => {
      const item = event.target.closest('[data-region-pin], [data-region-card]');
      if (!item || !root.contains(item)) return;
      activate(Number(item.dataset.regionPin ?? item.dataset.regionCard));
      start();
    });
    context.on(regions, 'keydown', (event) => {
      const card = event.target.closest('[data-region-card]');
      if (!card || !regions.contains(card) || !['Enter', ' '].includes(event.key)) return;
      event.preventDefault();
      activate(Number(card.dataset.regionCard));
      start();
    });
    context.on(document, 'visibilitychange', start);
    const observer = new IntersectionObserver((entries) => {
      visible = entries.some((entry) => entry.isIntersecting && entry.intersectionRatio >= 0.2);
      start();
    }, { threshold: [0, 0.2] });
    observer.observe(stage);
    activate(0);
    return () => { stop(); observer.disconnect(); };
  });
})();
