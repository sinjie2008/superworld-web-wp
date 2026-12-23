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
    let active = count;
    let timer = 0;
    let lock = 0;
    let pointer = null;
    let inView = false;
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
    const start = () => {
      stop();
      if (inView && !document.hidden && !pointer && timeline.dataset.autoplay === 'yes' && count > 1) timer = window.setInterval(() => move(1), interval);
    };
    const setInView = (visible) => {
      if (visible === inView) return;
      inView = visible;
      if (inView) start(); else stop();
    };
    const measureInView = () => {
      const rect = timeline.getBoundingClientRect();
      const visibleHeight = Math.max(0, Math.min(rect.bottom, window.innerHeight) - Math.max(rect.top, 0));
      const visibleWidth = Math.max(0, Math.min(rect.right, window.innerWidth) - Math.max(rect.left, 0));
      return rect.height > 0 && rect.width > 0 && visibleHeight >= Math.min(rect.height, window.innerHeight) * 0.35 && visibleWidth > 0;
    };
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
    const visibilityObserver = typeof IntersectionObserver !== 'undefined' ? new IntersectionObserver(() => setInView(measureInView()), { threshold: [0, 0.15, 0.35, 0.5, 1] }) : null;
    visibilityObserver?.observe(timeline);
    if (!visibilityObserver) {
      context.on(window, 'scroll', () => setInView(measureInView()), { passive: true });
      context.on(window, 'resize', () => setInView(measureInView()));
    }
    context.on(document, 'visibilitychange', () => { if (document.hidden) stop(); else if (inView) start(); });
    position(false);
    if (!visibilityObserver) setInView(measureInView());
    return () => {
      stop();
      if (lock) clearTimeout(lock);
      observer?.disconnect();
      visibilityObserver?.disconnect();
      track.innerHTML = sourceMarkup.join('');
    };
  });
})();
