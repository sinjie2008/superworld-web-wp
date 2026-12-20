(function () {
  'use strict';
  window.SuperworldNativeWidgets.register('swc-ew-home-regional', (root, context) => {
    const stage = root.querySelector('.swc-ew-home-regional__map-stage');
    const map = root.querySelector('.swc-ew-home-regional__map');
    const regions = root.querySelector('.swc-ew-home-regional__regions');
    if (!stage || !map || !regions) return () => {};
    const enhanced = map.dataset.countryOverlay === 'enabled';
    const countryLayer = stage.querySelector('.swc-ew-home-regional__country-layer');
    const pins = [...stage.querySelectorAll('[data-region-pin]')];
    const cards = [...regions.querySelectorAll('[data-region-card]')];
    if (!pins.length || pins.length !== cards.length) return () => {};
    let active = 0;
    let timer = 0;
    let visible = false;
    let manualSelection = false;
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
      if (countryLayer) {
        const code = pins[active].dataset.countryCode || '';
        countryLayer.dataset.country = code;
        countryLayer.querySelectorAll('[data-map-country]').forEach((country) => {
          country.classList.toggle('is-active', country.dataset.mapCountry === code);
        });
      }
    };
    const stop = () => { window.clearInterval(timer); timer = 0; };
    const start = () => {
      stop();
      if (visible && !reducedMotion && !document.hidden && pins.length > 1 && !(enhanced && manualSelection)) {
        timer = window.setInterval(() => activate(active + 1), 3000);
      }
    };
    context.on(root, 'click', (event) => {
      const pin = event.target.closest('[data-region-pin]');
      const card = event.target.closest('[data-region-card]');
      const item = pin || card;
      if (!item || !root.contains(item)) return;
      if (enhanced) manualSelection = true;
      activate(Number(item.dataset.regionPin ?? item.dataset.regionCard));
      start();
    });
    context.on(regions, 'keydown', (event) => {
      const card = event.target.closest('[data-region-card]');
      if (!card || !regions.contains(card) || !['Enter', ' '].includes(event.key)) return;
      event.preventDefault();
      if (enhanced) manualSelection = true;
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
