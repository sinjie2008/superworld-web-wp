import {getApi, localUrl} from './api.js';
import {getCart} from './cart.js';
import {ProductCategories, escapeHtml as esc} from './categories.js';

const identityKey = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
const referenceLabels = {length: 'Length (mm)', width: 'Width (mm)', height: 'Height (mm)', impedance: 'Impedance (Ω)', dcr: 'DCR (mΩ)', irms: 'Irms (mA)', isat: 'Isat (mA)', inductance: 'Inductance (μH)'};
const fieldLabel = key => referenceLabels[String(key).replace(/^acf[.\s_]+/i, '').toLowerCase()] || String(key).replace(/^acf[.\s_]+/i, '').replace(/\b\w/g, letter => letter.toUpperCase());
const populated = object => Object.entries(object && typeof object === 'object' && !Array.isArray(object) ? object : {}).filter(([, value]) => value !== null && value !== undefined && value !== '' && ['string', 'number', 'boolean'].includes(typeof value));
const safeAsset = value => {
    try {
        const url = new URL(value, window.location.href);
        return value && ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password ? url.href : '';
    } catch { return ''; }
};

export function normalizeType(value, config) {
    if (typeof value !== 'string' || value.length > 120) return null;
    const literal = value.trim().toLowerCase();
    if (Object.hasOwn(config.types || {}, literal)) return literal;
    const normalized = literal.replace(/[_+\-]+/g, ' ').replace(/\s+/g, ' ');
    return config.aliases?.[normalized] || null;
}

function supportCount() {
    return [...document.querySelectorAll('[data-sw-form-component]')].filter(root => {
        try { return JSON.parse(root.dataset.config).kind === 'support'; } catch { return false; }
    }).length;
}

function uuid() {
    if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = [...bytes].map(byte => byte.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

export class FormComponent {
    constructor(root, config) {
        this.root = root;
        this.config = config;
        this.labels = config.buttonLabels || {};
        this.rules = config.formConfig;
        this.api = getApi(config);
        this.events = new AbortController();
        this.form = root.querySelector('[data-submission-form]');
        this.submitButton = root.querySelector('[data-form-submit]');
        this.status = root.querySelector('[data-form-status]');
        this.submitting = false;
        this.errorId = 0;
        this.idempotencyStorage = `swf-request:${location.pathname}:${config.kind}:${config.key}`;
        this.idempotencyKey = this.readIdempotencyKey();
        const signal = this.events.signal;
        this.form.addEventListener('submit', event => { event.preventDefault(); void this.submit(); }, {signal});
        this.form.addEventListener('input', event => this.clearFieldError(event.target), {signal});
        this.form.addEventListener('change', event => this.clearFieldError(event.target), {signal});
        this.form.addEventListener('click', event => {
            if (!event.target.closest('[data-new-request]')) return;
            try { sessionStorage.removeItem(this.idempotencyStorage); } catch { /* Optional storage. */ }
            this.idempotencyKey = this.readIdempotencyKey();
            this.message('Your details are ready for a new request. Review them and submit when ready.');
            this.submitButton.focus();
        }, {signal});
        root.querySelector('[data-form-back]')?.addEventListener('click', () => {
            if (history.length > 1) history.back();
            else location.assign(config.searchUrl);
        }, {signal});
        void this.api.startSession().catch(error => this.message(error.message, true));
        if (config.kind === 'support') {
            this.typeControl = root.querySelector('[data-support-request-type]');
            this.applyType(this.typeFromUrl());
            this.typeControl.addEventListener('change', () => { this.applyType(this.typeControl.value); this.syncTypeUrl(); }, {signal});
            window.addEventListener('popstate', () => this.applyType(this.typeFromUrl()), {signal});
            this.categories = new ProductCategories(root.querySelector('[data-support-category]'), this.api, signal, this.labels.categories);
            this.file = root.querySelector('[data-support-file]');
            this.file.addEventListener('change', () => this.validateFile(), {signal});
        } else {
            this.cart = getCart(config);
            this.unsubscribe = this.cart.subscribe(() => this.paintCart());
            root.addEventListener('click', event => this.cartClick(event), {signal});
            void this.initializeCart();
        }
        this.syncSubmit();
        if (config.turnstile) this.mountChallenge();
    }

    mountChallenge() {
        const challenge = this.config.turnstile;
        const unavailable = () => this.message('Security verification is unavailable. Please reload the page and try again.', true);
        if (challenge.unavailable || !window.turnstile) { unavailable(); return; }
        const container = document.createElement('div');
        this.submitButton.parentElement.before(container);
        window.turnstile.ready(() => {
            if (this.events.signal.aborted) return;
            try {
                this.widget = window.turnstile.render(container, {
                    sitekey: challenge.sitekey, action: challenge.action, size: 'flexible',
                    'response-field': false,
                    'error-callback': () => { unavailable(); },
                    'expired-callback': () => this.resetChallenge(),
                });
            } catch { unavailable(); }
        });
    }

    resetChallenge() {
        if (this.widget != null) window.turnstile.reset(this.widget);
    }

    readIdempotencyKey() {
        let key;
        try { key = sessionStorage.getItem(this.idempotencyStorage); } catch { /* Storage can be disabled. */ }
        if (!identityKey.test(key || '')) key = uuid();
        try { sessionStorage.setItem(this.idempotencyStorage, key); } catch { /* In-memory retries remain idempotent. */ }
        return key;
    }

    typeFromUrl() {
        const params = new URL(location.href).searchParams;
        const candidates = [params.get(this.config.queryPrefix + 'type')];
        if (params.has(this.config.queryPrefix + 'event')) candidates.push('book-appointment');
        if (supportCount() === 1 && !this.config.disableLegacyQuery) {
            for (const key of ['type', 'request', 'support', 'inquiry', 'help']) candidates.push(params.get(key));
            if (this.eventFromUrl(params) !== null) candidates.push('book-appointment');
            const first = params.entries().next().value;
            if (first && !first[0].startsWith('swf_')) candidates.push(first[1] || first[0]);
        }
        return candidates.map(value => normalizeType(value, this.rules)).find(Boolean) || normalizeType(this.config.initialType, this.rules) || 'general-inquiry';
    }

    eventFromUrl(params = new URL(location.href).searchParams) {
        const keys = [this.config.queryPrefix + 'event'];
        if (supportCount() === 1 && !this.config.disableLegacyQuery) keys.push('event');
        for (const key of keys) {
            // Missing means office mode. Blank, array and duplicate identifiers fail closed.
            if ([...params.keys()].some(name => name.startsWith(key + '['))) return '';
            const values = params.getAll(key);
            if (values.length) return values.length === 1 ? values[0] : '';
        }
        return null;
    }

    async setAppointment(slug) {
        if (this.appointmentSlug === slug) return;
        this.appointmentSlug = slug;
        this.eventRequest?.abort();
        const location = this.form.elements.namedItem('appointment_location');
        const note = this.root.querySelector('[data-appointment-event]');
        const eventMode = slug !== null;
        this.eventBlocked = eventMode;
        if (!eventMode && note.hidden) return; // Keep the existing office controls and any restored values.
        note.hidden = !eventMode;
        note.classList.remove('is-error');
        note.setAttribute('role', 'status');
        note.textContent = eventMode ? 'Checking event availability…' : '';
        this.clearFieldError(location);
        if (eventMode) location.setAttribute('aria-describedby', note.id);
        else location.removeAttribute('aria-describedby');
        const controls = ['preferred_date_1', 'preferred_date_2'].map(name => {
            const old = this.form.elements.namedItem(name);
            this.clearFieldError(old);
            const control = document.createElement(eventMode ? 'select' : 'input');
            if (eventMode) control.add(new Option('Select date', ''));
            else control.type = 'date';
            control.name = name;
            control.id = old.id;
            if (old.dataset.required) control.dataset.required = old.dataset.required;
            old.replaceWith(control);
            return control;
        });
        if (!eventMode) {
            location.replaceChildren(...this.rules.locations.map(label => new Option(label, label)));
            return;
        }

        location.replaceChildren(new Option('Event appointment', 'event:'));
        const request = this.eventRequest = new AbortController();
        try {
            if (!slug || !this.config.urls.event) throw new Error();
            const url = new URL(localUrl(this.config.urls.event));
            url.searchParams.set('event', slug);
            const event = await this.api.send(url.href, {signal: request.signal});
            if (request.signal.aborted) return;
            if (event.slug !== slug || !event.title || !Array.isArray(event.dates) || !event.dates.length) throw new Error();
            const format = new Intl.DateTimeFormat('en-GB', {day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC'});
            for (const control of controls) {
                for (const date of event.dates) control.add(new Option(format.format(new Date(date + 'T00:00:00Z')), date));
            }
            location.replaceChildren(new Option(event.title, 'event:' + slug, true, true));
            note.textContent = [event.location, event.booth ? 'Booth ' + event.booth : 'Booth to be confirmed'].filter(Boolean).join(' · ');
            this.eventBlocked = false;
        } catch (error) {
            if (request.signal.aborted) return;
            note.classList.add('is-error');
            note.setAttribute('role', 'alert');
            note.textContent = error.code === 'superworld_event_unavailable' || !slug
                ? 'This event is unavailable or has ended. Please choose an upcoming event from the calendar.'
                : 'Event details could not be loaded. Please reload the page before booking.';
        }
        this.syncSubmit();
    }

    applyType(type) {
        this.type = normalizeType(type, this.rules) || 'general-inquiry';
        this.typeControl.value = this.type;
        if (this.type === 'book-appointment') void this.setAppointment(this.eventFromUrl());
        const sections = [[this.root.querySelector('[data-contact-business]'), this.type !== 'anonymous'], [this.root.querySelector('[data-appointment-fields]'), this.type === 'book-appointment']];
        for (const [section, active] of sections) {
            section.hidden = !active;
            for (const control of section.querySelectorAll('input,select,textarea')) {
                control.disabled = !active;
                if (!active) this.clearFieldError(control);
            }
        }
        const required = new Set(this.rules.required?.[this.type] || []);
        for (const control of this.form.querySelectorAll('[name]')) {
            if (Object.hasOwn(this.rules.fields || {}, control.name)) control.required = !control.disabled && required.has(control.name);
        }
        this.root.dataset.formType = this.type;
        this.syncSubmit();
    }

    syncTypeUrl() {
        const url = new URL(location.href);
        url.searchParams.set(this.config.queryPrefix + 'type', this.type);
        if (supportCount() === 1 && !this.config.disableLegacyQuery) url.searchParams.set('type', this.type);
        history.replaceState(history.state, '', url.href);
    }

    validateFile() {
        const file = this.file.files?.[0];
        const name = this.root.querySelector('[data-support-file-name]');
        const status = this.root.querySelector('[data-support-file-status]');
        let error = '';
        if (file) {
            const extension = file.name.split('.').pop().toLowerCase();
            if (!(this.rules.extensions || []).includes(extension)) error = 'Choose a PDF, Word, Excel, PNG or JPEG file.';
            else if (file.size > (this.rules.maxFileBytes || this.config.attachmentMaxBytes)) error = 'This file is larger than 6 MB. Please choose a smaller file.';
        }
        name.textContent = file?.name || 'No file selected';
        status.textContent = error || 'Maximum allowed file size is 6 MB';
        status.classList.toggle('is-error', Boolean(error));
        this.file.setCustomValidity(error);
        return !error;
    }

    async initializeCart() {
        this.cartMessage('');
        try { await this.cart.initialize(); }
        catch (error) {
            if (this.events.signal.aborted) return;
            this.cartMessage(error.message, true, true);
            if (!this.cart.loaded) this.paintCart();
        }
    }

    cartClick(event) {
        const button = event.target.closest('button');
        if (!button || button.disabled || this.submitting) return;
        if (button.matches('[data-cart-retry]')) { void this.initializeCart(); return; }
        let request;
        if (button.matches('[data-cart-clear]')) request = this.cart.clear();
        else if (button.hasAttribute('data-cart-remove')) request = this.cart.remove(Number(button.dataset.cartRemove));
        else if (button.hasAttribute('data-cart-quantity')) {
            const item = this.cart.items.find(item => String(item.id) === button.dataset.cartQuantity);
            if (item) request = this.cart.adjust(item.id, Number(button.dataset.delta));
        }
        if (request) {
            this.cartMessage('');
            void request.catch(error => { if (!this.events.signal.aborted) this.cartMessage(error.message, true, true); });
        }
    }

    paintCart() {
        if (this.events.signal.aborted) return;
        const container = this.root.querySelector('[data-cart-container]');
        const focused = document.activeElement;
        const focusId = focused?.getAttribute('data-cart-quantity') || focused?.getAttribute('data-cart-remove');
        const focusDelta = focused?.getAttribute('data-delta');
        if (container.contains(focused) && focusId) this.cartFocus = {id: focusId, delta: focusDelta};
        const changed = this.renderedItems !== this.cart.items || this.renderedLoaded !== this.cart.loaded;
        if (changed) {
            if (!this.cart.loaded) container.innerHTML = '<div class="inquiry-empty" role="status">Loading selected products…</div>';
            else if (!this.cart.items.length) container.innerHTML = `<div class="inquiry-empty"><h3>Your inquiry cart is empty.</h3><a class="button" href="${esc(this.config.searchUrl)}">${esc(this.labels.products || 'Search Products')}</a></div>`;
            else container.innerHTML = this.cart.items.map((item, index) => this.cartRow(item, index)).join('');
            this.renderedItems = this.cart.items;
            this.renderedLoaded = this.cart.loaded;
        }
        this.root.querySelector('[data-cart-actions]').hidden = !this.cart.items.length;
        container.setAttribute('aria-busy', String(this.cart.busy));
        this.root.querySelectorAll('[data-cart-clear],[data-cart-remove],[data-cart-quantity]').forEach(button => { button.disabled = this.cart.busy || this.submitting; });
        if (this.cartFocus && !this.cart.busy) {
            const current = document.activeElement;
            if (current === document.body || !current?.isConnected || container.contains(current)) {
                const replacement = [...container.querySelectorAll('[data-cart-quantity],[data-cart-remove]')].find(button => (button.dataset.cartQuantity || button.dataset.cartRemove) === this.cartFocus.id && button.getAttribute('data-delta') === this.cartFocus.delta);
                (replacement || container.querySelector('[data-cart-remove],a'))?.focus({preventScroll: true});
            }
            this.cartFocus = null;
        }
        this.syncSubmit();
    }

    cartRow(item, index) {
        const sku = item.sku || item.name || item.series || 'Product';
        const dimensions = populated(item.dimensions);
        const dimKeys = new Set(dimensions.map(([key]) => key));
        const specs = populated(item.specifications).filter(([key]) => !dimKeys.has(key) && key.trim().toLowerCase() !== 'spq');
        const cell = (label, value) => '<div><dt>' + esc(label) + '</dt><dd>' + value + '</dd></div>';
        const dims = ['Length','Width','Height'].map(axis => { const pair = dimensions.find(([key]) => fieldLabel(key).toLowerCase().replaceAll(' ', '') === (axis.toLowerCase() + '(mm)')); if (!pair) return null; const decimal = String(pair[1]).trim().replace(/\s*mm$/i,''); return /^[0-9]+(?:[.][0-9]+)?$/.test(decimal) ? decimal : null; });
        const dimHtml = dims.every(Boolean) ? cell('L × W × H', esc(dims.join(' × ') + ' mm'))
            : dimensions.length ? dimensions.map(([k,v])=>cell(fieldLabel(k),esc(v))).join('') : cell('Dimensions','Unavailable');
        const packingKeys = ['spq','acf.spq','series_spq_per_reel','tape_chip_per_reel'];
        const candidates = [...(item.fields||[]).filter(f=>packingKeys.includes(f.key)).map(f=>({...f,value:item.values?.[f.key]})), ...packingKeys.flatMap(k=>(item.metadata||[]).filter(f=>f.key===k))];
        const packing = candidates.find(x=>x.value!==null&&x.value!==undefined&&String(x.value).trim()!=='');
        const spq = packing?.value ?? item.spq;
        const kind = packing?.label?.match(/\bper\s+(.+)$/i)?.[1]?.toLowerCase();
        const spqHtml = spq===null||spq===undefined||String(spq).trim()==='' ? 'Unavailable' : esc((kind?'('+kind+') : ':'')+spq);
        const categories = Array.isArray(item.categoryPath) && item.categoryPath.length ? item.categoryPath : [item.category || 'Unavailable'];
        const image = safeAsset(item.image);
        const pdf = safeAsset(item.pdf || item.datasheet);
        const imageHtml = image ? '<img src="' + esc(image) + '" alt="' + esc(sku) + '" width="168" height="112" loading="lazy">' : '<span class="cart-image-unavailable">Image unavailable</span>';
        const link = pdf ? '<a class="cart-download" href="' + esc(pdf) + '" target="_blank" rel="noopener" download aria-label="' + esc(this.labels.download || 'Download') + ' specification for ' + esc(sku) + '">' + esc(this.labels.download || 'Download') + '</a>' : 'PDF unavailable';
        const source = item.catalogSource === 'snapshot' ? '<p class="cart-data-source">Synchronized catalog data</p>' : '';
        const values = specs.length ? specs.map(([k,v])=>cell(fieldLabel(k),esc(v))).join('') : cell('Technical specifications','Unavailable');
        return '<div class="cart-row" data-cart-row="' + esc(item.id) + '"><div class="cart-number"><span class="cart-item-label">Item </span>' + (index+1) + '</div>'
            + '<div class="cart-product"><div class="cart-product-top"><div class="cart-image">' + imageHtml + '</div><div class="cart-product-copy"><h3>' + esc(sku) + '</h3>' + source
            + '<p class="cart-series">' + esc(item.series || '—') + ' <span>· Part ID ' + esc(item.id) + '</span></p><dl class="cart-dimensions">' + dimHtml + cell('SPQ',spqHtml) + '</dl></div>'
            + '<div class="cart-category"><strong>Category</strong><p>' + categories.map(esc).join(' &gt; ') + '</p></div></div><dl class="cart-specs">' + values + cell('Specification',link) + '</dl></div>'
            + '<div class="cart-quantity"><span class="cart-quantity-label">Quantity</span><div class="quantity"><button type="button" data-cart-quantity="' + esc(item.id) + '" data-delta="1" aria-label="Increase quantity for ' + esc(sku) + '">+</button>'
            + '<output aria-label="Quantity for ' + esc(sku) + '">' + esc(item.quantity) + '</output><button type="button" data-cart-quantity="' + esc(item.id) + '" data-delta="-1" aria-label="Decrease quantity for ' + esc(sku) + '">−</button></div>'
            + '<button class="cart-remove" type="button" data-cart-remove="' + esc(item.id) + '" aria-label="' + esc(this.labels.remove || 'Remove') + ' ' + esc(sku) + ' from inquiry">' + esc(this.labels.remove || 'Remove') + '</button></div></div>';
    }


    cartMessage(text, error = false, retry = false) {
        const status = this.root.querySelector('[data-cart-status]');
        status.setAttribute('role', error ? 'alert' : 'status');
        status.textContent = text;
        if (retry) {
            status.append(document.createTextNode(' '));
            const button = document.createElement('button');
            button.type = 'button'; button.dataset.cartRetry = ''; button.textContent = this.labels.retry || 'Retry cart';
            status.append(button);
        }
    }

    syncSubmit() {
        this.submitButton.disabled = this.submitting || (this.type === 'book-appointment' && this.eventBlocked)
            || (this.cart ? !this.cart.loaded || !this.cart.items.length || this.cart.busy : false);
        this.submitButton.textContent = this.submitting ? (this.labels.submitting || 'Submitting…') : (this.labels.submit || 'Submit');
    }

    clearFieldError(control) {
        if (!control?.getAttribute) return;
        control.removeAttribute('aria-invalid');
        const id = control.dataset.errorId;
        if (id) {
            this.root.querySelectorAll('[data-field-error]').forEach(element => { if (element.id === id) element.remove(); });
            const remaining = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(value => value && value !== id);
            if (remaining.length) control.setAttribute('aria-describedby', remaining.join(' '));
            else control.removeAttribute('aria-describedby');
            delete control.dataset.errorId;
        }
    }

    showErrors(fields) {
        let first;
        for (const [name, message] of Object.entries(fields || {})) {
            const control = name === 'categories' ? this.root.querySelector('[data-support-category-trigger]') : this.form.elements.namedItem(name.replace(/^fields\./, ''));
            if (!control?.setAttribute || control.disabled) continue;
            this.clearFieldError(control);
            const error = document.createElement('small');
            error.className = 'sw-field-error'; error.id = `${this.root.id}-error-${++this.errorId}`; error.dataset.fieldError = ''; error.textContent = String(message);
            (control.closest('.field,.support-field,.support-consent,.inquiry-consent') || control.parentElement).append(error);
            control.setAttribute('aria-invalid', 'true');
            control.setAttribute('aria-describedby', `${control.getAttribute('aria-describedby') || ''} ${error.id}`.trim());
            control.dataset.errorId = error.id;
            first ||= control;
        }
        first?.focus();
    }

    message(text, error = false, success = false) {
        this.status.textContent = text;
        this.status.setAttribute('role', error ? 'alert' : 'status');
        this.status.classList.toggle('is-success', success);
    }

    async submit() {
        if (this.submitting || this.events.signal.aborted) return;
        if (this.type === 'book-appointment' && this.eventBlocked) return;
        if (this.file && !this.validateFile()) { this.file.reportValidity(); return; }
        if (!this.form.reportValidity()) return;
        if (this.cart && (!this.cart.loaded || !this.cart.items.length || this.cart.busy)) {
            this.message('Select at least one product before submitting your inquiry.', true); return;
        }
        this.form.querySelectorAll('[aria-invalid=true]').forEach(control => this.clearFieldError(control));
        this.message('');
        this.submitting = true;
        this.syncSubmit();
        if (this.cart) this.paintCart();
        this.form.setAttribute('aria-busy', 'true');
        try {
            const session = await this.api.startSession();
            const fields = {};
            for (const name of Object.keys(this.rules.fields || {})) {
                const control = this.form.elements.namedItem(name);
                if (control && !control.disabled) fields[name] = control.type === 'checkbox' ? control.checked : control.value;
            }
            const payload = {
                kind: this.config.kind, type: this.config.kind === 'support' ? this.type : 'inquiry',
                idempotencyKey: this.idempotencyKey, fields,
                categories: this.categories?.selected() || [],
                website_confirm: this.form.elements.namedItem('website_confirm')?.value || '', startedAt: session.startedAt,
            };
            if (this.config.turnstile) {
                const token = this.widget != null && window.turnstile?.getResponse(this.widget);
                if (!token) throw new Error('Complete the security check before submitting. Reload if it did not load.');
                payload.turnstileToken = token;
            }
            const body = new FormData();
            body.append('payload', JSON.stringify(payload));
            const file = this.file?.files?.[0];
            if (file) body.append('attachment', file, file.name);
            const result = await this.api.request('submit', {method: 'POST', body, signal: this.events.signal});
            if (typeof result.reference !== 'string' || !result.reference) throw new Error('The save confirmation was incomplete. Your details are retained; please retry.');
            if (this.events.signal.aborted) return;
            const activeType = this.type;
            this.form.reset();
            if (this.typeControl) this.applyType(activeType);
            this.categories?.reset();
            if (this.file) this.validateFile();
            try { sessionStorage.removeItem(this.idempotencyStorage); } catch { /* Optional storage. */ }
            this.idempotencyKey = this.readIdempotencyKey();
            if (this.cart) await this.cart.refresh().then(() => this.cart.channel?.postMessage({changed: true})).catch(() => this.cart.accept({items: []}, true));
            this.message(`Thank you. Your ${this.config.kind === 'inquiry' ? 'inquiry' : 'request'} has been received. Reference: ${result.reference}`, false, true);
            this.status.focus({preventScroll: true});
            this.root.dispatchEvent(new CustomEvent('superworld:form-submitted', {bubbles: true, detail: {reference: result.reference, kind: this.config.kind}}));
        } catch (error) {
            if (this.events.signal.aborted) return;
            this.message(error.message || 'The request could not be saved. Your details are retained. Please try again.', true);
            this.showErrors(error.fields);
            if (error.code === 'superworld_form_idempotency') {
                const button = document.createElement('button');
                button.type = 'button'; button.dataset.newRequest = ''; button.textContent = this.labels.restart || 'Start a new request';
                this.status.append(document.createTextNode(' '), button);
            }
        } finally {
            if (!this.events.signal.aborted) {
                this.submitting = false;
                this.resetChallenge();
                this.form.removeAttribute('aria-busy');
                this.syncSubmit();
                if (this.cart) this.paintCart();
            }
        }
    }

    destroy() {
        this.events.abort();
        this.eventRequest?.abort();
        if (this.widget != null) window.turnstile.remove(this.widget);
        this.unsubscribe?.();
    }
}
