/** A paginated union over selected FECS series, in editor-selected order. */
export async function fetchInBatches(values, fn) {
    const output = [];
    for (let i = 0; i < values.length; i += 4) {
        output.push(...await Promise.all(values.slice(i, i + 4).map(fn)));
    }
    return output;
}

export async function combinedParts(api, sources, { signal, page = 1, perPage = 10, search = '' } = {}) {
    const firstPages = await fetchInBatches(sources, source => api.parts(source.path, {signal, perPage, search}));
    const total = firstPages.reduce((sum, result) => sum + result.pagination.total, 0);
    const lastPage = Math.max(1, Math.ceil(total / perPage));
    page = Math.min(Math.max(1, page), lastPage);
    let offset = (page - 1) * perPage;
    let remaining = perPage;
    const parts = [];
    for (let i = 0; i < sources.length && remaining > 0; i++) {
        const source = sources[i], first = firstPages[i], count = first.pagination.total;
        if (offset >= count) { offset -= count; continue; }
        let position = offset;
        let take = Math.min(remaining, count - position);
        offset = 0;
        while (take > 0) {
            const sourcePage = Math.floor(position / perPage) + 1;
            const result = sourcePage === 1 ? first : await api.parts(source.path, {signal, perPage, search, page: sourcePage});
            const within = position % perPage;
            const slice = result.parts.slice(within, within + take);
            if (!slice.length) throw new Error('The selected product data changed. Please retry.');
            parts.push(...slice.map(part => ({...part, newsSeriesPath: source.path})));
            position += slice.length; take -= slice.length; remaining -= slice.length;
        }
    }
    return {parts, pagination: {page, per_page: perPage, total, last_page: lastPage}};
}

