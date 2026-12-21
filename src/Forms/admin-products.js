(() => {
    const table = document.getElementById('sw-requested-products');
    if (!table || !window.DataTable) return;

    const chooser = table.closest('section').querySelector('.sw-products-columns');
    const boxes = [...chooser.querySelectorAll('input')];
    const products = new DataTable(table, {
        order: [],
        autoWidth: false,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        columnDefs: [
            { targets: 0, type: 'string', className: 'sw-product-number' },
            { targets: '.sw-product-extra', visible: false }
        ],
        layout: {
            topStart: ['pageLength', () => chooser],
            bottomEnd: { paging: { buttons: 5, firstLast: false } }
        }
    });

    // Scroll the original table so the header and body always share the same columns.
    const scroll = table.parentElement;
    scroll.tabIndex = 0;
    scroll.setAttribute('role', 'region');
    scroll.setAttribute('aria-labelledby', table.getAttribute('aria-labelledby'));

    chooser.hidden = false;
    boxes.forEach((box, index) => {
        box.checked = products.column(index).visible();
        box.addEventListener('change', () => {
            products.column(index).visible(box.checked);
            // Always leave one column visible.
            const last = products.columns(':visible').count() === 1;
            boxes.forEach(input => { input.disabled = last && input.checked; });
        });
    });
    chooser.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            chooser.open = false;
            chooser.querySelector('summary').focus();
        }
    });
    document.addEventListener('click', event => {
        if (!chooser.contains(event.target)) chooser.open = false;
    });
})();
