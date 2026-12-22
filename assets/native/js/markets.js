(() => {
    const ID = 'swc-ew-markets';
    if (!window.SuperworldNativeWidgets) return;

    window.SuperworldNativeWidgets.register(ID, (root, context) => {
        const cards = [...root.querySelectorAll('[data-market-card]')];
        const allButton = root.querySelector('[data-market-all]');

        const setOpen = (card, open) => {
            card.classList.toggle('is-open', open);
            card.querySelectorAll('.market-toggle, .market-state-toggle').forEach((button) => {
                button.setAttribute('aria-expanded', String(open));
            });
            const details = card.querySelector('.market-details');
            if (details) details.hidden = !open;
            const icon = card.querySelector('.market-state-icon');
            if (icon) icon.classList.toggle('is-open', open);
            const title = card.querySelector('.market-summary h3')?.textContent?.trim() || 'market';
            card.querySelector('.market-state-toggle')?.setAttribute('aria-label', `${open ? 'Close' : 'Open'} ${title} details`);
        };

        const syncAll = () => {
            const open = cards.length > 0 && cards.every((card) => card.classList.contains('is-open'));
            if (allButton) {
                allButton.textContent = open ? (allButton.dataset.collapseLabel || 'Collapse All') : (allButton.dataset.expandLabel || 'View All');
                allButton.setAttribute('aria-expanded', String(open));
            }
        };

        const search = (card) => {
            const input = card.querySelector('[data-market-search]');
            if (!input) return;
            const query = input.value.trim().toLocaleLowerCase();
            const rows = [...card.querySelectorAll('[data-market-item]')];
            let count = 0;
            rows.forEach((row) => {
                const visible = !query || row.textContent.toLocaleLowerCase().includes(query);
                row.hidden = !visible;
                if (visible) count += 1;
            });
            const empty = card.querySelector('[data-market-no-results]');
            if (empty) empty.hidden = count > 0;
            const action = card.querySelector('[data-market-search-action]');
            const title = card.querySelector('.market-summary h3')?.textContent?.trim() || 'market';
            action?.classList.toggle('is-clear', Boolean(query));
            action?.setAttribute('aria-label', query ? `Clear ${title} search` : `Focus ${title} search`);
        };

        cards.forEach((card) => {
            context.on(card.querySelector('[data-market-search]'), 'input', () => search(card));
            context.on(card.querySelector('[data-market-search]'), 'search', () => search(card));
            search(card);
        });

        context.on(root, 'click', (event) => {
            const button = event.target.closest('.market-toggle, .market-state-toggle');
            if (button && root.contains(button)) {
                const card = button.closest('[data-market-card]');
                if (card) {
                    setOpen(card, !card.classList.contains('is-open'));
                    syncAll();
                }
                return;
            }
            if (event.target.closest('[data-market-all]')) {
                const allOpen = cards.length > 0 && cards.every((card) => card.classList.contains('is-open'));
                cards.forEach((card) => setOpen(card, !allOpen));
                syncAll();
                return;
            }
            const action = event.target.closest('[data-market-search-action]');
            if (action && root.contains(action)) {
                const card = action.closest('[data-market-card]');
                const input = card?.querySelector('[data-market-search]');
                if (input) {
                    if (input.value) {
                        input.value = '';
                        search(card);
                    }
                    input.focus();
                }
            }
        });

        return () => {};
    });
})();
