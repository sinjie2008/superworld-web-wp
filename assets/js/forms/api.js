const clients = new Map();

export class FormRequestError extends Error {
    constructor(message, code = '', fields = {}, status = 0) {
        super(message);
        this.name = 'FormRequestError';
        this.code = code;
        this.fields = fields && typeof fields === 'object' ? fields : {};
        this.status = status;
    }
}

export function localUrl(value) {
    const url = new URL(value, window.location.href);
    if (url.origin !== window.location.origin || !['http:', 'https:'].includes(url.protocol) || url.username || url.password) {
        throw new TypeError('A same-origin form endpoint is required.');
    }
    return url.href;
}

/** One anonymous credential per REST endpoint, shared by all form islands on the page. */
export class FormApi {
    constructor(urls) {
        this.urls = Object.fromEntries(Object.entries(urls).map(([key, value]) => [key, localUrl(value)]));
        this.session = null;
        this.pendingSession = null;
    }

    async startSession(force = false) {
        if (!force && this.session && Date.now() - this.session.startedAt < 23 * 60 * 60 * 1000) return this.session;
        if (this.pendingSession) return this.pendingSession;
        this.pendingSession = this.send(this.urls.session, {method: 'GET'}).then(data => {
            if (typeof data.token !== 'string' || !Number.isFinite(data.startedAt)) throw new FormRequestError('Your form session could not be started. Please try again.');
            this.session = data;
            return data;
        }).finally(() => { this.pendingSession = null; });
        return this.pendingSession;
    }

    async request(operation, {method = 'GET', body, signal, retry = true} = {}) {
        if (!this.urls[operation]) throw new FormRequestError('This form service is unavailable.');
        const session = await this.startSession();
        const headers = {'X-SW-Form-Token': session.token};
        if (body && !(body instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(body);
        }
        try {
            return await this.send(this.urls[operation], {method, body, headers, signal});
        } catch (error) {
            if (retry && error.code === 'superworld_form_session') {
                await this.startSession(true);
                // A submission's elapsed-time proof belongs to the exact issued token.
                if (operation === 'submit') throw new FormRequestError('Your form session has been refreshed. Your details are retained; please review and submit again.', error.code);
                return this.request(operation, {method, body: typeof body === 'string' ? JSON.parse(body) : body, signal, retry: false});
            }
            throw error;
        }
    }

    async send(url, {method = 'GET', body, headers = {}, signal} = {}) {
        const controller = new AbortController();
        let timedOut = false;
        const abort = () => controller.abort();
        if (signal?.aborted) controller.abort();
        else signal?.addEventListener('abort', abort, {once: true});
        const timer = window.setTimeout(() => { timedOut = true; controller.abort(); }, 30000);
        try {
            const response = await fetch(url, {method, body, headers: {Accept: 'application/json', ...headers}, credentials: 'same-origin', cache: 'no-store', signal: controller.signal});
            let payload;
            try { payload = await response.json(); } catch { throw new FormRequestError('The form service returned an invalid response. Your details are retained.', 'invalid_response', {}, response.status); }
            if (!response.ok || payload?.success !== true || !payload.data || typeof payload.data !== 'object') {
                throw new FormRequestError(typeof payload?.message === 'string' ? payload.message : 'The request could not be saved. Please try again.', payload?.code || '', payload?.data?.fields || payload?.fields, response.status);
            }
            return payload.data;
        } catch (error) {
            if (error instanceof FormRequestError) throw error;
            if (signal?.aborted) throw error;
            throw new FormRequestError(timedOut ? 'The request timed out. Your details are retained; retry to confirm whether it was saved.' : 'The form service could not be reached. Your details are retained. Please try again.', timedOut ? 'timeout' : 'network');
        } finally {
            window.clearTimeout(timer);
            signal?.removeEventListener('abort', abort);
        }
    }
}

export function getApi(config) {
    const key = localUrl(config.urls.session);
    if (!clients.has(key)) clients.set(key, new FormApi(config.urls));
    return clients.get(key);
}
