// A small browser for lueur.js in node:vm: cookies, a controllable clock and timers, fetch with status and headers,
// sendBeacon and sessionStorage. Not a test file itself (it does not end in .test.mjs).
import { runInNewContext } from 'node:vm';

export const site = 'c5d09ee1-e154-4625-b97c-6c8f8b27f103';
let entropy = 0;

/** A sessionStorage double; `throws` makes every access fail, as in some private modes. */
export function storage({ throws = false } = {}) {
    const items = new Map();
    const log = [];
    const guard = () => { if (throws) throw new Error('SecurityError'); };
    return {
        items, log,
        getItem(key) { guard(); log.push(['get', key]); return items.has(key) ? items.get(key) : null; },
        setItem(key, value) { guard(); log.push(['set', key]); items.set(key, String(value)); },
        removeItem(key) { guard(); log.push(['remove', key]); items.delete(key); },
    };
}

export function browser(source, {
    mode = 'pageviews', required = true, jar = new Map(), signal = false, now = 100000000, queue = undefined, cookiesBlocked = false,
    debug = false, headers = {}, respond = () => ({ status: 204 }), beacon = undefined, session = storage(), clock = null,
} = {}) {
    let reads = 0, writes = 0;
    const time = clock ?? { now };
    const timers = [];
    let nextTimer = 1;
    const requests = [], warnings = [], listeners = {};
    const dataset = { site, mode, consentRequired: String(required), ...(debug ? { debug: 'true' } : {}) };
    const document = { currentScript: { dataset, src: 'https://stats.example.com/lueur.js' }, visibilityState: 'visible' };
    Object.defineProperty(document, 'cookie', {
        get() { reads++; if (cookiesBlocked) return ''; return [...jar].map(([key, value]) => key + '=' + value).join('; '); },
        set(value) { writes++; if (cookiesBlocked) return; const [pair] = value.split(';'); const index = pair.indexOf('='); if (value.includes('Max-Age=0')) jar.delete(pair.slice(0, index)); else jar.set(pair.slice(0, index), pair.slice(index + 1)); },
    });
    const location = { protocol: 'https:', hostname: 'example.com', pathname: '/', href: 'https://example.com/' };
    const history = { pushState(_state, _title, path) { const url = new URL(path, location.href); location.pathname = url.pathname; location.href = url.href; }, replaceState(_state, _title, path) { const url = new URL(path, location.href); location.pathname = url.pathname; location.href = url.href; } };
    const record = (via, url, body, options) => {
        const parsed = JSON.parse(body);
        const request = { via, url, options, body, batch: Array.isArray(parsed), items: Array.isArray(parsed) ? parsed : [parsed] };
        request.data = request.items[0];
        requests.push(request);
        return request;
    };
    const navigator = { globalPrivacyControl: signal };
    if (beacon !== undefined) navigator.sendBeacon = (url, blob) => { if (!beacon) return false; record('beacon', url, blob.text, { type: blob.type }); return true; };
    class Blob { constructor(parts, options = {}) { this.text = parts.join(''); this.type = options.type; this.size = Buffer.byteLength(this.text); } }
    const context = { document, location, history, navigator, URL, Uint8Array, Blob, Date: class extends Date { static now() { return time.now; } } };
    context.window = {
        lueur: queue, console: { warn: message => warnings.push(message) },
        crypto: { getRandomValues(bytes) { for (let i = 0; i < bytes.length; i++) bytes[i] = (entropy++ % 256); } },
        fetch(url, options) {
            const request = record('fetch', url, options.body, options);
            const answer = respond(request);
            if (answer === 'throw') { requests.pop(); throw new TypeError('Failed to execute fetch'); }
            if (answer === 'error') return Promise.reject(new Error('offline'));
            const all = { ...headers, ...(answer.headers ?? {}) };
            return Promise.resolve({ status: answer.status, headers: answer.noHeaders ? undefined : { get: name => all[name] ?? null } });
        },
        addEventListener(name, callback) { (listeners[name] ??= []).push(callback); },
        setTimeout(callback, delay) { const id = nextTimer++; timers.push({ id, at: time.now + Math.max(0, delay || 0), callback }); return id; },
        clearTimeout(id) { const index = timers.findIndex(timer => timer.id === id); if (index >= 0) timers.splice(index, 1); },
    };
    if (session) Object.defineProperty(context.window, 'sessionStorage', { get() { if (session === 'blocked') throw new Error('SecurityError'); return session; } });
    runInNewContext(source, context);
    const page = {
        context, jar, requests, warnings, timers, storage: session,
        api: context.window.lueur,
        reads: () => reads, writes: () => writes,
        dispatch(name) { (listeners[name] ?? []).forEach(callback => callback()); },
        hide() { document.visibilityState = 'hidden'; page.dispatch('visibilitychange'); },
        /** Moves the clock, running the timers that fall due in order. */
        advance(milliseconds) {
            const end = time.now + milliseconds;
            for (;;) {
                timers.sort((a, b) => a.at - b.at || a.id - b.id);
                const due = timers[0];
                if (!due || due.at > end) break;
                timers.shift();
                time.now = Math.max(time.now, due.at);
                due.callback();
            }
            time.now = end;
            return page;
        },
        /** Lets promise callbacks (fetch answers) run. */
        settle: () => new Promise(resolve => setImmediate(resolve)),
        /** Every element sent so far, in order, whatever the grouping (after the 3 s delay has passed). */
        sent() { page.advance(3000); return requests.flatMap(request => request.items.map(data => ({ data, options: request.options, request }))); },
    };
    return page;
}
