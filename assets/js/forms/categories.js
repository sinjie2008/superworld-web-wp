const responses = new WeakMap();
export const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, character => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[character]));

function categoryGroups(nodes) {
    const groups = new Map();
    const seen = new Set();
    const order = ['EMC Components', 'Magnetic Components', 'Transformers', 'Wireless Power Transfer', 'Automotive Components'];
    const labels = new Map([
        ['emc components', 'EMC Components'], ['magnetic components', 'Magnetic Components'],
        ['transformer', 'Transformers'], ['transformers', 'Transformers'],
        ['wireless power transfer', 'Wireless Power Transfer'],
    ]);
    const walk = (list, ancestors = []) => {
        if (!Array.isArray(list)) throw new TypeError('Invalid product categories.');
        for (const node of list) {
            if (!node || typeof node.name !== 'string' || !Array.isArray(node.children)) throw new TypeError('Invalid product categories.');
            if (node.children.length) walk(node.children, [...ancestors, node.name]);
            else if (node.selectable !== false && (String(node.id) === 'other' || /^[1-9][0-9]*$/.test(String(node.id))) && !seen.has(String(node.id))) {
                seen.add(String(node.id));
                const parent = ancestors.at(-1) || 'Product Categories';
                // Presentation follows the reference; every selectable ID/name stays authoritative.
                const name = String(node.id) === 'other' ? 'Other'
                    : ancestors.some(name => /automotive/i.test(name)) ? 'Automotive Components'
                    : labels.get(parent.trim().toLowerCase()) || parent;
                if (!groups.has(name)) groups.set(name, {name, items: []});
                groups.get(name).items.push({id: String(node.id), name: node.name});
            }
        }
    };
    walk(nodes);
    return [
        ...order.filter(name => groups.has(name)).map(name => groups.get(name)),
        ...[...groups.values()].filter(group => !order.includes(group.name) && group.name !== 'Other'),
        ...(groups.has('Other') ? [groups.get('Other')] : []),
    ];
}

export class ProductCategories {
    constructor(root, api, signal, emptyLabel = 'Select product categories') {
        this.emptyLabel = emptyLabel;
        this.root = root;
        this.api = api;
        this.signal = signal;
        this.trigger = root.querySelector('[data-support-category-trigger]');
        this.panel = root.querySelector('[data-support-category-panel]');
        this.options = root.querySelector('[data-support-category-options]');
        this.search = root.querySelector('[data-support-category-search]');
        this.summary = root.querySelector('[data-support-category-summary]');
        this.otherField = root.querySelector('[data-support-category-other-field]');
        this.otherInput = root.querySelector('[data-support-category-other-input]');
        this.prefix = root.closest('[data-sw-form-component]').id;
        this.trigger.addEventListener('click', () => this.open(this.panel.hidden), {signal});
        this.search.addEventListener('input', () => this.filter(), {signal});
        this.options.addEventListener('click', event => {
            if (event.target.closest('[data-category-retry]')) void this.load();
        }, {signal});
        this.options.addEventListener('change', event => {
            const checkbox = event.target.closest('input[data-category-id]');
            if (!checkbox) return;
            this.update();
            if (checkbox.checked) {
                const input = checkbox.dataset.categoryId === 'other' ? this.otherInput : checkbox.closest('[data-support-category-option]').querySelector('[data-support-category-detail-input]');
                if (checkbox.dataset.categoryId === 'other') this.open(false);
                input?.focus();
            }
        }, {signal});
        root.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !this.panel.hidden) {
                event.preventDefault();
                this.open(false);
                this.trigger.focus();
            }
        }, {signal});
        document.addEventListener('click', event => { if (!root.contains(event.target)) this.open(false); }, {signal});
        void this.load();
    }

    open(open) {
        this.panel.hidden = !open;
        this.trigger.setAttribute('aria-expanded', String(open));
        this.root.classList.toggle('is-open', open);
        if (open) this.search.focus();
    }

    async load() {
        const previous = new Map(this.selected().map(item => [item.id, item.partNumber]));
        try {
            if (!responses.has(this.api)) responses.set(this.api, this.api.request('categories').then(data => categoryGroups(data.categories)).catch(error => { responses.delete(this.api); throw error; }));
            const groups = await responses.get(this.api);
            if (this.signal.aborted) return;
            this.options.innerHTML = groups.map((group, groupIndex) => `<section class="support-category-group" data-support-category-group><h3>${escapeHtml(group.name)}</h3>${group.items.map((item, itemIndex) => {
                const id = `${this.prefix}-category-${groupIndex}-${itemIndex}`;
                const other = item.id === 'other';
                return `<div class="support-category-option-row" data-support-category-option><label class="support-category-option" for="${escapeHtml(id)}"><input id="${escapeHtml(id)}" type="checkbox" name="product_categories" value="${escapeHtml(item.id)}" data-category-id="${escapeHtml(item.id)}" data-category-name="${escapeHtml(item.name)}"${other ? ' data-support-category-other' : ''}${previous.has(item.id) ? ' checked' : ''}><span>${escapeHtml(item.name)}</span></label>${other ? '' : `<div class="support-category-detail" data-support-category-detail hidden><label class="sr-only" for="${escapeHtml(id)}-detail">Series name or part number for ${escapeHtml(item.name)}</label><input id="${escapeHtml(id)}-detail" type="text" maxlength="500" placeholder="Series name or part number" data-support-category-detail-input value="${escapeHtml(previous.get(item.id) || '')}" disabled></div>`}</div>`;
            }).join('')}</section>`).join('') + '<p class="support-category-empty" data-support-category-empty hidden>No matching product categories.</p>';
            this.update();
            this.filter();
        } catch {
            if (this.signal.aborted) return;
            this.options.innerHTML = '<p role="alert">Product categories could not be loaded. Your other form details are retained.</p><button class="support-category-retry" type="button" data-category-retry>Retry categories</button>';
        }
    }

    update() {
        const selected = [];
        for (const checkbox of this.options.querySelectorAll('input[data-category-id]')) {
            if (checkbox.checked) selected.push(checkbox.dataset.categoryName);
            const row = checkbox.closest('[data-support-category-option]');
            const detail = row.querySelector('[data-support-category-detail]');
            const input = row.querySelector('[data-support-category-detail-input]');
            if (detail) detail.hidden = !checkbox.checked;
            if (input) input.disabled = !checkbox.checked;
        }
        this.summary.textContent = !selected.length ? this.emptyLabel : selected.length <= 2 ? selected.join(', ') : `${selected.length} product categories selected`;
        const other = Boolean(this.options.querySelector('[data-support-category-other]:checked'));
        this.otherField.hidden = !other;
        this.otherInput.disabled = !other;
        this.otherInput.required = other;
    }

    filter() {
        const query = this.search.value.trim().toLowerCase();
        let visible = 0;
        this.options.querySelectorAll('[data-support-category-group]').forEach(group => {
            const heading = group.querySelector('h3').textContent.toLowerCase();
            let count = 0;
            group.querySelectorAll('[data-support-category-option]').forEach(option => {
                const show = !query || `${heading} ${option.textContent}`.toLowerCase().includes(query);
                option.hidden = !show;
                if (show) { count++; visible++; }
            });
            group.hidden = count === 0;
        });
        const empty = this.options.querySelector('[data-support-category-empty]');
        if (empty) empty.hidden = visible !== 0;
    }

    selected() {
        return [...this.options.querySelectorAll('input[data-category-id]:checked')].map(checkbox => ({
            id: checkbox.dataset.categoryId,
            partNumber: checkbox.dataset.categoryId === 'other' ? this.otherInput.value : checkbox.closest('[data-support-category-option]').querySelector('[data-support-category-detail-input]')?.value || '',
        }));
    }

    reset() {
        this.options.querySelectorAll('input[data-category-id]').forEach(checkbox => { checkbox.checked = false; });
        this.options.querySelectorAll('[data-support-category-detail-input]').forEach(input => { input.value = ''; });
        this.otherInput.value = '';
        this.search.value = '';
        this.update();
        this.filter();
        this.open(false);
    }
}
