(() => {
    'use strict';

    const compact = matchMedia('(max-width: 1024px), (max-width: 1366px) and (hover: none) and (pointer: coarse)');
    const catalog = Array.isArray(window.SuperworldSiteNavigation?.catalog)
        ? window.SuperworldSiteNavigation.catalog : [];

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text) node.textContent = text;
        return node;
    }

    function link(label, source, className = '') {
        const anchor = element('a', className, label);
        anchor.href = source.href || source.url;
        if (source.target === '_blank') {
            anchor.target = '_blank';
            anchor.rel = 'noopener noreferrer';
        }
        return anchor;
    }

    function visibleLabel(node) {
        const label = node.cloneNode(true);
        label.querySelector('.menu-caret')?.remove();
        return label.textContent.trim();
    }

    function catalogGroup(source) {
        const path = new URL(source.href).pathname.replace(/\/$/, '');
        return catalog.find(({ url }) => new URL(url).pathname.replace(/\/$/, '') === path);
    }

    function row(label, source, children = [], alias = '', level = 0) {
        const item = element('li', 'swn-navigation-entry');
        const branch = children.length ? element('details') : null;
        if (source) item.append(link(label, source, 'swn-navigation-link'));
        if (branch) {
            const summary = element('summary', source ? 'swn-navigation-branch-button' : 'swn-navigation-branch-label',
                source ? '' : label);
            if (source) summary.setAttribute('aria-label', label + ' submenu');
            const list = element('ul', 'swn-navigation-submenu');
            list.append(...children.map((child) => child.item));
            branch.append(summary, list);
            item.append(branch);
        }
        if (!branch && !source) item.append(element('span', 'swn-navigation-group-label', label));
        item.dataset.level = String(level);
        return { item, branch, label: [label, alias].join(' '), children };
    }

    function catalogRows(items, level) {
        return (items || []).map((item) =>
            row(item.label, item, catalogRows(item.children, level + 1), '', level));
    }

    function menuRows(header) {
        const panels = new Map([...header.querySelectorAll('[data-panel]')].map((panel) => [panel.dataset.panel, panel]));
        return [...header.querySelectorAll('[data-mobile-order]')]
            .sort((first, second) => Number(first.dataset.mobileOrder) - Number(second.dataset.mobileOrder))
            .map((trigger) => {
                const name = trigger.dataset.mobileLabel || visibleLabel(trigger);
                const panel = panels.get(trigger.dataset.menu);
                if (!panel) return row(name, trigger);
                const children = [];
                for (const column of panel.querySelectorAll('.mega-inner.simple, .mega-column')) {
                    const title = column.querySelector('.mega-heading');
                    const anchors = [...column.querySelectorAll(':scope > a[href]')];
                    // News groups are authored once in the Elementor header.
                    if (column.closest('.news-mega')) {
                        for (let i = 0; i < anchors.length; i++) {
                            const anchor = anchors[i];
                            const descendants = [];
                            if (anchor.classList.contains('swn-news-menu-parent')) {
                                while (anchors[i + 1]?.classList.contains('swn-news-menu-child')) {
                                    const child = anchors[++i];
                                    descendants.push(row(visibleLabel(child), child, [], '', 2));
                                }
                            }
                            children.push(row(visibleLabel(anchor), anchor, descendants, '', 1));
                        }
                        continue;
                    }
                    const rows = anchors.flatMap((anchor) => {
                        const label = visibleLabel(anchor);
                        const group = catalogGroup(anchor);
                        const item = row(label, anchor, catalogRows(group?.children, 2), group?.label, 1);
                        if (!anchor.dataset.mobileLanding) return [item];
                        const landing = new URL(anchor.href);
                        landing.search = '';
                        return [row(anchor.dataset.mobileLanding, {url: landing.href}, [], '', 1), item];
                    });
                    if (title && rows.length) {
                        const heading = row(visibleLabel(title), null);
                        heading.item.classList.add('swn-navigation-category-label');
                        children.push(heading);
                    }
                    children.push(...rows);
                }
                return row(name, null, children);
            });
    }

    function filterRows(rows, text, savedState, inheritedMatch = false) {
        return rows.reduce((matches, entry) => {
            const parentMatch = text && entry.label.toLocaleLowerCase().includes(text);
            if (entry.item.classList.contains('swn-navigation-category-label')) {
                entry.item.hidden = Boolean(text) && !inheritedMatch;
                return matches;
            }
            const childMatches = filterRows(entry.children, text, savedState, inheritedMatch || parentMatch);
            const matched = !text || inheritedMatch || parentMatch || childMatches;
            entry.item.hidden = !matched;
            if (entry.branch) {
                entry.branch.open = text ? Boolean(childMatches && !inheritedMatch) : savedState.get(entry.branch) || false;
            }
            return matches + Number(Boolean(matched));
        }, 0);
    }

    function mount(header) {
        const opener = header.querySelector('.mobile-toggle');
        const desktopLanguage = header.querySelector('[data-menu="language"]');
        const optionSources = header.querySelectorAll('[data-language]');
        const sources = header.querySelector('.swn-mobile-editor-content');
        const entries = menuRows(header);
        if (!opener || !sources || !entries.length || header.dataset.swnMobileReady || !window.HTMLDialogElement?.prototype.showModal) return;

        const dialog = element('dialog', 'swn-mobile-navigation');
        dialog.id = opener.getAttribute('aria-controls');
        dialog.setAttribute('aria-label', 'Site navigation');
        const panel = element('div', 'swn-mobile-panel');
        panel.tabIndex = -1;
        const content = element('div', 'swn-mobile-content');
        const language = element('details', 'swn-mobile-languages');
        const languageTrigger = element('summary', '', desktopLanguage ? visibleLabel(desktopLanguage) : 'EN');
        languageTrigger.setAttribute('aria-label', 'Website language: ' + languageTrigger.textContent);
        const options = element('div', 'swn-mobile-language-options');
        const languageStatus = element('p', 'swn-mobile-status');
        languageStatus.setAttribute('role', 'status');
        for (const source of optionSources) {
            const choice = element('button', '', visibleLabel(source));
            choice.type = 'button';
            const current = source.dataset.languageCode === languageTrigger.textContent;
            if (current) choice.setAttribute('aria-current', 'true');
            choice.addEventListener('click', () => {
                language.open = false;
                languageStatus.textContent = current ? '' : choice.textContent + ' translation is currently unavailable.';
                languageTrigger.focus();
            });
            options.append(choice);
        }
        language.append(languageTrigger, options);

        const controls = element('div', 'swn-mobile-controls');
        const search = element('input', 'swn-mobile-search');
        search.type = 'search';
        search.autocomplete = 'off';
        search.placeholder = sources.dataset.searchPlaceholder || 'Searching …';
        search.setAttribute('aria-label', sources.dataset.searchLabel || 'Search navigation');
        const close = element('button', 'swn-mobile-close', '×');
        close.type = 'button';
        close.setAttribute('aria-label', sources.dataset.closeLabel || 'Close navigation');
        const navigation = element('nav', 'swn-mobile-links');
        navigation.setAttribute('aria-label', 'Mobile navigation');
        const list = element('ul', 'swn-mobile-list');
        list.append(...entries.map(({ item }) => item));
        const status = element('p', 'swn-mobile-status');
        status.setAttribute('role', 'status');
        navigation.append(list, status);
        controls.append(search, close);

        const footer = element('div', 'swn-mobile-footer');
        const quote = header.querySelector('[data-mobile-rfq][href]');
        if (quote) footer.append(link(visibleLabel(quote), quote, 'swn-mobile-quote'));
        const signature = element('div', 'swn-mobile-signature');
        const brand = header.querySelector('a.brand');
        if (brand?.querySelector('img')) {
            const brandLink = link('', brand, 'swn-mobile-brand');
            const brandImage = brand.querySelector('img').cloneNode(false);
            brandImage.removeAttribute('id');
            brandImage.removeAttribute('class');
            brandLink.append(brandImage);
            signature.append(brandLink);
        }
        const socials = element('div', 'swn-mobile-socials');
        for (const source of sources.querySelectorAll('a[href]')) {
            const social = link(visibleLabel(source), source, 'swn-navigation-social');
            social.setAttribute('aria-label', source.getAttribute('aria-label') || social.textContent);
            socials.append(social);
        }
        signature.append(socials);
        footer.append(signature);
        const copyright = sources.querySelector('[data-mobile-copyright]');
        if (copyright) footer.append(element('p', 'swn-mobile-copyright', visibleLabel(copyright)));

        content.append(language, languageStatus, controls, navigation, footer);
        panel.append(content);
        dialog.append(panel);
        header.append(dialog);
        header.dataset.swnMobileReady = 'true';
        opener.setAttribute('aria-haspopup', 'dialog');

        let savedState = new Map();
        let previousQuery = '';
        const filter = () => {
            const query = search.value.trim().toLocaleLowerCase();
            if (query && !previousQuery) {
                savedState = new Map([...list.querySelectorAll('details')].map((branch) => [branch, branch.open]));
            }
            status.textContent = filterRows(entries, query, savedState) ? '' : 'No results found';
            previousQuery = query;
            navigation.scrollTop = 0;
        };
        search.addEventListener('input', filter);

        opener.addEventListener('click', (event) => {
            if (!compact.matches || dialog.open) return;
            // Keep the existing desktop handler and retain its fallback before initialization.
            event.stopImmediatePropagation();
            header.querySelectorAll('.mega-panel.is-open').forEach((item) => item.classList.remove('is-open'));
            header.querySelectorAll('[data-menu][aria-expanded="true"]').forEach((item) => item.setAttribute('aria-expanded', 'false'));
            header.classList.remove('has-open-menu', 'mobile-open');
            savedState.clear();
            previousQuery = '';
            search.value = '';
            language.open = false;
            languageStatus.textContent = '';
            filter();
            dialog.showModal();
            opener.setAttribute('aria-expanded', 'true');
            (event.detail === 0 ? close : panel).focus({ preventScroll: true });
        }, true);

        close.addEventListener('click', () => dialog.close());
        let overlayPress = false;
        dialog.addEventListener('pointerdown', (event) => { overlayPress = event.target === dialog; });
        dialog.addEventListener('click', (event) => {
            if (overlayPress && event.target === dialog) dialog.close();
            overlayPress = false;
        });
        dialog.addEventListener('close', () => {
            opener.setAttribute('aria-expanded', 'false');
            (compact.matches ? opener : brand)?.focus({ preventScroll: true });
        });
        dialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                dialog.close();
            }
            if (event.key !== 'Tab') return;
            const focusable = Array.from(dialog.querySelectorAll('a[href], button, input, summary'))
                .filter((node) => node.getClientRects().length);
            const first = focusable.at(0);
            const last = focusable.at(-1);
            if (event.shiftKey && (event.target === first || event.target === panel)) {
                event.preventDefault();
                last?.focus();
            } else if (!event.shiftKey && event.target === last) {
                event.preventDefault();
                first?.focus();
            }
        });
        compact.addEventListener('change', () => {
            if (!compact.matches && dialog.open) dialog.close();
        });
    }

    const initialize = () => document.querySelectorAll('.swn-navigation-header').forEach(mount);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, { once: true });
    else initialize();
})();
