(() => {
    window.SuperworldExactCatalogLink = function (searchUrl, list, catalog) {
        if (!list.length || list.some(node => !node?.path || !node.name ||
            !Number.isInteger(node.root) || !Number.isInteger(node.parentId))) return null;
        const paths = new Set(list.map(node => node.path));
        const categories = new Set(list.map(node => node.parentId));
        const names = new Set(list.map(node => node.name));
        if (catalog.some(node => categories.has(node.parentId) && names.has(node.name) && !paths.has(node.path))) return null;

        const link = new URL(searchUrl);
        for (const root of new Set(list.map(node => node.root))) link.searchParams.append('root', root);
        for (const category of categories) link.searchParams.append('category', category);
        for (const name of names) link.searchParams.append('filter.series', name);
        return link.href;
    };
})();
