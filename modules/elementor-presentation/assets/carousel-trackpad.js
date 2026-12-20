(() => {
    'use strict';

    // Let native overflow lanes handle trackpads themselves. Translate a deliberate
    // horizontal wheel gesture into the existing controls only for managed lanes.
    const targets = [
        '.swiper', '.swiper-container',
        '[data-swn-collection-carousel]', '[data-swn-product-carousel]', '[data-carousel]', '[data-mega-news-slider]',
        '.swc-ew-milestones__timeline', '.swc-ew-validation__panel',
        '[data-support-location-grid]', '[data-swn-brand-slider]',
        '.hero-brand[data-hero-slider-enhanced]', '.quality-slider'
    ].join(',');
    const previous = '[data-swn-prev],[data-prev],[data-company-prev],[data-quality-prev],[data-milestone-prev],[data-support-location-prev],[data-mega-news-prev]';
    const next = '[data-swn-next],[data-next],[data-company-next],[data-quality-next],[data-milestone-next],[data-support-location-next],[data-mega-news-next]';
    const nativeView = '.swn-collection-window,.carousel-window,.mega-news-window';
    const gestures = new WeakMap();
    const disabled = (button) => !button || button.disabled || button.getAttribute('aria-disabled') === 'true';
    const scrollsNatively = (viewport) => viewport &&
        viewport.scrollWidth > viewport.clientWidth + 2 &&
        /^(auto|scroll|overlay)$/.test(getComputedStyle(viewport).overflowX);

    const usesImageSnap = (root) => root.matches('.swn-image-carousel[data-swn-collection-carousel]');

    function findAction(root, direction) {
        // A small trackpad swipe can snap back on full-screen artwork. Move
        // to the next existing snap point while leaving touch scrolling native.
        if (usesImageSnap(root)) {
            const viewport = root.querySelector('.swn-collection-window');
            const slides = [...root.querySelectorAll('.swn-collection-track > .swn-item')];
            if (!viewport || slides.length < 2) return;
            const rtl = getComputedStyle(viewport).direction === 'rtl' ? -1 : 1;
            const start = slides[0].getBoundingClientRect().left;
            const end = Math.max(0, viewport.scrollWidth - viewport.clientWidth);
            const offsets = slides.map((slide) => Math.min(end, (slide.getBoundingClientRect().left - start) * rtl));
            const position = viewport.scrollLeft * rtl;
            const current = offsets.reduce((best, value, index) =>
                Math.abs(value - position) < Math.abs(offsets[best] - position) ? index : best, 0);
            const target = offsets[current + direction];
            if (target == null || Math.abs(target - position) < 2) return;
            return () => viewport.scrollTo({
                left: target * rtl,
                behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'
            });
        }
        const swiper = root.swiper;
        if (swiper && !swiper.destroyed && swiper.enabled !== false) {
            if (swiper.params.cssMode || swiper.mousewheel?.enabled || swiper.isLocked ||
                (!swiper.params.loop && !swiper.params.rewind && (direction > 0 ? swiper.isEnd : swiper.isBeginning))) return;
            // Keep its autoplay and button interactions wired the same as a tap.
            const control = swiper.navigation?.[direction > 0 ? 'nextEl' : 'prevEl'];
            const button = (Array.isArray(control) ? control : [control]).find((item) => item?.getClientRects().length);
            if (button && !disabled(button)) return () => button.click();
            return () => direction > 0 ? swiper.slideNext(swiper.params.speed, true) : swiper.slidePrev(swiper.params.speed, true);
        }
        if (root.matches('.swiper,.swiper-container')) return;
        if (scrollsNatively(root.matches('[data-support-location-grid]') ? root : root.querySelector(nativeView))) return;
        if (root.matches('[data-swn-brand-slider],.hero-brand[data-hero-slider-enhanced]')) {
            const dots = [...root.querySelectorAll('[data-swn-brand-dot],[data-hero-brand-dot]')];
            if (dots.length < 2) return;
            const active = dots.findIndex((dot) => dot.matches('.is-active,[aria-pressed="true"],[aria-current="true"]'));
            if (active < 0) return;
            return () => dots[(active + direction + dots.length) % dots.length].click();
        }
        const scope = root.matches('[data-support-location-grid]')
            ? root.closest('section') || root.parentElement
            : root.matches('.swc-ew-milestones__timeline')
                ? root.closest('.swc-ew-milestones__inner') || root
                : root;
        const button = scope.querySelector(direction > 0 ? next : previous);
        if (!disabled(button) && button.getClientRects().length) return () => button.click();
        if (root.matches('.news-feature-carousel')) {
            const dots = [...root.querySelectorAll('.carousel-dots > button[data-dot]')];
            const index = dots.findIndex((dot) => dot.matches('.is-active,[aria-pressed="true"]'));
            if (index >= 0 && dots[index + direction]) return () => dots[index + direction].click();
        }
    }

    document.addEventListener('wheel', (event) => {
        if (event.defaultPrevented || !event.cancelable || event.ctrlKey || event.metaKey || event.altKey) return;
        const scale = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? 120 : 1;
        const delta = event.deltaX * scale;
        // Ordinary vertical scrolling and pinch-to-zoom are never captured.
        if (Math.abs(delta) <= Math.abs(event.deltaY * scale) * 1.25 || !delta) return;
        const origin = event.target;
        if (!(origin instanceof Element) || origin.closest('input,select,textarea,[contenteditable="true"]')) return;
        const root = origin.closest(targets);
        if (!root) return;
        // Preserve horizontal tables and other genuinely scrollable children.
        for (let node = origin; node !== root; node = node.parentElement) {
            if (scrollsNatively(node) && !(usesImageSnap(root) && node.matches('.swn-collection-window'))) return;
        }
        if (scrollsNatively(root)) return;

        const direction = Math.sign(delta) * (getComputedStyle(root).direction === 'rtl' ? -1 : 1);
        const now = performance.now();
        const prior = gestures.get(root);
        const state = prior && prior.direction === direction && now - prior.at < 170
            ? prior : { direction, at: now, distance: 0, handled: false };
        const action = findAction(root, direction);
        if (!action) return;
        event.preventDefault();
        state.at = now;
        gestures.set(root, state);
        if (state.handled) return;
        state.distance += Math.abs(delta);
        if (state.distance < 18) return;
        state.handled = true;
        action();
    }, { passive: false });
})();
