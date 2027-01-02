/**
 * This file is part of Perysee.
 *
 * Copyright (C) 2026 Matteo Ribardière
 * SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception
 *
 * Perysee is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3, with the
 * Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
 */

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
    debug = false, headers = {}, respond = () => ({ status: 204 }), beacon = undefined, session = storage(), clock = null, local = storage(),
    attributes = {}, webdriver = false, random = null, status = null, path = '/', present = [], referrer = undefined,
} = {}) {
    let reads = 0, writes = 0;
    const time = clock ?? { now };
    const timers = [];
    let nextTimer = 1;
    const requests = [], warnings = [], listeners = {}, documentListeners = {};
    // Extra script attributes by their dataset name, e.g. { outbound: 'true', allowedDomains: 'shop.example.com' }.
    const dataset = { site, mode, consentRequired: String(required), ...(debug ? { debug: 'true' } : {}), ...attributes };
    const document = {
        currentScript: { dataset, src: 'https://stats.example.com/lueur.js' }, visibilityState: 'visible', referrer, documentElement: { scrollHeight: 3200 },
        addEventListener(name, callback, capture) { (documentListeners[name] ??= []).push({ callback, capture }); },
        // Only the status meta tag of a page is modelled: <meta name="perysee:status" content="...">.
        querySelector(selector) {
            if (present.includes(selector)) return { selector };
            return status !== null && selector.includes('perysee:status') ? { content: status, getAttribute: name => (name === 'content' ? status : null) } : null;
        },
    };
    Object.defineProperty(document, 'cookie', {
        get() { reads++; if (cookiesBlocked) return ''; return [...jar].map(([key, value]) => key + '=' + value).join('; '); },
        set(value) { writes++; if (cookiesBlocked) return; const [pair] = value.split(';'); const index = pair.indexOf('='); if (value.includes('Max-Age=0')) jar.delete(pair.slice(0, index)); else jar.set(pair.slice(0, index), pair.slice(index + 1)); },
    });
    const location = { protocol: 'https:', hostname: 'example.com', pathname: new URL(path, 'https://example.com').pathname, search: new URL(path, 'https://example.com').search, href: new URL(path, 'https://example.com').href };
    const move = path => { const url = new URL(path, location.href); location.pathname = url.pathname; location.search = url.search; location.href = url.href; };
    const history = { pushState(_state, _title, path) { move(path); }, replaceState(_state, _title, path) { move(path); } };
    const record = (via, url, body, options) => {
        const parsed = JSON.parse(body);
        const request = { via, url, options, body, batch: Array.isArray(parsed), items: Array.isArray(parsed) ? parsed : [parsed] };
        request.data = request.items[0];
        requests.push(request);
        return request;
    };
    const navigator = { globalPrivacyControl: signal, webdriver };
    if (beacon !== undefined) navigator.sendBeacon = (url, blob) => { if (!beacon) return false; record('beacon', url, blob.text, { type: blob.type }); return true; };
    class Blob { constructor(parts, options = {}) { this.text = parts.join(''); this.type = options.type; this.size = Buffer.byteLength(this.text); } }
    const context = { document, location, history, navigator, URL, Uint8Array, Blob, Date: class extends Date { static now() { return time.now; } } };
    context.window = {
        scrollY: 0, innerHeight: 800,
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
    context.window.localStorage = local;
    if (session) Object.defineProperty(context.window, 'sessionStorage', { get() { if (session === 'blocked') throw new Error('SecurityError'); return session; } });
    // PerformanceObserver as far as lueur.js reads it: entries are given by page.perf(type, entries).
    const observers = {};
    context.window.PerformanceObserver = class { constructor(callback) { this.callback = callback; } observe({ type }) { observers[type] = this.callback; } };
    // A fixed draw makes the jittered pauses exact.
    if (random !== null) context.Math = Object.assign(Object.create(Math), { random: () => random });
    runInNewContext(source, context);
    const page = {
        context, document, history, jar, requests, warnings, timers, storage: session,
        api: context.window.lueur, local,
        perf(type, ...entries) { observers[type]?.({ getEntries: () => entries }); return page; },
        reads: () => reads, writes: () => writes,
        dispatch(name) { (listeners[name] ?? []).forEach(callback => callback()); },
        /** A window event with its details (error, unhandledrejection). */
        emit(name, event) { (listeners[name] ?? []).forEach(callback => callback(event)); return page; },
        /** Listeners registered on document, with whether they capture. */
        documentListeners,
        /**
         * A click on an element inside a link (or on nothing when href is null), as the capturing listeners on document
         * see it. The link is resolved against the page address like an HTMLAnchorElement.
         */
        click(href, { inside = true } = {}) {
            const link = href === null ? null : (() => { const url = new URL(href, location.href); return { href: url.href, hostname: url.hostname, pathname: url.pathname, protocol: url.protocol }; })();
            const target = { closest: selector => (link && /a\[href\]|^a$/.test(selector) ? link : null) };
            if (link) link.closest = () => link;
            (documentListeners.click ?? []).forEach(({ callback }) => callback({ target: inside ? target : link, type: 'click' }));
            return page;
        },
        /** A DOM event (focusin, submit, invalid…) on `target`, as the capturing listeners of document see it. */
        fire(name, target) {
            (documentListeners[name] ?? []).forEach(({ callback }) => callback({ target, type: name }));
            return page;
        },
        hide() { document.visibilityState = 'hidden'; page.dispatch('visibilitychange'); },
        show() { document.visibilityState = 'visible'; page.dispatch('visibilitychange'); return page; },
        scroll(y) { context.window.scrollY = y; page.dispatch('scroll'); return page; },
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

/**
 * A form and its fields, as far as lueur.js reads them: attributes, an id, an action, a role, and the fields with a
 * name, a type and a value (which the tracker must never read).
 */
export function form({ id = '', action = '/contact', attributes = {}, fields = ['email', 'message'] } = {}) {
    const element = {
        id, tagName: 'FORM',
        getAttribute: name => (name === 'action' ? action : (attributes[name] ?? null)),
        hasAttribute: name => name in attributes,
        closest: selector => (selector === 'form' || (selector.includes('data-perysee-ignore') && 'data-perysee-ignore' in attributes) ? element : null),
    };
    const list = fields.map(field => {
        const { name, type = 'text', value = 'a secret value' } = typeof field === 'string' ? { name: field } : field;
        const control = { name, id: '', type, tagName: 'INPUT', form: element, closest: selector => (selector === 'form' ? element : null) };
        Object.defineProperty(control, 'value', { get() { throw new Error('the tracker must never read a value'); }, enumerable: false });
        control.secret = value;
        return control;
    });
    element.fields = list;
    element.elements = list;
    return element;
}
