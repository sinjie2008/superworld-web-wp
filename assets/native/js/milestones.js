(function () {
  'use strict';
  window.SuperworldNativeWidgets.register('swc-ew-milestones', (root, context) => {
    const timeline = root.querySelector('.swc-ew-milestones__timeline');
    const track = timeline?.querySelector('.swc-ew-milestones__track');
    const detail = timeline?.querySelector('.swc-ew-milestones__detail');
    if (!timeline || !track || !detail) return () => {};
    const originals = [...track.querySelectorAll('.swc-ew-milestones__item')];
    const count = originals.length;
    if (!count) return () => {};
    const sourceMarkup = originals.map((item) => item.outerHTML);
    track.innerHTML = [...sourceMarkup, ...sourceMarkup, ...sourceMarkup].join('');
    const items = [...track.querySelectorAll('.swc-ew-milestones__item')];
    let active = count + Math.floor(count / 2);
    let timer = 0;
    let lock = 0;
    let pointer = null;
    const interval = Math.max(1500, Number(timeline.dataset.interval) || 4500);
    const logicalIndex = (index) => ((index % count) + count) % count;
    const position = (animate = true) => {
      const item = items[active];
      track.style.transition = animate ? '' : 'none';
      const x = timeline.clientWidth / 2 - item.offsetLeft - item.offsetWidth / 2;
      track.style.transform = `translate3d(${x}px,0,0)`;
      items.forEach((node, i) => { const selected = i === active; node.classList.toggle('is-active', selected); if (selected) node.setAttribute('aria-current', 'true'); else node.removeAttribute('aria-current'); });
      const source = items[active];
      detail.querySelector('h3').textContent = source.dataset.title || '';
      detail.querySelector('p').textContent = source.dataset.description || '';
      if (!animate) { track.getBoundingClientRect(); requestAnimationFrame(() => { if (!root.isConnected) return; track.style.transition = ''; }); }
    };
    const stop = () => { clearInterval(timer); timer = 0; };
    const start = () => { stop(); if (timeline.dataset.autoplay === 'yes' && count > 1) timer = window.setInterval(() => move(1), interval); };
    const move = (delta) => {
      if (lock) return;
      lock = window.setTimeout(() => {
        if (active >= count * 2) active -= count;
        if (active < count) active += count;
        position(false); lock = 0;
      }, 680);
      active += delta;
      position(true);
    };
    context.on(root, 'click', (event) => {
      if (event.target.closest('[data-prev]')) { move(-1); start(); }
      if (event.target.closest('[data-next]')) { move(1); start(); }
    });
    context.on(timeline, 'pointerdown', (event) => { if (event.pointerType !== 'mouse') { pointer = { x: event.clientX, y: event.clientY, id: event.pointerId }; timeline.setPointerCapture?.(event.pointerId); stop(); } });
    context.on(timeline, 'pointerup', (event) => { if (!pointer || pointer.id !== event.pointerId) return; const dx = event.clientX - pointer.x; const dy = event.clientY - pointer.y; if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy)) move(dx < 0 ? 1 : -1); pointer = null; start(); });
    context.on(timeline, 'pointercancel', () => { pointer = null; start(); });
    const observer = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(() => position(false)) : null;
    observer?.observe(timeline);
    position(false); start();
    return () => {
      stop();
      if (lock) clearTimeout(lock);
      observer?.disconnect();
      track.innerHTML = sourceMarkup.join('');
    };
  });
})();
