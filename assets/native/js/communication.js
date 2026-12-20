(() => {
    const ID = 'swc-ew-communication';
    if (!window.SuperworldNativeWidgets) return;

    window.SuperworldNativeWidgets.register(ID, (root, context) => {
        const explorer = root.querySelector('[data-communication-explorer]');
        if (!explorer) return () => {};
        const tabs = [...explorer.querySelectorAll('[role="tab"][data-system]')];
        const panels = [...explorer.querySelectorAll('[data-system-panel]')];
        if (!tabs.length || !panels.length) return () => {};
        const queryKey = root.dataset.queryKey || 'system';

        const setCard = (card, open) => {
            const panel = card.querySelector('.subapp-panel');
            card.classList.toggle('is-open', open);
            if (panel) panel.hidden = !open;
            card.querySelectorAll('.subapp-trigger, .accordion-icon').forEach((button) => {
                button.setAttribute('aria-expanded', String(open));
            });
            const icon = card.querySelector('.accordion-icon');
            if (icon) icon.textContent = open ? '−' : '+';
        };

        const activate = (key, push = false) => {
            let selected = tabs.find((tab) => tab.dataset.system === key);
            if (!selected) selected = tabs[0];
            key = selected.dataset.system;
            tabs.forEach((tab) => {
                const active = tab === selected;
                tab.classList.toggle('active', active);
                tab.setAttribute('aria-selected', String(active));
                tab.tabIndex = active ? 0 : -1;
            });
            panels.forEach((panel) => {
                const active = panel.dataset.systemPanel === key;
                panel.classList.toggle('active', active);
                panel.hidden = !active;
            });
            if (push) {
                const url = new URL(window.location.href);
                url.searchParams.set(queryKey, key);
                const next = `${url.pathname}${url.search}${url.hash}`;
                if (next !== `${location.pathname}${location.search}${location.hash}`) history.pushState(history.state, '', next);
            }
        };

        const current = new URL(window.location.href).searchParams.get(queryKey);
        const initial = tabs.some((tab) => tab.dataset.system === current) ? current : (tabs.some((tab) => tab.dataset.system === 'server') ? 'server' : tabs[0].dataset.system);
        activate(initial);
        if (current !== initial) {
            const url = new URL(window.location.href);
            url.searchParams.set(queryKey, initial);
            history.replaceState(history.state, '', `${url.pathname}${url.search}${url.hash}`);
        }

        context.on(explorer, 'click', (event) => {
            const tab = event.target.closest('[role="tab"][data-system]');
            if (tab && explorer.contains(tab)) {
                activate(tab.dataset.system, true);
                return;
            }
            const hotspot = event.target.closest('[data-open-card]');
            if (hotspot && explorer.contains(hotspot)) {
                const panel = hotspot.closest('[data-system-panel]');
                const key = hotspot.dataset.openCard;
                const card = [...(panel?.querySelectorAll('[data-app-key]') || [])].find((candidate) => candidate.dataset.appKey === key);
                if (card) {
                    setCard(card, true);
                    card.scrollIntoView({behavior: 'smooth', block: 'start'});
                }
                return;
            }
            const seriesChip = event.target.closest('[data-series-chip]');
            if (seriesChip && explorer.contains(seriesChip)) {
                const row = seriesChip.closest('[data-mapping-row]');
                const selected = seriesChip.dataset.selected !== 'true';
                row?.querySelectorAll('[data-series-chip]').forEach((chip) => {
                    chip.dataset.selected = 'false';
                    chip.classList.remove('is-active');
                });
                if (selected) {
                    seriesChip.dataset.selected = 'true';
                    seriesChip.classList.add('is-active');
                }
                showSeries(row, selected ? seriesChip : null);
                return;
            }
            const toggle = event.target.closest('.subapp-trigger, .accordion-icon');
            if (toggle && explorer.contains(toggle)) {
                const card = toggle.closest('[data-subapp-card]');
                if (card) setCard(card, !card.classList.contains('is-open'));
                return;
            }
            const all = event.target.closest('[data-show-all]');
            if (all && explorer.contains(all)) {
                all.closest('[data-system-panel]')?.querySelectorAll('[data-subapp-card]').forEach((card) => setCard(card, true));
                return;
            }
            const collapse = event.target.closest('[data-collapse-all]');
            if (collapse && explorer.contains(collapse)) collapse.closest('[data-system-panel]')?.querySelectorAll('[data-subapp-card]').forEach((card) => setCard(card, false));
        });

        const showSeries = (row, chip) => {
            if (!row) return;
            row.querySelectorAll('[data-series-detail]').forEach((detail) => { detail.hidden = !chip || detail.id !== chip.getAttribute('aria-controls'); });
            row.querySelectorAll('[data-series-chip]').forEach((button) => button.setAttribute('aria-expanded', String(Boolean(chip && button === chip))));
            if (explorer.hasAttribute('data-sw-application-rules')) {
                const detail = chip ? document.getElementById(chip.getAttribute('aria-controls')) : null;
                row.dispatchEvent(new CustomEvent('superworld:application-series', {bubbles:true,detail:{chip, detail}}));
            }
        };

        context.on(explorer, 'pointerover', (event) => {
            const chip = event.target.closest('[data-series-chip]');
            if (chip && explorer.contains(chip)) showSeries(chip.closest('[data-mapping-row]'), chip);
        });
        explorer.querySelectorAll('[data-mapping-row]').forEach((row) => {
            context.on(row, 'pointerleave', () => showSeries(row, row.querySelector('[data-series-chip][data-selected="true"]')));
        });
        context.on(explorer, 'focusin', (event) => {
            const chip = event.target.closest('[data-series-chip]');
            if (chip && explorer.contains(chip)) showSeries(chip.closest('[data-mapping-row]'), chip);
        });
        context.on(explorer, 'focusout', (event) => {
            const row = event.target.closest('[data-mapping-row]');
            if (row && !row.contains(event.relatedTarget)) showSeries(row, row.querySelector('[data-series-chip][data-selected="true"]'));
        });
        context.on(explorer, 'keydown', (event) => {
            const tab = event.target.closest('[role="tab"][data-system]');
            if (!tab || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            let index = tabs.indexOf(tab);
            if (event.key === 'Home') index = 0;
            else if (event.key === 'End') index = tabs.length - 1;
            else index = (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
            tabs[index].focus();
            activate(tabs[index].dataset.system, true);
        });
        context.on(window, 'popstate', () => {
            const key = new URL(window.location.href).searchParams.get(queryKey);
            activate(tabs.some((tab) => tab.dataset.system === key) ? key : initial);
        });

        return () => {};
    });
})();
