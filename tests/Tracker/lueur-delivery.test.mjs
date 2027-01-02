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

// Delivery after review (ADR 015): withdrawal across pages, storage only with a basis, size limits, batch identifiers.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { browser, site, storage } from './harness.mjs';

const sources = ['resources/js/lueur.js', 'public/tracker/lueur.v1.js'];
const key = 'perysee_lueur_' + site.replace(/-/g, '');
const busy = (seconds = 30) => () => ({ status: 429, headers: { 'Retry-After': String(seconds) } });
const writes = shared => shared.log.filter(([action]) => action === 'set');
const bytes = text => Buffer.byteLength(text);
// A canonical path of 487 characters and 1926 bytes: six segments of 80 four-byte characters (longer ones are redacted).
const long = i => '/' + Array.from({ length: 6 }, (_, k) => String.fromCodePoint(0x20000 + i * 6 + k).repeat(80)).join('/');

for (const file of sources) {
    const source = readFileSync(file, 'utf8');

    test(`${file}: consent(false) on a later page removes what an earlier page kept`, async () => {
        const clock = { now: 100000000 };
        const shared = storage();
        const first = browser(source, { clock, session: shared, queue: [['consent', true]], respond: busy() });
        first.api.track('before');
        first.advance(3000);
        await first.settle();
        assert.ok(shared.items.has(key));
        clock.now += 60000;
        const second = browser(source, { clock, session: shared });
        second.api.consent(false);
        assert.equal(shared.items.has(key), false, 'The entry of the previous page is removed.');
        second.api.consent(true);
        second.advance(3000);
        assert.equal(second.requests.length, 1);
        assert.deepEqual(second.requests[0].items.map(item => item.type), ['pageview'], 'The old events never leave.');
    });

    test(`${file}: consent(false) prevents any later restoration in the page`, async () => {
        const clock = { now: 100000000 };
        const shared = storage();
        const first = browser(source, { clock, session: shared, queue: [['consent', true]], respond: busy() });
        first.advance(3000);
        await first.settle();
        clock.now += 60000;
        const second = browser(source, { clock, session: shared });
        second.api.consent(false);
        assert.equal(shared.items.has(key), false);
        shared.items.set(key, JSON.stringify({ until: 0, fails: 0, items: [[{ v: 1, site, type: 'event', event_name: 'ghost' }, clock.now]] }));
        second.api.consent(true);
        second.advance(3000);
        assert.deepEqual(second.requests.flatMap(request => request.items.map(item => item.type)), ['pageview']);
    });

    // The tab storage is written only with an explicit consent, or in sessions mode without consent required.
    for (const [mode, required, consent, kept] of [
        ['pageviews', false, null, false],
        ['pageviews', false, true, true],
        ['pageviews', true, true, true],
        ['sessions', false, null, true],
        ['sessions', false, true, true],
        ['sessions', true, true, true],
    ]) {
        test(`${file}: ${mode}, consent ${required ? 'required' : 'not required'}, consent ${consent ?? 'not given'}: the tab storage is ${kept ? '' : 'not '}used`, async () => {
            for (const failure of [busy(), () => ({ status: 503 }), () => ({ status: 508 }), () => 'error']) {
                const shared = storage();
                let answer = failure;
                const page = browser(source, { mode, required, session: shared, queue: consent === null ? undefined : [['consent', consent]], respond: request => answer(request) });
                page.advance(3000);
                await page.settle();
                answer = () => ({ status: 204 });
                page.api.track('during');
                page.dispatch('pagehide');
                assert.equal(writes(shared).length > 0, kept);
                assert.equal(shared.items.has(key), kept);
                if (!kept) assert.deepEqual(shared.log, [], 'Not even read.');
                assert.equal(page.requests.length, 1, 'The pause holds anyway.');
                page.advance(36e5);
                assert.equal(page.requests.length, 2);
                assert.deepEqual(page.requests[1].items.map(item => item.type), ['pageview', 'event']);
            }
        });
    }

    test(`${file}: without a basis for storage, the next page neither reads nor rewrites what was kept`, async () => {
        const clock = { now: 100000000 };
        const shared = storage();
        const first = browser(source, { clock, session: shared, required: false, queue: [['consent', true]], respond: busy(10) });
        first.advance(3000);
        await first.settle();
        const kept = shared.items.get(key);
        clock.now += 60000;
        shared.log.length = 0;
        let answer = busy(10);
        const second = browser(source, { clock, session: shared, required: false, respond: () => answer() });
        second.advance(3000);
        await second.settle();
        answer = () => ({ status: 204 });
        second.advance(20000);
        await second.settle();
        second.dispatch('pagehide');
        assert.deepEqual(shared.log, []);
        assert.equal(shared.items.get(key), kept);
        assert.deepEqual(second.requests.flatMap(request => request.items.map(item => item.age)), [3, 13], 'Only this page, from memory.');
    });

    test(`${file}: a send stays below 30000 bytes of UTF-8, measured in bytes`, async () => {
        const page = browser(source, { required: false });
        for (let i = 0; i < 19; i++) page.api.pageview(long(i));
        assert.ok(page.requests.length > 1, 'The 20 events are split.');
        const sizes = page.requests.map(request => bytes(request.body));
        assert.ok(sizes.every(size => size <= 30000), sizes.join(', '));
        assert.ok(sizes.reduce((a, b) => a + b) > 32768, 'The whole would have been refused with a 413.');
        assert.equal(page.requests.flatMap(request => request.items).length, 20);
        assert.ok(page.requests.every(request => request.options.keepalive && request.options.referrerPolicy === 'no-referrer'));
    });

    test(`${file}: an element above 4096 bytes is dropped, the others leave`, () => {
        const page = browser(source, { required: false });
        const hostname = page.context.location.hostname;
        page.context.location.hostname = 'é'.repeat(2100) + '.example';
        page.api.track('huge');
        page.context.location.hostname = hostname;
        page.api.track('small');
        page.advance(3000);
        assert.equal(page.requests.length, 1);
        assert.deepEqual(page.requests[0].items.map(item => item.event_name ?? item.type), ['pageview', 'small']);
        page.dispatch('pagehide');
        assert.equal(page.requests.length, 1, 'The dropped element does not come back.');
    });

    test(`${file}: every element carries the identifier of its send, kept when it is sent again`, async () => {
        let answer = busy(30)();
        const page = browser(source, { required: false, respond: () => answer });
        page.api.track('first');
        page.advance(3000);
        await page.settle();
        const [failed] = page.requests;
        const b = failed.items[0].b;
        assert.match(b, /^[a-f0-9]{16}$/);
        assert.ok(failed.items.every(item => item.b === b), 'One identifier for the whole send.');
        answer = { status: 204 };
        page.api.track('second');
        page.advance(30000);
        const replay = page.requests[1].items;
        assert.deepEqual(replay.map(item => item.event_name ?? item.type), ['pageview', 'first', 'second']);
        assert.deepEqual(replay.slice(0, 2).map(item => item.b), [b, b], 'A replayed element keeps its identifier.');
        assert.match(replay[2].b, /^[a-f0-9]{16}$/);
        assert.notEqual(replay[2].b, b, 'A new element gets the identifier of the new send.');
        page.api.track('third');
        page.advance(3000);
        assert.notEqual(page.requests[2].data.b, replay[2].b);
    });

    test(`${file}: the identifier survives the tab storage`, async () => {
        const clock = { now: 100000000 };
        const shared = storage();
        const first = browser(source, { clock, session: shared, queue: [['consent', true]], respond: busy(10) });
        first.advance(3000);
        await first.settle();
        const b = first.requests[0].data.b;
        clock.now += 20000;
        const next = browser(source, { clock, session: shared, queue: [['consent', true]] });
        next.advance(3000);
        const items = next.requests[0].items;
        assert.equal(items[0].b, b);
        assert.match(items[1].b, /^[a-f0-9]{16}$/);
        assert.notEqual(items[1].b, b);
    });

    test(`${file}: each part of a split send has its own identifier, and a replayed part is never split`, async () => {
        let status = 503;
        const page = browser(source, { required: false, respond: () => ({ status }) });
        for (let i = 0; i < 19; i++) page.api.pageview(long(i));
        await page.settle();
        const parts = page.requests.slice();
        const ids = parts.map(request => request.items[0].b);
        assert.equal(new Set(ids).size, parts.length, 'Two sends never share an identifier.');
        parts.forEach((request, index) => assert.ok(request.items.every(item => item.b === ids[index])));
        status = 204;
        page.advance(36e5);
        const replays = page.requests.slice(parts.length);
        assert.equal(replays.flatMap(request => request.items).length, 20);
        for (const b of ids) assert.equal(replays.filter(request => request.items.some(item => item.b === b)).length, 1, b);
        assert.ok(replays.every(request => bytes(request.body) <= 32768));
    });

    test(`${file}: without crypto the identifier still has its format`, () => {
        const page = browser(source, { required: false });
        page.context.window.crypto = undefined;
        page.advance(3000);
        assert.match(page.requests[0].data.b, /^[a-f0-9]{16}$/);
    });

    for (const status of [500, 502, 504]) {
        test(`${file}: a ${status} answer is sent again later, with a jittered pause that stays bounded`, async () => {
            for (const [random, pause] of [[0, 30000], [0.999999, 60000]]) {
                let answer = { status };
                const page = browser(source, { required: false, random, respond: () => answer });
                page.advance(3000);
                await page.settle();
                answer = { status: 204 };
                page.advance(pause - 1000);
                assert.equal(page.requests.length, 1, 'The pause holds.');
                page.advance(1000);
                assert.equal(page.requests.length, 2);
                assert.equal(page.requests[1].data.b, page.requests[0].data.b, 'The same send, which the server can recognise.');
            }
        });
    }

    test(`${file}: a server that keeps failing stops receiving an event after fifteen minutes`, async () => {
        const page = browser(source, { required: false, random: 0, respond: () => ({ status: 502 }) });
        page.advance(3000);
        for (let i = 0; i < 60; i++) {
            await page.settle();
            page.advance(60000);
        }
        assert.ok(page.requests.length > 1 && page.requests.length < 10, String(page.requests.length));
    });

    test(`${file}: an automated browser sends nothing`, () => {
        const page = browser(source, { required: false, webdriver: true });
        page.api.track('robot');
        page.advance(3000);
        assert.equal(page.requests.length, 0);
    });
}
