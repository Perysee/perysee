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

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { browser, site, storage } from './harness.mjs';

const sources = ['resources/js/lueur.js', 'public/tracker/lueur.v1.js'];
const key = 'perysee_lueur_' + site.replace(/-/g, '');

for (const file of sources) {
    const source = readFileSync(file, 'utf8');
    test(`${file}: consent gates all collection, cookies and storage`, () => {
        const page = browser(source, { mode: 'sessions' });
        assert.equal(page.sent().length, 0); assert.equal(page.reads(), 0); assert.equal(page.writes(), 0);
        assert.deepEqual(page.storage.log, [], 'The tab storage is not touched before consent.');
        page.api.consent(true);
        const sent = page.sent();
        assert.equal(sent.length, 1); assert.equal(page.jar.size, 1);
        assert.equal(sent[0].options.credentials, 'omit');
        assert.equal(sent[0].options.referrerPolicy, 'no-referrer');
        page.api.consent(false); assert.equal(page.jar.size, 0);
        page.api.pageview('/other'); assert.equal(page.sent().length, 1);
    });
    test(`${file}: no-identifier mode never reads or writes cookies`, () => {
        const page = browser(source, { required: false });
        const sent = page.sent();
        assert.equal(sent.length, 1); assert.equal(sent[0].data.consent, false);
        assert.equal(page.reads(), 0); assert.equal(page.writes(), 0); assert.equal(sent[0].data.session, undefined);
        page.context.history.pushState(null, '', '/about?email=secret');
        page.api.pageview('/about');
        assert.equal(page.sent().length, 2); assert.equal(page.sent()[1].data.path, '/about');
    });
    test(`${file}: session persists across pages, expires after idle, and is bounded to 24h`, () => {
        const first = browser(source, { mode: 'sessions', required: false });
        const second = browser(source, { mode: 'sessions', required: false, jar: first.jar, now: 100001000 });
        assert.equal(first.sent()[0].data.session, second.sent()[0].data.session);
        second.advance(1800001); second.api.pageview('/new');
        assert.notEqual(second.sent()[0].data.session, second.sent()[1].data.session);
        second.advance(86400001); second.api.pageview('/later');
        assert.notEqual(second.sent()[1].data.session, second.sent()[2].data.session);
    });
    test(`${file}: privacy signals prevent collection even after explicit activation`, () => {
        const page = browser(source, { required: false, mode: 'sessions', signal: true });
        page.api.consent(true); assert.equal(page.sent().length, 0); assert.equal(page.reads(), 0); assert.equal(page.writes(), 0);
        assert.deepEqual(page.storage.log, []);
    });
    test(`${file}: obvious identifiers and sensitive URL parts are removed before transmission`, () => {
        const page = browser(source, { required: false });
        page.api.pageview('/users/123/a%40example.com?token=secret#secret');
        assert.equal(page.sent()[1].data.path, '/users/:redacted/:redacted');
    });
    test(`${file}: a queued objection prevents automatic collection on the next page`, () => {
        const page = browser(source, { required: false, queue: [['consent', false]] });
        assert.equal(page.sent().length, 0);
    });
    test(`${file}: blocked cookies never manufacture one session per page`, () => {
        const page = browser(source, { mode: 'sessions', required: false, cookiesBlocked: true });
        page.api.pageview('/other'); assert.equal(page.sent().length, 0);
    });
    test(`${file}: duplicate script execution produces no duplicate pageview`, () => {
        const page = browser(source, { required: false });
        runInNewContext(source, page.context); assert.equal(page.sent().length, 1);
    });
    test(`${file}: network failures never cause unhandled page errors`, async () => {
        const page = browser(source, { required: false, respond: () => 'error' });
        assert.equal(page.sent().length, 1);
        await page.settle();
        assert.equal(page.requests.length, 1);
    });
}

for (const file of sources) {
    const source = readFileSync(file, 'utf8');
    test(`${file}: custom events use consent, bounded names and queue commands`, () => {
        const page = browser(source);
        page.api.track('signup'); assert.equal(page.sent().length, 0);
        page.api.consent(true); page.api.track('signup');
        assert.equal(page.sent()[1].data.type, 'event');
        assert.equal(page.sent()[1].data.event_name, 'signup');
        page.api.push(['track', 'checkout']); assert.equal(page.sent()[2].data.event_name, 'checkout');
        page.api.track('email@example.com'); page.api.track('a'.repeat(65));
        assert.equal(page.sent().length, 3);
        page.api.consent(false); page.api.track('blocked'); assert.equal(page.sent().length, 3);
    });
    test(`${file}: only referrer hostname and authorized campaign fields leave the page`, () => {
        const page = browser(source);
        page.context.document.referrer = 'https://search.example.org/private?email=a@example.com';
        page.context.location.href = 'https://example.com/?utm_source=news&utm_medium=email&utm_campaign=launch&email=private';
        page.api.consent(true);
        const [sent] = page.sent();
        assert.equal(sent.data.ref, 'https://search.example.org');
        assert.equal(sent.data.utm_source, 'news');
        assert.equal(sent.data.utm_campaign, 'launch');
        assert.equal(sent.request.body.includes('private'), false);
    });
}

for (const file of sources) {
    const source = readFileSync(file, 'utf8');
    test(`${file}: shared canonical paths never decode private data twice`, () => {
        const page = browser(source, { required: false });
        for (const fixture of JSON.parse(readFileSync('tests/Fixtures/paths.json', 'utf8'))) {
            page.api.pageview('/separator');
            page.api.pageview(fixture.input);
            assert.equal(page.sent().at(-1).data.path, fixture.expected);
        }
    });
    test(`${file}: only the iPad desktop-mode hint is sent and no raw agent leaves the page`, () => {
        const page = browser(source);
        page.context.navigator.userAgent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X) Safari/605';
        page.context.navigator.maxTouchPoints = 5;
        page.api.consent(true);
        assert.equal(page.sent().at(-1).data.device_hint, 'tablet');
        assert.equal(page.requests.at(-1).body.includes('Macintosh'), false);
    });
}

for (const file of sources) {
    const source = readFileSync(file, 'utf8');
    test(`${file}: SPA route hooks and popstate count one view per useful navigation`, () => {
        const page = browser(source, { required: false, queue: [['pageview', '/']] });
        assert.equal(page.sent().length, 1);
        page.context.history.pushState(null, '', '/pricing?utm_source=chatgpt.com');
        page.api.pageview('/pricing');
        page.context.history.replaceState(null, '', '/pricing?different=query');
        assert.equal(page.sent().length, 2);
        assert.equal(page.sent()[1].data.utm_source, 'chatgpt.com');
        page.context.location.pathname = '/'; page.context.location.href = 'https://example.com/';
        page.dispatch('popstate'); page.dispatch('popstate');
        assert.equal(page.sent().length, 3);
    });
}

// Delivery batching and back-off (ADR 015).
const loaded = (source, options = {}) => browser(source, { required: false, ...options });
for (const file of sources) {
    const source = readFileSync(file, 'utf8');
    test(`${file}: events wait 3 seconds after the first one and leave together as a list`, () => {
        const page = loaded(source);
        page.advance(1000);
        page.api.track('signup'); page.api.track('checkout');
        assert.equal(page.requests.length, 0);
        page.advance(1999);
        assert.equal(page.requests.length, 0);
        page.advance(1);
        assert.equal(page.requests.length, 1);
        const [request] = page.requests;
        assert.equal(request.via, 'fetch');
        assert.equal(request.batch, true);
        assert.equal(request.options.keepalive, true);
        assert.equal(request.options.headers['Content-Type'], 'text/plain;charset=UTF-8');
        assert.deepEqual(request.items.map(item => item.type), ['pageview', 'event', 'event']);
        assert.deepEqual(request.items.map(item => item.age), [3, 2, 2]);
        assert.deepEqual(request.items.map(item => item.v), [1, 1, 1]);
        page.advance(60000);
        assert.equal(page.requests.length, 1, 'Nothing is sent twice.');
    });
    test(`${file}: a single event leaves as the plain object of format v1`, () => {
        const page = loaded(source);
        page.advance(3000);
        assert.equal(page.requests.length, 1);
        assert.equal(page.requests[0].batch, false);
        assert.equal(page.requests[0].data.type, 'pageview');
        assert.equal(page.requests[0].data.age, 3);
    });
    test(`${file}: twenty waiting events leave at once, without age`, () => {
        const page = loaded(source);
        for (let i = 0; i < 18; i++) page.api.track('step');
        assert.equal(page.requests.length, 0);
        page.api.track('step');
        assert.equal(page.requests.length, 1);
        assert.equal(page.requests[0].items.length, 20);
        assert.equal(page.requests[0].items.some(item => 'age' in item), false);
        page.api.track('after'); page.advance(3000);
        assert.equal(page.requests.length, 2);
        assert.equal(page.requests[1].batch, false);
    });
    test(`${file}: leaving the page sends what waits with a keepalive fetch that carries no referrer, even with a beacon`, () => {
        for (const leave of [page => page.dispatch('pagehide'), page => page.hide()]) {
            const page = loaded(source, { beacon: true });
            page.context.location.href = 'https://example.com/account?email=private';
            page.api.track('signup');
            page.dispatch('visibilitychange');
            assert.equal(page.requests.length, 0, 'A visible tab keeps waiting.');
            leave(page);
            assert.equal(page.requests.length, 1);
            const [request] = page.requests;
            assert.equal(request.via, 'fetch');
            assert.equal(request.url, 'https://stats.example.com/api/collect');
            assert.equal(request.options.keepalive, true);
            assert.equal(request.options.referrerPolicy, 'no-referrer');
            assert.equal(request.options.credentials, 'omit');
            assert.equal(request.options.method, 'POST');
            assert.equal(request.options.headers['Content-Type'], 'text/plain;charset=UTF-8');
            assert.equal(request.items.length, 2);
            page.advance(10000); page.dispatch('pagehide');
            assert.equal(page.requests.length, 1, 'Nothing waits any more.');
        }
    });
    test(`${file}: the beacon is the last resort, when fetch is missing or throws at once`, () => {
        const missing = loaded(source, { beacon: true });
        missing.context.window.fetch = undefined;
        missing.dispatch('pagehide');
        assert.deepEqual(missing.requests.map(request => [request.via, request.options.type]), [['beacon', 'text/plain;charset=UTF-8']]);
        const throwing = loaded(source, { beacon: true, respond: () => 'throw' });
        throwing.dispatch('pagehide');
        assert.deepEqual(throwing.requests.map(request => request.via), ['beacon']);
        const neither = loaded(source, { respond: () => 'throw' });
        assert.doesNotThrow(() => neither.dispatch('pagehide'));
        assert.equal(neither.requests.length, 0);
    });
    test(`${file}: a 429 pauses sending for Retry-After seconds, then everything is sent again with its age`, async () => {
        let status = 429;
        const page = loaded(source, { beacon: true, respond: () => ({ status, headers: { 'Retry-After': '120' } }) });
        page.advance(3000);
        await page.settle();
        status = 204;
        page.api.track('during');
        for (let i = 0; i < 25; i++) page.api.track('more');
        page.dispatch('pagehide');
        page.advance(119000);
        assert.equal(page.requests.length, 1, 'Nothing leaves during the pause, not even on pagehide.');
        page.advance(1000);
        assert.equal(page.requests.length, 2);
        assert.equal(page.requests[1].via, 'fetch');
        const replay = page.requests[1].items;
        assert.equal(replay.length, 20, 'At most 20 wait; the oldest are dropped.');
        assert.equal(replay[0].event_name, 'more');
        assert.equal(replay.at(-1).age, 120);
    });
    test(`${file}: Retry-After as an HTTP date, and its bounds`, async () => {
        for (const [retry, pause] of [[null, 300000], ['1', 10000], ['99999', 3600000], ['soon', 60000]]) {
            const clock = { now: 100000000 };
            const value = retry ?? new Date(clock.now + 3000 + 300000).toUTCString();
            let status = 503;
            const page = loaded(source, { clock, respond: () => ({ status, headers: { 'Retry-After': value } }) });
            page.advance(3000);
            await page.settle();
            status = 204;
            page.advance(pause - 1);
            assert.equal(page.requests.length, 1, String(retry));
            page.api.track('late');
            page.advance(1);
            assert.equal(page.requests.length, 2, String(retry));
        }
    });
    test(`${file}: network errors double the pause up to 15 minutes and a success resets it`, async () => {
        let answer = 'error';
        const page = loaded(source, { respond: () => answer });
        page.advance(3000);
        await page.settle();
        let count = 1;
        for (const pause of [60000, 120000, 240000, 480000, 900000, 900000]) {
            page.advance(pause - 1);
            assert.equal(page.requests.length, count, `still paused before ${pause}`);
            page.api.track('fresh'); // the first ones pass 15 minutes on the way
            page.advance(1);
            assert.equal(page.requests.length, ++count, `sent after ${pause}`);
            await page.settle();
        }
        answer = { status: 508 };
        page.advance(899999); page.api.track('fresh'); page.advance(1);
        await page.settle();
        answer = { status: 204 };
        page.advance(899999); page.api.track('fresh'); page.advance(1);
        await page.settle();
        assert.equal(page.requests.length, count + 2);
        const before = page.requests.length;
        answer = 'error';
        page.api.track('again'); page.advance(3000);
        await page.settle();
        page.advance(60000);
        assert.equal(page.requests.length, before + 2, 'After a success the pause starts again at one minute.');
    });
    test(`${file}: the next page sends again what the previous one kept, once the pause is over`, async () => {
        const clock = { now: 100000000 };
        const shared = storage();
        const first = loaded(source, { clock, session: shared, queue: [['consent', true]], respond: () => ({ status: 429, headers: { 'Retry-After': '30' } }) });
        first.api.track('kept');
        first.advance(3000);
        await first.settle();
        assert.ok(shared.items.has(key), 'The pause and the waiting events are kept in the tab.');
        clock.now += 10000;
        const early = loaded(source, { clock, session: shared, queue: [['consent', true]] });
        early.advance(3000);
        assert.equal(early.requests.length, 0, 'Still paused on the next page.');
        early.advance(17000);
        assert.equal(early.requests.length, 1, 'Sent at the end of the pause.');
        assert.deepEqual(early.requests[0].items.map(item => [item.type, item.age]), [['pageview', 33], ['event', 33], ['pageview', 20]]);
        assert.equal(shared.items.has(key), false);
    });
    test(`${file}: a page loaded after the pause sends the kept events with its own`, async () => {
        const clock = { now: 100000000 };
        const shared = storage();
        const first = loaded(source, { clock, session: shared, queue: [['consent', true]], respond: () => ({ status: 503, headers: { 'Retry-After': '10' } }) });
        first.advance(3000);
        await first.settle();
        clock.now += 60000;
        const next = loaded(source, { clock, session: shared, queue: [['consent', true]] });
        next.advance(3000);
        assert.equal(next.requests.length, 1);
        assert.deepEqual(next.requests[0].items.map(item => item.age), [66, 3]);
    });
    test(`${file}: events older than 15 minutes are dropped`, async () => {
        let answer = { status: 429, headers: { 'Retry-After': '3600' } };
        const page = loaded(source, { respond: () => answer });
        page.advance(3000);
        await page.settle();
        answer = { status: 204 };
        page.advance(3600000 - 600000);
        page.api.track('recent');
        page.advance(600000);
        assert.equal(page.requests.length, 2);
        assert.deepEqual(page.requests[1].items.map(item => [item.event_name, item.age]), [['recent', 600]]);
    });
    test(`${file}: withdrawing consent empties the queue and the kept events`, async () => {
        const shared = storage();
        const page = browser(source, { session: shared, respond: () => ({ status: 429, headers: { 'Retry-After': '30' } }) });
        page.api.consent(true);
        page.advance(3000);
        await page.settle();
        assert.ok(shared.items.has(key));
        page.api.track('waiting');
        page.api.consent(false);
        assert.equal(shared.items.has(key), false);
        page.advance(60000); page.dispatch('pagehide');
        assert.equal(page.requests.length, 1);
    });
    test(`${file}: kept events carry no session identifier, which is added back when they leave`, async () => {
        const clock = { now: 100000000 };
        const shared = storage();
        const jar = new Map();
        const first = browser(source, { mode: 'sessions', required: false, jar, clock, session: shared, respond: () => ({ status: 429, headers: { 'Retry-After': '10' } }) });
        first.advance(3000);
        await first.settle();
        const id = first.requests[0].data.session;
        assert.match(id, /^[a-f0-9]{32}$/);
        assert.equal(shared.items.get(key).includes(id), false);
        assert.doesNotMatch(shared.items.get(key), /"session"/);
        clock.now += 20000;
        const next = browser(source, { mode: 'sessions', required: false, jar, clock, session: shared });
        next.advance(3000);
        assert.deepEqual(next.requests[0].items.map(item => item.session), [id, id]);
    });
    test(`${file}: without usable storage the pause holds in the page only`, async () => {
        for (const session of [storage({ throws: true }), 'blocked', null]) {
            let status = 429;
            const page = loaded(source, { session, respond: () => ({ status, headers: { 'Retry-After': '20' } }) });
            page.advance(3000);
            await page.settle();
            status = 204;
            page.api.track('during');
            page.advance(19999);
            assert.equal(page.requests.length, 1);
            page.advance(1);
            assert.equal(page.requests.length, 2);
            assert.equal(page.requests[1].items.length, 2);
        }
    });
    test(`${file}: other refusals neither pause nor send again`, async () => {
        const page = loaded(source, { respond: () => ({ status: 422 }) });
        page.advance(3000);
        await page.settle();
        page.api.track('next');
        page.advance(3000);
        assert.equal(page.requests.length, 2);
        assert.deepEqual(page.requests[1].items.map(item => item.event_name), ['next']);
    });
}
