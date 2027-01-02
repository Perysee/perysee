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

/* Lueur · Perysee's small, first-party audience light. */
(() => {
    'use strict';
    const script = document.currentScript;
    if (!script || (window.lueur && window.lueur.version)) return;
    const site = script.dataset.site;
    if (!/^[a-f0-9-]{36}$/i.test(site || '')) return;
    const mode = script.dataset.mode === 'sessions' ? 'sessions' : 'pageviews';
    const required = script.dataset.consentRequired !== 'false';
    const endpoint = new URL('api/collect', script.src).href;
    const cookieName = 'perysee_lueur_' + site.replace(/-/g, '');
    const queue = Array.isArray(window.lueur) ? window.lueur.slice() : [];
    const idle = 1800000;
    const lifetime = 86400000;
    let allowed = !required;
    let given = false;
    let lastPath = null;
    // A browser its owner set aside: ?perysee=ignore keeps it out of the figures, ?perysee=count brings it back.
    let ignored = false;
    try {
        const choice = new URL(location.href).searchParams.get('perysee');
        if (choice === 'ignore') window.localStorage.setItem('perysee_ignore', '1');
        if (choice === 'count') window.localStorage.removeItem('perysee_ignore');
        ignored = window.localStorage.getItem('perysee_ignore') === '1';
    } catch (_) { /* Without storage the choice cannot be kept. */ }
    const blocked = () => ignored || navigator.doNotTrack === '1' || navigator.globalPrivacyControl === true || window.peryseeExclude === true || navigator.webdriver === true;
    const normalize = value => {
        let path = String(value).split(/[?#]/)[0];
        try { path = decodeURIComponent(path); } catch (_) { /* Keep invalid escapes as literal text. */ }
        return Array.from('/' + path.replace(/^\/+/, '').split('/').map(segment => /[\x00-\x1f\x7f@?#]/.test(segment) || /%[a-f0-9]{2}/i.test(segment) || /^\d+$/.test(segment) || /^[a-f0-9-]{32,}$/i.test(segment) || Array.from(segment).length > 80 ? ':redacted' : segment).join('/')).slice(0, 512).join('');
    };
    function readCookie() {
        const value = document.cookie.split('; ').find(part => part.startsWith(cookieName + '='));
        return value ? JSON.parse(decodeURIComponent(value.slice(cookieName.length + 1))) : null;
    }
    function session() {
        try {
            const now = Date.now();
            let record;
            try { record = readCookie(); } catch (_) { record = null; }
            if (!record || !/^[a-f0-9]{32}$/.test(record.id) || !Number.isFinite(record.last) || !Number.isFinite(record.born) || now - record.last >= idle || now - record.born >= lifetime || record.born > now || record.last > now) {
                const random = new Uint8Array(16);
                window.crypto.getRandomValues(random);
                record = { id: hex(random), born: now, last: now };
            }
            record.last = now;
            const seconds = Math.min(1800, Math.ceil((record.born + lifetime - now) / 1000));
            document.cookie = cookieName + '=' + encodeURIComponent(JSON.stringify(record)) + '; Path=/; SameSite=Lax; Max-Age=' + seconds + (location.protocol === 'https:' ? '; Secure' : '');
            return readCookie()?.id === record.id ? record.id : null;
        } catch (_) { return null; }
    }
    const campaignValue = value => !value || /[\x00-\x1f\x7f@\\/?#=&]/.test(value) || /[a-f0-9]{32,}/i.test(value) ? null : value.trim().slice(0, 100);
    const excluded = path => (script.dataset.excludePaths || '').split(',').filter(Boolean).some(rule => rule.endsWith('*') ? path.startsWith(rule.slice(0, -1)) : path === rule);
    function send(type, path, name, extra) {
        if (!allowed || blocked()) return;
        const cleaned = normalize(path || script.dataset.path || location.pathname);
        if (type === 'pageview' && cleaned === lastPath) return;
        if (excluded(cleaned)) return;
        const payload = { v: 1, site, type, mode, host: location.hostname, path: cleaned, consent: given, ref: null };
        if (/Macintosh/i.test(navigator.userAgent || '') && navigator.maxTouchPoints > 1) payload.device_hint = 'tablet';
        if (type === 'event') { payload.event_name = name; Object.assign(payload, extra); }
        try {
            const ref = new URL(document.referrer);
            if (['http:', 'https:'].includes(ref.protocol) && ref.hostname !== location.hostname) payload.ref = ref.protocol + '//' + ref.hostname;
        } catch (_) { /* No referrer or an unsupported address. */ }
        try {
            const params = new URL(location.href).searchParams;
            ['utm_source', 'utm_medium', 'utm_campaign'].forEach(key => { payload[key] = campaignValue(params.get(key)); });
        } catch (_) { /* Invalid location cannot prevent collection. */ }
        if (mode === 'sessions') {
            payload.session = session();
            if (!payload.session) return;
        }
        if (type === 'pageview') lastPath = cleaned;
        restore();
        pending.push([payload, Date.now()]);
        if (pending.length > 20) pending.shift();
        if (until > Date.now()) save();
        else if (pending.length > 19) flush();
        else if (!timer) arm(3000);
    }
    // Delivery (ADR 015): events wait up to 3 s and leave together, as one object or a list, in sends of at most
    // 30000 bytes, each element marked with the identifier `b` of the send that first carried it. A refusal for load
    // (429, 503, 508), a server or gateway error (500, 502, 504: pause drawn at random) or a network error pauses
    // sending. The waiting events stay in memory, and in the tab's
    // sessionStorage (without the session identifier) only after an explicit consent or in sessions mode without
    // consent required, so that the next page can send them once the pause is over.
    let pending = [], timer = 0, until = 0, fails = 0, restored = false, saved = false;
    const keep = () => given || (mode === 'sessions' && !required);
    const hex = values => Array.from(values, byte => byte.toString(16).padStart(2, '0')).join('');
    const bytes = text => { try { return encodeURIComponent(text).replace(/%../g, '-').length; } catch (_) { return text.length * 3; } };
    function arm(delay) {
        window.clearTimeout(timer);
        timer = window.setTimeout(flush, delay);
    }
    function forget() {
        saved = false;
        try { window.sessionStorage.removeItem(cookieName); } catch (_) { /* Unavailable storage holds nothing. */ }
    }
    function save() {
        if (!keep()) return;
        try {
            window.sessionStorage.setItem(cookieName, JSON.stringify({ until, fails, items: pending.map(([payload, at]) => [Object.assign({}, payload, { session: undefined }), at]) }));
            saved = true;
        } catch (_) { /* Without storage the pause lives in this page only. */ }
    }
    function restore() {
        if (restored || !keep()) return;
        restored = true;
        try {
            const state = JSON.parse(window.sessionStorage.getItem(cookieName));
            if (state && Array.isArray(state.items)) {
                saved = true;
                until = Math.min(+state.until || 0, Date.now() + 36e5);
                fails = +state.fails || 0;
                pending = state.items.filter(item => Array.isArray(item) && item[0] && item[0].site === site && item[1] > 0).concat(pending).slice(-20);
                if (until > Date.now()) arm(until - Date.now());
            }
        } catch (_) { /* Unreadable storage: nothing to send again. */ }
    }
    function back(batch, retry, spread = 1) {
        if (until <= Date.now()) fails++;
        let wait = retry ? (/^\d+$/.test(retry) ? retry * 1000 : Date.parse(retry) - Date.now()) : NaN;
        wait = wait === wait ? Math.min(Math.max(wait, 1e4), 36e5) : Math.min(6e4 * 2 ** (fails - 1), 9e5) * spread;
        until = Date.now() + wait;
        if (!allowed) return;
        pending = batch.concat(pending).slice(-20);
        save();
        arm(wait);
    }
    function flush() {
        window.clearTimeout(timer);
        timer = 0;
        if (!allowed || blocked()) return;
        restore();
        const now = Date.now();
        if (until > now) return arm(until - now);
        let id;
        const groups = [], parts = [];
        // Elements that already left once keep their `b` and leave together again; the server drops a `b` it has seen.
        pending.filter(item => now - item[1] <= 9e5).forEach(item => {
            const copy = Object.assign({}, item[0]), age = Math.floor((now - item[1]) / 1000), b = copy.b;
            if (age > 0) copy.age = age;
            if (mode === 'sessions' && !copy.session) copy.session = id === undefined ? (id = session()) : id;
            if (mode === 'sessions' && !copy.session) return;
            const size = bytes(JSON.stringify(copy)) + (b ? 0 : 23);
            if (size > 4096) return;
            const group = b && groups.find(other => other.b === b);
            if (group) { group.items.push([item, copy]); group.size += size + 1; } else groups.push({ b, items: [[item, copy]], size: size + 1 });
        });
        pending = [];
        if (saved) forget();
        groups.forEach(group => {
            const part = parts[parts.length - 1];
            if (part && part.size + group.size <= 3e4) { part.items.push(...group.items); part.size += group.size; } else parts.push({ items: group.items, size: group.size + 1 });
        });
        parts.forEach(part => {
            const random = new Uint8Array(8);
            try { window.crypto.getRandomValues(random); } catch (_) { random.forEach((_, i) => { random[i] = Math.random() * 256; }); }
            const b = hex(random), items = part.items.map(([item, copy]) => { if (!item[0].b) item[0].b = copy.b = b; return copy; });
            const batch = part.items.map(([item]) => item), body = JSON.stringify(items[1] ? items : items[0]);
            try {
                window.fetch(endpoint, { method: 'POST', mode: 'cors', credentials: 'omit', referrerPolicy: 'no-referrer', keepalive: true, headers: { 'Content-Type': 'text/plain;charset=UTF-8' }, body }).then(response => {
                    const status = response && response.status, read = name => response.headers && response.headers.get(name);
                    if ([429, 503, 508].includes(status)) return back(batch, read('Retry-After'));
                    // Behind a gateway every visitor fails at once: a random part of the pause keeps them from returning together.
                    if ([500, 502, 504].includes(status)) return back(batch, read('Retry-After'), 0.5 + Math.random() / 2);
                    if (status < 300) fails = 0;
                    const cut = debug && read('X-Perysee-Truncated');
                    if (cut) warn('the server shortened the properties (' + cut + ')');
                }, () => back(batch)).catch(() => {});
            } catch (_) {
                // Last resort, without status: a beacon follows the page's referrer policy, which fetch overrides above.
                try { navigator.sendBeacon(endpoint, new Blob([body], { type: 'text/plain;charset=UTF-8' })); } catch (_) { /* Analytics must never break the host page. */ }
            }
        });
    }
    let turned = null;
    function pageview(path) { const left = lastPath; if (turned) turned(); send('pageview', path); missing(left); searched(); }
    const debug = script.dataset.debug === 'true';
    const warn = message => { if (debug && window.console) window.console.warn('lueur: ' + message); };
    function track(name, options) {
        if (typeof name !== 'string' || !/^[a-zA-Z][a-zA-Z0-9_.:-]{0,63}$/.test(name)) return warn('event name ignored');
        const extra = {};
        if (options && typeof options === 'object') {
            const { value, props, id } = options;
            if (value !== undefined) {
                if (typeof value === 'number' && value >= 0 && value <= 1e9) extra.value = value;
                else warn('value must be a number between 0 and 1000000000');
            }
            if (id !== undefined) {
                if (/^[\x21-\x7e]{1,64}$/.test(typeof id === 'number' ? String(id) : id)) extra.id = String(id);
                else warn('id must be 1 to 64 printable characters without spaces');
            }
            if (props !== undefined) {
                const kept = Object.create(null);
                let count = 0;
                if (props && typeof props === 'object' && !Array.isArray(props)) {
                    Object.keys(props).forEach(raw => {
                        const key = raw.trim().toLowerCase();
                        const item = props[raw];
                        const text = ['string', 'number', 'boolean'].includes(typeof item) ? String(item).trim() : '';
                        if (!/^[a-z][a-z0-9_]{0,31}$/.test(key) || kept[key] !== undefined || !text || Array.from(text).length > 64) return warn('property "' + raw + '" ignored');
                        if (count >= 5) return warn('property "' + raw + '" ignored: at most 5 properties');
                        kept[key] = text;
                        count++;
                    });
                } else warn('props must be an object');
                if (count) extra.props = kept;
            }
        }
        send('event', null, name, extra);
    }
    // Automatic tracking (tracker 1.3.0, forms and search 1.4.0), each part enabled by an attribute of the script and sent through track(), so
    // consent, excluded paths and property limits apply: links to another domain (the domain only, never the address),
    // downloads from a closed list of extensions (the extension and the file name), and pages that were not found.
    const auto = name => script.dataset[name] === 'true';
    const allowedHosts = (script.dataset.allowedDomains || '').toLowerCase().split(',').filter(Boolean);
    const files = /\.(pdf|zip|docx|xlsx|pptx|csv|mp3|mp4|dmg|exe)$/i;
    const cut = text => Array.from(text).slice(0, 64).join('');
    if (auto('outbound') || auto('downloads')) document.addEventListener('click', event => {
        try {
            const link = event.target && event.target.closest && event.target.closest('a[href]');
            if (!link) return;
            const url = new URL(link.href, location.href);
            if (!['http:', 'https:'].includes(url.protocol)) return;
            const file = url.pathname.split('/').pop();
            const ext = files.exec(file);
            if (ext && auto('downloads')) {
                let name = file;
                try { name = decodeURIComponent(file); } catch (_) { /* Keep invalid escapes as literal text. */ }
                track('download', { props: { ext: ext[1].toLowerCase(), file: cut(name) } });
            } else if (auto('outbound') && url.hostname !== location.hostname && !allowedHosts.includes(url.hostname)) {
                track('outbound', { props: { domain: cut(url.hostname) } });
            }
        } catch (_) { /* Analytics must never break the host page. */ }
    }, true);
    // A page says it was not found with <meta name="perysee:status" content="404"> when the script has
    // data-not-found="auto", or with data-not-found="true" on its own script. Sent once per page, after its pageview.
    let missed = null;
    // Where a link led from: the page just left without a reload, a page of this site, or another site's domain.
    function linkedFrom(left) {
        let from = left;
        if (!from) {
            try {
                const ref = new URL(document.referrer);
                from = ref.hostname === location.hostname ? normalize(ref.pathname) : ref.hostname;
            } catch (_) { /* No referrer. */ }
        }
        return from && !excluded(from) ? { from: cut(from) } : {};
    }
    function missing(left) {
        const option = script.dataset.notFound;
        if ((option !== 'auto' && option !== 'true') || !allowed || blocked()) return;
        if (option === 'auto') {
            let status = null;
            try { const meta = document.querySelector('meta[name="perysee:status"]'); status = meta && meta.getAttribute('content'); } catch (_) { /* No meta tag. */ }
            if (String(status).trim() !== '404') return;
        }
        const path = normalize(script.dataset.path || location.pathname);
        if (path === missed) return;
        missed = path;
        // Where the broken link was: the page just left, the page of this site, or the other site's domain.
        track('not_found', { props: { path: cut(path), ...linkedFrom(left) } });
    }
    // The internal search of the site (tracker 1.4.0): data-search lists the parameters of the address that carry the
    // term ("q,s"); the term is lowered, folded and cut here, and sent once per page with the property term. When the
    // page holds the element data-search-empty names (a CSS selector), it also says empty="1": no result.
    const terms = (script.dataset.search || '').split(',').map(key => key.trim()).filter(Boolean);
    let searchedFor = null;
    function searched() {
        if (!terms.length || !allowed || blocked()) return;
        try {
            const query = new URL(location.href).searchParams;
            const raw = terms.map(key => query.get(key)).find(value => value && value.trim());
            if (!raw) return;
            const term = Array.from(raw.toLowerCase().replace(/\s+/g, ' ').trim()).slice(0, 48).join('').trim();
            const path = normalize(script.dataset.path || location.pathname);
            if (!term || path + ' ' + term === searchedFor) return;
            searchedFor = path + ' ' + term;
            const props = { term };
            const none = script.dataset.searchEmpty;
            if (none && document.querySelector(none)) props.empty = '1';
            track('site_search', { props });
        } catch (_) { /* Analytics must never break the host page. */ }
    }
    // JavaScript errors (tracker 1.5.0, data-errors): the message and the file and line, at most five different ones
    // per page. Addresses, e-mails and long numbers or identifiers leave the message; no stack trace is ever read.
    if (auto('errors')) {
        const seen = new Set();
        const failed = (text, file, line) => {
            try {
                const message = cut(String(text || '').replace(/^Uncaught (in promise)? ?/, '').replace(/[a-z]+:\/\/\S+|\S+@\S+|\d{5,}|[a-f0-9-]{16,}/gi, '…').replace(/\s+/g, ' ').trim());
                if (!message || message === 'Script error.' || seen.size > 4) return;
                const name = String(file || '').split(/[?#]/)[0].split('/').pop();
                const props = name ? { message, at: cut(name + ':' + line) } : { message };
                const key = message + props.at;
                if (seen.has(key)) return;
                seen.add(key);
                track('js_error', { props });
            } catch (_) { /* Reporting an error must never raise one. */ }
        };
        window.addEventListener('error', event => failed(event.message, event.filename, event.lineno));
        window.addEventListener('unhandledrejection', event => failed(event.reason));
    }
    // What is measured until the page is left (Web Vitals, reading) goes to its own address: counters, never events.
    const report = body => {
        try {
            window.fetch(new URL('api/vitals', script.src).href, { method: 'POST', mode: 'cors', credentials: 'omit', referrerPolicy: 'no-referrer', keepalive: true, headers: { 'Content-Type': 'text/plain;charset=UTF-8' }, body: JSON.stringify(body) }).catch(() => {});
        } catch (_) { /* A measure that cannot leave is lost, the page is not. */ }
    };
    // Web Vitals (tracker 1.5.0, data-vitals): the loading, reaction and stability of the loaded page, graded here and
    // sent once when it is first hidden. They are counters on the server, never events.
    if (auto('vitals') && window.PerformanceObserver) {
        const path = normalize(script.dataset.path || location.pathname);
        let lcp, inp, shift = 0, burst = 0, first = 0, last = 0, sent = false;
        const watch = (type, each, threshold) => {
            try {
                new window.PerformanceObserver(list => list.getEntries().forEach(each)).observe({ type, buffered: true, durationThreshold: threshold });
                return true;
            } catch (_) { return false; }
        };
        watch('largest-contentful-paint', entry => { lcp = entry.startTime; });
        const shifts = watch('layout-shift', entry => {
            if (entry.hadRecentInput) return;
            if (entry.startTime - last > 1000 || entry.startTime - first > 5000) { burst = 0; first = entry.startTime; }
            last = entry.startTime;
            shift = Math.max(shift, burst += entry.value);
        });
        const slower = entry => { if (!(inp >= entry.duration)) inp = entry.duration; };
        watch('event', entry => { if (entry.interactionId) slower(entry); }, 40);
        watch('first-input', slower);
        const grade = (value, good, poor) => value <= good ? 'g' : value <= poor ? 'm' : 'p';
        const measure = () => {
            if (sent || !allowed || blocked() || excluded(path) || lcp === undefined) return;
            sent = true;
            const body = { site, host: location.hostname, path, consent: given, lcp: grade(lcp, 2500, 4000) };
            if (inp !== undefined) body.inp = grade(inp, 200, 500);
            if (shifts) body.cls = grade(shift, 0.1, 0.25);
            report(body);
        };
        window.addEventListener('pagehide', measure);
        window.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') measure(); });
    }
    // Reading (tracker 1.6.0, data-reading): the time the page was on screen and how far down it was seen, sent when it
    // is hidden or left. A later send only carries what was added.
    if (auto('reading')) {
        let path, since, spent, depth, sent, first;
        const visible = () => document.visibilityState !== 'hidden';
        const start = () => { path = normalize(script.dataset.path || location.pathname); since = visible() ? Date.now() : 0; spent = depth = sent = 0; first = true; scrolled(); };
        const scrolled = () => {
            const height = document.documentElement && document.documentElement.scrollHeight;
            if (height) depth = Math.max(depth, Math.min(100, Math.round((window.scrollY + window.innerHeight) * 100 / height)));
        };
        const leave = () => {
            if (since) spent += Date.now() - since;
            since = 0;
            const time = Math.min(1800, Math.round(spent / 1000));
            if (!allowed || blocked() || excluded(path) || (!first && !time && depth <= sent)) return;
            report({ site, host: location.hostname, path, consent: given, time, depth, from: sent, first });
            spent = 0;
            sent = depth;
            first = false;
        };
        start();
        turned = () => {
            if (normalize(script.dataset.path || location.pathname) === path) return;
            leave();
            start();
        };
        window.addEventListener('scroll', scrolled, { passive: true });
        window.addEventListener('pagehide', leave);
        window.addEventListener('visibilitychange', () => { if (!visible()) leave(); else since = since || Date.now(); });
    }
    // Forms (tracker 1.4.0, data-forms): form_start at the first field touched, form_submit, form_error for a field
    // the browser refuses, and form_abandon when the page is left after a start without a submit. A form is named by
    // data-perysee-form, its id or the path of its action; a field by its name. What is typed is never read, and a
    // password or hidden field is never named. data-perysee-ignore leaves a form alone, so does a search form.
    if (auto('forms')) {
        const state = new Map();
        const typeOf = field => String(field.type || '').toLowerCase();
        const nameOf = field => ['password', 'hidden'].includes(typeOf(field)) ? '' : cut(String(field.name || field.id || '').trim());
        const formOf = field => field && (field.form || (field.closest && field.closest('form')));
        const searching = form => form.getAttribute('role') === 'search' || Array.from(form.elements || []).some(item => typeOf(item) === 'search' || terms.includes(item.name));
        const skip = (form, field) => !form || form.hasAttribute('data-perysee-ignore') || (form.closest && form.closest('[data-perysee-ignore]')) || searching(form) || ['submit', 'button', 'reset', 'image'].includes(typeOf(field));
        const idOf = form => {
            const named = form.getAttribute('data-perysee-form') || form.id;
            if (named) return cut(String(named).trim());
            try { return cut(normalize(new URL(form.getAttribute('action') || location.pathname, location.href).pathname)); } catch (_) { return cut(normalize(location.pathname)); }
        };
        const note = (form, field, event, extra) => {
            try {
                const id = idOf(form);
                if (!id) return null;
                const known = state.get(form) || { id, last: '', started: false, done: false, left: false, errors: new Set() };
                state.set(form, known);
                if (event) track(event, { props: extra(known) });
                return known;
            } catch (_) { return null; }
        };
        document.addEventListener('focusin', event => {
            const field = event.target;
            const form = formOf(field);
            if (skip(form, field)) return;
            const known = note(form, field);
            if (!known) return;
            const name = nameOf(field);
            if (name) known.last = name;
            if (!known.started) { known.started = true; track('form_start', { props: { form: known.id } }); }
        }, true);
        document.addEventListener('submit', event => {
            const form = event.target;
            if (!form || !form.getAttribute || skip(form, {})) return;
            const known = note(form, null, 'form_submit', item => ({ form: item.id }));
            if (known) known.done = true;
        }, true);
        document.addEventListener('invalid', event => {
            const field = event.target;
            const form = formOf(field);
            if (skip(form, field)) return;
            const name = nameOf(field);
            const known = note(form, field);
            if (!known || known.errors.has(name)) return;
            known.errors.add(name);
            track('form_error', { props: name ? { form: known.id, field: name } : { form: known.id } });
        }, true);
        const leave = () => state.forEach(known => {
            if (!known.started || known.done || known.left) return;
            known.left = true;
            track('form_abandon', { props: known.last ? { form: known.id, field: known.last } : { form: known.id } });
        });
        window.addEventListener('pagehide', leave);
        window.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') leave(); });
    }
    const api = {
        version: 1,
        consent(value) {
            given = value === true;
            allowed = given;
            if (!allowed) {
                // Also what an earlier page of the tab kept: removed, and never read again in this page.
                lastPath = null;
                pending = [];
                restored = true;
                window.clearTimeout(timer);
                timer = 0;
                forget();
                if (mode === 'sessions') {
                    try { document.cookie = cookieName + '=; Path=/; SameSite=Lax; Max-Age=0' + (location.protocol === 'https:' ? '; Secure' : ''); } catch (_) { /* A blocked cookie cannot be cleared. */ }
                }
            } else pageview();
        },
        pageview,
        track,
        push(command) {
            if (Array.isArray(command) && ['consent', 'pageview', 'track'].includes(command[0])) api[command[0]](...command.slice(1));
        }
    };
    window.lueur = api;
    ['pushState', 'replaceState'].forEach(method => {
        const original = history[method];
        try { history[method] = function (...args) {
            const result = original.apply(this, args);
            pageview();
            return result;
        }; } catch (_) { /* Some routers protect their history methods. */ }
    });
    window.addEventListener('popstate', () => pageview());
    window.addEventListener('pagehide', () => flush());
    window.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') flush(); });
    queue.forEach(command => api.push(command));
    pageview();
})();
