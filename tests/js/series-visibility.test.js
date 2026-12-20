import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';
import { bindSeriesPresentation, publicSeriesFacets, publicSeriesFields } from '../../assets/js/series-presentation.js';

test('series fields follow API order, hide empty and private fields, and retain zero and false', () => {
    const facets = publicSeriesFacets([
        {key: 'empty', values: ['N/A', '—', 'Not specified', {value: 12, count: 0}]},
        {key: 'current', values: [{value: 0, count: 3}, null, 'TBD']},
        {key: 'allowed', values: [false]},
        {key: 'private', public: false, values: ['internal']},
    ]);
    assert.deepEqual(facets.map(f => f.values), [[], [{value: 0, count: 3}], [false]]);
    const fields = publicSeriesFields([
        {key: 'sku', required: true}, {key: 'empty'}, {key: 'allowed'}, {key: 'private'},
        {key: 'length', required: true}, {key: 'current'}, {key: 'note', public: false, required: true},
        {key: 'diagram', type: 'image', required: true}, {key: 'doc', type: 'file', required: true},
    ], facets);
    assert.deepEqual(fields.map(f => f.key), ['allowed', 'length', 'current']);
});

test('native presentation hides unsupported certifications, downloads and empty engineering sections', t => {
    const {window} = new JSDOM(`<main>
        <div class="a4k-compliance"><div>Compliance</div><div>Unavailable</div></div>
        <div class="a4k-summary-grid"></div><div class="a4k-spec-mini"></div>
        <section id="downloads"><div class="a4k-download-grid"><article>Unavailable</article></div></section>
        <section id="performance-curves"><article><h3></h3><div class="swn-catalog-figure-list"></div></article></section>
        <section id="environmental"><article data-swn-series-keys="environment_operating_temperature">
          <h3>Operating Conditions</h3><p>Unavailable</p>
        </article></section>
    </main>`);
    const globals = {document:globalThis.document, CustomEvent:globalThis.CustomEvent};
    t.after(() => { Object.assign(globalThis, globals); window.close(); });
    globalThis.document = window.document;
    globalThis.CustomEvent = window.CustomEvent;
    const main = document.querySelector('main');
    let refreshed = 0;
    main.addEventListener('superworld:series-sections', () => refreshed++);
    const value = (key, display, status = 'available') => ({key, label:key, display, status});
    const summary = { specificationSummary:[
        value('series_product_type', 'Chip Bead'), value('frequency', '100 MHz'),
        value('frequency', 'duplicate'), value('current', 'N/A'), value('missing', 12, 'invalid'),
    ] };
    const detail = {metadata:[
        {key:'compliance_rohs', value:'Not compliant'},
        {key:'compliance_reach', value:'Pending certification'},
        {key:'compliance_halogen_free', value:true, public:false},
        {key:'compliance_aec_q200', value:'Meets AEC-Q200 standard'},
        {key:'series_spq_per_reel', value:'10000'},
        {key:'environment_operating_temperature', label:'Operating Temperature', value:'—'},
    ]};
    bindSeriesPresentation(main, detail, summary, new window.AbortController().signal);
    assert.equal(refreshed, 1);
    assert.equal(main.querySelectorAll('.a4k-compliance [data-series-field]').length, 1);
    assert.match(main.querySelector('.a4k-compliance').textContent, /AEC-Q200/);
    assert.equal(main.querySelector('.a4k-summary-grid').textContent, 'frequency100 MHz');
    assert.match(main.querySelector('.a4k-spec-mini').textContent, /10,000/);
    for (const id of ['downloads', 'performance-curves', 'environmental']) {
        assert.equal(main.querySelector('#' + id).hidden, true);
    }
});
