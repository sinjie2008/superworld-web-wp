(() => {
    const root = document.getElementById('sw-submissions');
    if (!root || !window.DataTable) return;
    const { __, _n, sprintf } = wp.i18n;
    const find = selector => root.querySelector(selector);
    const table = find('#sw-submission-table');
    const fields = [...table.querySelectorAll('th[data-field]')].map(th => th.dataset.field);
    const chooser = find('.sw-products-columns');
    const filter = find('#sw-submissions-filter');
    const download = find('#sw-submissions-export');
    const search = filter.elements.s;
    const dateOrder = filter.elements.sort;
    const selectPage = find('#sw-select-page');
    const selectAll = find('#sw-select-filtered');
    const clear = find('#sw-clear-selection');
    const action = find('#sw-bulk-action');
    const apply = find('#sw-bulk-apply');
    const status = find('#sw-submissions-notice');
    const selected = new Map();
    let query, pending, searchTimer;
    let loading = true;

    function notice(message, error = false) {
        status.hidden = !message;
        status.classList.toggle('notice-error', error);
        status.classList.toggle('notice-success', !error);
        status.querySelector('p').textContent = message;
    }

    async function request(operation, params, data, signal) {
        const url = new URL(window.ajaxurl, location.href);
        url.search = params.toString();
        const response = await fetch(url, {
            method: 'POST', signal,
            body: new URLSearchParams({
                action: 'superworld_forms_' + operation, kind: root.dataset.kind,
                nonce: root.dataset[operation + 'Nonce'], ...data
            })
        });
        const result = await response.json().catch(() => null);
        if (!response.ok || !result?.success) {
            const error = new Error(typeof result?.data === 'string' ? result.data : __('Reload the page and try again.', 'superworld-core'));
            // Only explicit preflight rejections guarantee that no row in this batch was touched.
            error.rejected = result?.success === false && [400, 403, 503].includes(response.status);
            throw error;
        }
        return result.data;
    }

    function identity({ id, reference, token }) {
        return { id, reference, token };
    }

    function toggle(row, checked) {
        if (checked) selected.set(row.id, identity(row));
        else selected.delete(row.id);
    }

    function sync() {
        let count = 0;
        const rows = grid.rows({ page: 'current' });
        rows.every(function () {
            const checked = selected.has(this.data().id);
            const node = this.node();
            node.querySelector('.sw-row-select').checked = checked;
            node.classList.toggle('sw-selected', checked);
            if (checked) count++;
        });
        selectPage.checked = count > 0 && count === rows.count();
        selectPage.indeterminate = count > 0 && count < rows.count();
        selectPage.disabled = selectAll.disabled = loading || !rows.count();
        clear.disabled = !selected.size;
        apply.disabled = loading || action.value !== 'delete' || !selected.size;
        find('#sw-selected-count').textContent = selected.size;
    }

    function busy(state) {
        loading = state;
        table.inert = state;
        table.setAttribute('aria-busy', String(state));
        download.querySelector('[type=submit]').disabled = state;
        selectPage.disabled = selectAll.disabled = apply.disabled = true;
    }

    async function load(params, done) {
        clearTimeout(searchTimer);
        pending?.abort();
        pending = new AbortController();
        const { signal } = pending;
        busy(true);
        const order = params.order[0] || { column: fields.indexOf('created_at') + 1, dir: 'desc' };
        const column = fields[order.column - 1];
        if (column === 'created_at') dateOrder.value = order.dir;
        query = new URLSearchParams(new FormData(filter));
        query.delete('page');
        query.set('orderby', column);
        query.set('sort', order.dir);
        query.set('length', params.length);
        query.set('paged', 1 + params.start / params.length);
        try {
            const { rows, total, page } = await request('list', query, {}, signal);
            if (signal.aborted) return;
            for (const key of ['s', 'type', 'status', 'date_from', 'date_to', 'sort', 'orderby']) {
                download.elements[key].value = query.get(key) || '';
            }
            busy(false);
            done({ draw: params.draw, data: rows, recordsTotal: total, recordsFiltered: total });
            if (page !== Number(query.get('paged'))) grid.page(page - 1).draw('page');
        } catch (error) {
            if (signal.aborted) return;
            selected.clear();
            busy(false);
            done({ draw: params.draw, data: [], recordsTotal: 0, recordsFiltered: 0 });
            download.querySelector('[type=submit]').disabled = true;
            const prior = status.hidden ? '' : status.textContent.trim();
            if (!prior.includes(error.message)) notice([prior, error.message].filter(Boolean).join('\n'), true);
        }
    }

    const grid = new DataTable(table, {
        serverSide: true, ajax: load, autoWidth: false, searching: false,
        order: [[fields.indexOf(root.dataset.orderby) + 1, dateOrder.value]],
        orderMulti: false,
        pageLength: Number(root.dataset.length), lengthMenu: [10, 25, 50, 100],
        displayStart: (Number(root.dataset.page) - 1) * Number(root.dataset.length),
        layout: {
            topStart: ['pageLength', () => chooser], topEnd: null,
            bottomEnd: { paging: { buttons: 5, firstLast: false } }
        },
        language: { emptyTable: __('No submissions found.', 'superworld-core') },
        columns: [
            { data: null, orderable: false, defaultContent: '', createdCell(cell, value, row) {
                const box = document.createElement('input');
                box.type = 'checkbox';
                box.className = 'sw-row-select';
                box.setAttribute('aria-label', sprintf(__('Select %s', 'superworld-core'), row.reference));
                box.addEventListener('change', () => { toggle(row, box.checked); sync(); });
                cell.append(box);
            } },
            ...fields.map(data => ({ data, render: DataTable.render.text(), orderSequence: ['asc', 'desc'] })),
            { data: null, orderable: false, defaultContent: '', createdCell(cell, value, row) {
                const details = document.createElement('a');
                details.href = row.url;
                details.textContent = __('View details', 'superworld-core');
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'button-link button-link-delete';
                remove.textContent = __('Delete', 'superworld-core');
                remove.setAttribute('aria-label', sprintf(__('Delete %s', 'superworld-core'), row.reference));
                remove.addEventListener('click', () => deleteRows([identity(row)]));
                cell.append(details, remove);
            } }
        ]
    });
    grid.on('draw', sync);
    const scroll = table.parentElement;
    scroll.tabIndex = 0;
    scroll.setAttribute('role', 'region');
    scroll.setAttribute('aria-labelledby', table.getAttribute('aria-labelledby'));
    find('.sw-list-actions').hidden = chooser.hidden = false;
    const boxes = [...chooser.querySelectorAll('input')];
    boxes.forEach((box, index) => box.addEventListener('change', () => {
        grid.column(index + 1).visible(box.checked);
        const last = boxes.filter(input => input.checked).length === 1;
        boxes.forEach(input => { input.disabled = last && input.checked; });
    }));
    chooser.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            chooser.open = false;
            chooser.querySelector('summary').focus();
        }
    });
    document.addEventListener('click', event => {
        if (!chooser.contains(event.target)) chooser.open = false;
    });

    function resetSelection() {
        selected.clear();
        sync();
    }

    function filterChanged(event) {
        event.preventDefault();
        pending?.abort();
        clearTimeout(searchTimer);
        busy(true);
        resetSelection();
        notice('');
        if (event.target === search) {
            searchTimer = setTimeout(() => grid.draw(), 250);
        } else {
            if (event.target === dateOrder) grid.order([[fields.indexOf('created_at') + 1, dateOrder.value]]);
            grid.draw();
        }
    }
    filter.addEventListener('submit', filterChanged);
    search.addEventListener('input', filterChanged);
    filter.addEventListener('change', event => {
        if (event.target !== search) filterChanged(event);
    });
    action.addEventListener('change', sync);
    clear.addEventListener('click', resetSelection);
    selectPage.addEventListener('change', () => {
        grid.rows({ page: 'current' }).every(function () { toggle(this.data(), selectPage.checked); });
        sync();
    });
    selectAll.addEventListener('click', async () => {
        if (loading) return;
        root.inert = true;
        try {
            const { rows } = await request('list', query, { selection: 'all' });
            selected.clear();
            rows.forEach(row => toggle(row, true));
            sync();
        } catch (error) {
            notice(error.message, true);
        } finally {
            root.inert = false;
        }
    });

    apply.addEventListener('click', () => {
        if (action.value === 'delete') deleteRows([...selected.values()]);
    });

    async function deleteRows(rows) {
        if (loading || !rows.length || root.inert) return;
        const question = sprintf(_n('Permanently delete %d submission?', 'Permanently delete %d submissions?',
            rows.length, 'superworld-core'), rows.length);
        const reference = rows.length === 1 ? ' ' + rows[0].reference : '';
        if (!window.confirm(question + reference + '\n' + __('This cannot be undone.', 'superworld-core'))) return;

        root.inert = true;
        const failed = [];
        let deleted = 0;
        const messages = [];
        let attempted = 0;
        let rejected = 0;
        try {
            for (let offset = 0; offset < rows.length; offset += 20) {
                const batch = rows.slice(offset, offset + 20);
                attempted += batch.length;
                const result = await request('delete', '', {
                    confirmed: batch.length, selection: JSON.stringify(batch)
                });
                result.deleted.forEach(id => selected.delete(id));
                deleted += result.deleted.length;
                failed.push(...result.failed);
            }
        } catch (error) {
            messages.push(error.message);
            const outstanding = attempted - deleted - failed.length;
            if (error.rejected) {
                rejected = outstanding;
            } else {
                messages.push(sprintf(__('Server confirmation missing for %d. Refresh before retrying.', 'superworld-core'), outstanding));
            }
            if (attempted < rows.length) {
                messages.push(sprintf(__('Skipped %d after the error.', 'superworld-core'), rows.length - attempted));
            }
        } finally {
            root.inert = false;
            action.value = '';
            const summary = deleted === rows.length
                ? sprintf(_n('Deleted %d submission.', 'Deleted %d submissions.', deleted, 'superworld-core'), deleted)
                : sprintf(__('Deleted %1$d of %2$d.', 'superworld-core'), deleted, rows.length);
            const failures = failed.length + rejected;
            if (failures) messages.unshift(sprintf(__('%d failed.', 'superworld-core'), failures));
            notice([summary, ...messages, ...failed.map(row => row.reference + ' — ' + row.message)].join('\n'), deleted !== rows.length);
            status.scrollIntoView({ block: 'nearest' });
            grid.ajax.reload(null, false);
        }
    }
})();
