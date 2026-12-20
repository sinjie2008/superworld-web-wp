(() => {
 'use strict';
 document.addEventListener('click', (event) => {
     const el = event.target instanceof Element ? event.target : null;
     if (!el) return;
     const trigger = el.closest('[data-swn-cert-open]');
     if (trigger) {
         const card = trigger.closest('[data-certificate-card]');
         const dialog = card?.querySelector('dialog.swn-cert-preview');
         if (!dialog || typeof dialog.showModal !== 'function' || dialog.open) return;
         const img = dialog.querySelector('img[data-src]');
         if (img && !img.getAttribute('src')) img.src = img.dataset.src;
         dialog.showModal();
         dialog.addEventListener('close', () => trigger.focus({preventScroll:true}), {once:true});
         return;
     }
     const dialog = el.closest('dialog.swn-cert-preview[open]');
     if (dialog && el === dialog) {
         const r = dialog.getBoundingClientRect();
         if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) dialog.close();
     }
 });
})();