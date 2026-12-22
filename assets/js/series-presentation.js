import { pdfMediaAsset } from './series-table.js';

// Use the same availability rules for data tiles, detail rows and part filters.
export function meaningful(value) {
    if (typeof value === 'boolean') return value ? 'Yes' : 'No';
    if (typeof value === 'number') return Number.isFinite(value) ? String(value) : '';
    if (typeof value !== 'string') return '';
    const text = value.replace(/[\u200b-\u200d\ufeff]/g, '').trim();
    return /^(?:[-–—−?/\s]+|\[\s*\]|\{\s*\}|#?n\s*[./]?\s*a|none|null|undefined|unknown|tbd|n[./]?d|unavailable|not (?:available|applicable|provided|tested|specified|supported)|see (?:the )?datasheet)\.?$/i.test(text) ? '' : text;
}

export function publicSeriesFacets(facets) {
    return facets.filter(facet => facet && facet.public !== false && Array.isArray(facet.values)).map(facet => ({
        ...facet,
        values: facet.values.filter(option => {
            if (option?.count !== undefined && !(Number(option.count) > 0)) return false;
            return meaningful(option?.value ?? option?.key ?? option) !== '';
        }),
    }));
}

export function publicSeriesFields(fields, facets) {
    const populated = new Set(facets.filter(facet => facet.values.length).map(facet => facet.key));
    return fields.filter(field => field && field.public !== false && !['file', 'image'].includes(field.type)
        && !['sku', 'part_number', 'product_sku', 'id'].includes(field.key)
        && (field.required === true || populated.has(field.key)));
}

function node(tag, value, className) {
    const item = document.createElement(tag);
    if (className) item.className = className;
    if (value) item.textContent = value;
    return item;
}

function gridValues(grid, values) {
    if (!grid) return;
    const cells = [];
    for (const [label, value] of values) {
        if (!value || !label) continue;
        const cell = grid.children[cells.length] || node('div');
        const title = cell.querySelector('.swn-node-span') || node('span');
        const display = cell.querySelector('.swn-node-b') || node('b');
        title.textContent = label;
        display.textContent = value;
        cell.replaceChildren(title, display);
        cells.push(cell);
    }
    grid.replaceChildren(...cells);
    grid.hidden = !cells.length;
}

function bindSummary(main, summary, fields) {
    const grid = main.querySelector('.a4k-summary-grid');
    const specs = new Map();
    for (const item of summary.specificationSummary || []) {
        if (item?.status !== 'available' || item.public === false || !meaningful(item.key) || specs.has(item.key)) continue;
        const value = meaningful(item.display);
        const label = meaningful(item.label);
        if (value && label) specs.set(item.key, [label, value]);
    }
    const type = specs.get('series_product_type')?.[1] || meaningful(fields.get('series_product_type')?.value);
    const intro = main.querySelector('.a4k-intro');
    const category = main.querySelector('.swn-product-category')?.textContent.trim();
    intro?.querySelectorAll('[data-series-extra]').forEach(item => item.remove());
    if (intro && type && type.toLowerCase() !== category?.toLowerCase()) {
        const line = node('p');
        line.dataset.seriesExtra = 'type';
        line.append(node('strong', 'Product Type'), ' ', type);
        intro.append(line);
    }
    if (intro) bindFeatures(intro, fields);
    specs.delete('series_product_type');
    specs.delete('dimensions');
    gridValues(grid, specs.values());
    if (grid) {
        grid.tabIndex = 0;
        grid.setAttribute('role', 'region');
        grid.setAttribute('aria-label', 'Specifications summary');
    }
    const measurements = ['length', 'width', 'height'].map(key => {
        const dimension = summary.dimensions?.[key];
        return [key[0].toUpperCase() + key.slice(1), dimension?.status === 'available' ? meaningful(dimension.display) : ''];
    });
    const count = meaningful(fields.get('series_spq_per_reel')?.value);
    const formatted = /^\d+$/.test(count) && Number.isSafeInteger(Number(count)) ? Number(count).toLocaleString('en-US') : count;
    measurements.push(['SPQ per Reel', formatted]);
    gridValues(main.querySelector('.a4k-spec-mini'), measurements);
}

function bindFeatures(intro, fields) {
    const source = fields.get('series_features')?.value;
    const entries = Array.isArray(source) ? source : meaningful(source) ? [source]
        : [1, 2, 3].map(i => fields.get('series_feature_' + i)?.value);
    const list = node('ul');
    for (const entry of entries) {
        const value = meaningful(entry?.text ?? entry?.description ?? entry);
        if (!value) continue;
        const template = node('template');
        template.innerHTML = value;
        template.content.querySelectorAll('script,style,iframe,object,template,svg,math').forEach(n => n.remove());
        const items = template.content.querySelectorAll('li');
        for (const item of items.length ? items : [template.content]) {
            const text = meaningful(item.textContent);
            if (text) list.append(node('li', text));
        }
    }
    if (!list.childElementCount) return;
    const heading = node('h2', 'Features');
    heading.dataset.seriesExtra = list.dataset.seriesExtra = 'features';
    intro.append(heading, list);
}

function complianceValue(key, raw) {
    const value = meaningful(raw);
    if (!value || /\b(?:no|not|non[- ]?(?:compliant|qualified|certified)|without|false|fail(?:ed|s)?|pending|unknown|unverified|target|planned|expected|awaiting|under (?:review|testing|assessment)|may|might|could|should|would|will|can|if|eligible|seeking|intended|required|requires)\b/i.test(value)) return '';
    if (/^(yes|true)$/i.test(value)) {
        if (key === 'compliance_aec_q200') return 'Qualified';
        return key === 'compliance_halogen_free' ? 'Halogen Free' : 'Compliant';
    }
    if (key === 'compliance_halogen_free' && /^(?:free|halogen[- ]free)$/i.test(value)) return 'Halogen Free';
    return /\b(?:compliant|pass(?:ed)?|qualified|certified|meets|complies with)\b/i.test(value) ? value : '';
}

function bindCompliance(main, fields) {
    const grid = main.querySelector('.a4k-compliance');
    if (!grid) return;
    const labels = {
        compliance_rohs: 'RoHS', compliance_reach: 'REACH', compliance_rohs_reach: 'RoHS / REACH',
        compliance_halogen_free: 'Halogen Free', compliance_aec_q200: 'AEC-Q200',
    };
    const value = key => complianceValue(key, fields.get(key)?.value);
    const separate = ['compliance_rohs', 'compliance_reach'];
    const combined = value('compliance_rohs_reach') && separate.every(key => !meaningful(fields.get(key)?.value) || value(key));
    const heading = grid.firstElementChild;
    if (!heading) return;
    heading.querySelector('.swn-node-span')?.remove();
    const items = [heading];
    for (const [key, label] of Object.entries(labels)) {
        const status = value(key);
        if (!status || (combined && separate.includes(key)) || (!combined && key === 'compliance_rohs_reach')) continue;
        const badge = node('div');
        badge.dataset.seriesField = key;
        const copy = node('span');
        copy.append(node('strong', label), status);
        badge.append(node('b', label[0]), copy);
        items.push(badge);
    }
    grid.replaceChildren(...items);
    grid.hidden = items.length === 1;
}

function bindDownloads(main, detail, fields, summary, labels) {
    const sheet = pdfMediaAsset(detail, 'series_product_spec') || pdfMediaAsset(summary, 'series_product_spec');
    const card = main.querySelector('.a4k-product-card');
    const top = card?.querySelector('a.button');
    const cta = main.querySelector('.a4k-selection-cta');
    const description = cta?.querySelector('p');
    if (description) description.textContent = meaningful(fields.get('inquiry_support_description')?.value)
        || 'Share your target series and electrical requirements with our team.';
    cta?.querySelectorAll('span.button, [data-series-spec]').forEach(item => item.remove());
    if (top) top.hidden = !sheet;
    if (sheet) {
        const action = node('a', labels.spec || 'Download Spec', 'button');
        action.dataset.seriesSpec = '';
        cta?.lastElementChild?.append(action);
        for (const link of [top, action]) {
            if (!link) continue;
            link.href = sheet.url;
            link.download = sheet.filename;
            const description = meaningful(fields.get('download_datasheet_description')?.value);
            if (description) link.title = description;
            if (link === top) link.textContent = labels.datasheet || 'Download Datasheet';
        }
    }
    const panel = main.querySelector('#downloads');
    const grid = panel?.querySelector('.a4k-download-grid');
    if (!grid) return;
    const used = new Set([sheet?.url]);
    const cards = [];
    for (const key of Object.keys(detail.media || {})) {
        if (!key.startsWith('download_')) continue;
        const file = pdfMediaAsset(detail, key);
        if (!file || used.has(file.url)) continue;
        used.add(file.url);
        const title = {download_brochure_pdf:'Product Brochure PDF', download_application_note_pdf:'Application Note PDF'}[key]
            || meaningful(fields.get(key)?.label) || 'Technical Document PDF';
        const item = node('article');
        const link = node('a', labels.document || 'Download PDF', 'button');
        link.href = file.url;
        link.download = file.filename;
        item.append(node('h3', title), link);
        cards.push(item);
    }
    grid.replaceChildren(...cards);
    panel.hidden = !cards.length;
    if (cards.length) {
        panel.querySelector('h2').textContent = 'Downloads';
        const nav = main.querySelector('.a4k-section-nav');
        if (nav && !nav.querySelector('[data-a4k-section="downloads"]')) {
            const button = node('button', labels.downloads || 'Downloads');
            button.type = 'button';
            button.dataset.a4kSection = 'downloads';
            nav.insertBefore(button, nav.querySelector('[data-a4k-section="enquiry"]'));
        }
    }
}

function imageSource(detail, key) {
    const url = detail.media?.[key];
    const info = detail.mediaDetails?.[key];
    if (!url || !/^https?:\/\//i.test(url) || (detail.mediaDetails && !info)) return '';
    if (info?.mimeType) return /^image\/(?:png|jpeg|gif|webp|avif|bmp)$/i.test(info.mimeType) ? url : '';
    return /\.(?:png|jpe?g|gif|webp|avif|bmp)$/i.test(url) ? url : '';
}

function drawing(detail, key, caption, signal, refresh) {
    const source = imageSource(detail, key);
    if (!source) return null;
    const figure = node('figure', '', 'a4k-series-drawing');
    const image = node('img');
    image.alt = meaningful(detail.mediaDetails?.[key]?.alt) || caption || '';
    image.loading = 'lazy';
    image.addEventListener('error', () => { figure.remove(); refresh(); }, { once:true, signal });
    image.src = source;
    figure.append(image);
    if (caption) figure.append(node('figcaption', caption));
    return figure;
}

function bindCurves(main, detail, fields, signal, refresh) {
    const section = main.querySelector('#performance-curves');
    const card = section?.querySelector('article');
    const list = card?.querySelector('.swn-catalog-figure-list');
    if (!list) return;
    const heading = card.querySelector('h3');
    heading.textContent = meaningful(fields.get('performance_curve_title')?.value) || 'Characteristics Curves';
    const notes = ['performance_curve_description', 'performance_test_conditions', 'performance_notes']
        .map(key => meaningful(fields.get(key)?.value)).filter(Boolean);
    card.querySelectorAll(':scope > p').forEach(item => item.remove());
    for (const note of notes) list.before(node('p', note));
    const figures = [];
    for (const key of Object.keys(detail.media || {})) {
        if (!/^performance_curve_\d+_image$/.test(key)) continue;
        const caption = meaningful(fields.get(key.replace(/_image$/, '_caption'))?.value);
        const figure = drawing(detail, key, caption, signal, refresh);
        if (figure) figures.push(figure);
    }
    list.replaceChildren(...figures);
    section.classList.remove('swn-catalog-optional-figure-section');
}

function bindPanel(article, fields, detail, signal, refresh) {
    const keys = article.dataset.swnSeriesKeys.split(' ');
    const has = key => keys.includes(key);
    const heading = article.querySelector('h3');
    const values = [];
    const notes = [];
    const images = [];
    let dimensions = false;
    let shared = false;
    const text = key => meaningful(fields.get(key)?.value);
    if (has('environment_operating_temperature')) {
        const index = keys.indexOf('environment_operating_temperature');
        if (!text('environment_operating_temperature')) keys[index] = 'series_operating_temperature';
        keys.splice(index + 1, 0, 'environment_storage_temperature');
    } else if (has('environment_storage_instructions')) {
        const index = keys.indexOf('environment_storage_temperature');
        if (index >= 0) keys.splice(index, 1);
        keys.push('environment_notes');
    } else if (has('tape_chip_per_reel')) {
        if (!text('tape_chip_per_reel') && text('series_spq_per_reel')) values.push(['Chips per Reel', text('series_spq_per_reel')]);
        notes.push(text('tape_notes'));
    } else if (has('tape_reel_size')) {
        images.push('tape_drawing');
    } else if (has('solder_reflow_max_times')) {
        images.push('solder_reflow_profile');
    } else if (has('solder_hand_notes')) {
        keys.splice(1, 0, 'solder_washing_notes');
        if (heading.textContent === 'Iron Soldering / Handling') heading.textContent = 'Hand Soldering & Handling';
    } else if (keys.some(key => key.startsWith('physical_'))) {
        dimensions = true;
        const pcb = imageSource(detail, 'physical_pcb_layout');
        const packages = ['physical_configuration_drawing', 'physical_dimension_drawing'];
        shared = Boolean(pcb && packages.some(key => imageSource(detail, key) === pcb));
        const isPcb = keys.some(key => key.startsWith('physical_pcb_'));
        if (isPcb) {
            notes.push(text('physical_pcb_notes'));
            if (!shared) images.push('physical_pcb_layout');
        } else {
            if (shared && heading.textContent === 'Configuration & Dimensions') heading.textContent = 'Configuration, Dimensions & PCB Layout';
            notes.push(text('physical_configuration_notes'), text('physical_dimension_notes'));
            images.push(...packages);
        }
        const prefix = isPcb ? 'physical_pcb_' : 'physical_dimension_';
        keys.length = 0;
        for (const key of fields.keys()) if (key.startsWith(prefix) && key.endsWith('_mm')) keys.push(key);
    } else return;
    for (const key of new Set(keys)) {
        const label = meaningful(fields.get(key)?.label);
        if (label && text(key)) values.push([label, text(key)]);
    }
    article.replaceChildren(heading);
    for (const note of notes.filter(Boolean)) article.append(node('p', note, 'swn-item-description'));
    const seen = new Set();
    for (const key of images) {
        const source = imageSource(detail, key);
        if (!source || seen.has(source)) continue;
        seen.add(source);
        const caption = shared && source === imageSource(detail, 'physical_pcb_layout')
            ? 'Package dimensions and recommended PCB layout' : '';
        const figure = drawing(detail, key, caption, signal, refresh);
        if (figure) article.append(figure);
    }
    if (!values.length) return;
    const list = dimensions ? node('dl', '', 'a4k-dimensions') : node('ul', '', 'swn-item-description');
    for (const [label, value] of values) {
        if (dimensions) list.append(node('dt', label), node('dd', value));
        else {
            const row = node('li');
            row.append(node('strong', label + ':'), ' ', value);
            list.append(row);
        }
    }
    article.append(list);
}

export function bindSeriesPresentation(main, detail, summary, signal, labels = {}) {
    const fields = new Map((detail.metadata || []).filter(field => field?.key && field.public !== false && field.type !== 'file')
        .map(field => [field.key, field]));
    const refresh = () => {
        for (const section of main.querySelectorAll('#environmental, #physical, #performance-curves, #tape-reel, #soldering')) {
            for (const card of section.querySelectorAll('article[data-swn-series-keys]')) {
                card.hidden = !card.querySelector('figure, ul, dl, p');
            }
            section.hidden = !section.querySelector('article:not([hidden]) :is(figure, ul, ol, dl, p, img[src]:not([src=""]))');
        }
        main.dispatchEvent(new CustomEvent('superworld:series-sections'));
    };
    bindSummary(main, summary, fields);
    bindCompliance(main, fields);
    bindDownloads(main, detail, fields, summary, labels);
    bindCurves(main, detail, fields, signal, refresh);
    for (const article of main.querySelectorAll('article[data-swn-series-keys]')) {
        bindPanel(article, fields, detail, signal, refresh);
    }
    const media = main.querySelector('.a4k-product-media');
    const image = media?.querySelector('.a4k-media-panel img');
    const source = imageSource(detail, 'series_product_image') || imageSource(summary, 'series_product_image');
    if (media) {
        media.hidden = !source || !image;
        if (image && source) {
            image.addEventListener('error', () => { media.hidden = true; }, {once:true, signal});
            if (image.src !== source) image.src = source;
        }
    }
    main.dataset.seriesBound = 'true';
    refresh();
}
