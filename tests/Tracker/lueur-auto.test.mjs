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
import { browser } from './harness.mjs';

// Automatic tracking (tracker 1.3.0): outbound links, downloads and pages that were not found, each enabled by an
// attribute of the script and sent as ordinary events, so consent, excluded paths and property limits apply.
const sources = ['resources/js/lueur.js', 'public/tracker/lueur.v1.js'];
const events = page => page.sent().map(item => item.data).filter(data => data.type === 'event');

for (const file of sources) {
    const source = readFileSync(file, 'utf8');
    const open = (attributes, options = {}) => browser(source, { required: false, attributes, ...options });

    test(`${file}: an outbound link sends its domain only`, () => {
        const page = open({ outbound: 'true' });
        page.click('https://Partner.org/offer/42?email=someone@example.org#top');
        const [event] = events(page);
        assert.equal(event.event_name, 'outbound');
        assert.deepEqual(event.props, { domain: 'partner.org' });
        assert.equal(event.path, '/');
        assert.ok(!JSON.stringify(event).includes('offer') && !JSON.stringify(event).includes('someone'), 'Neither the path nor the query of the link leaves the page.');
        assert.equal(page.documentListeners.click.length, 1);
        assert.equal(page.documentListeners.click[0].capture, true);
    });

    test(`${file}: internal links, allowed domains and other schemes are not outbound`, () => {
        const page = open({ outbound: 'true', allowedDomains: 'shop.example.com,example.com' });
        page.click('/about').click('https://example.com/pricing').click('https://shop.example.com/cart');
        page.click('mailto:hello@partner.org').click('tel:+33100000000').click('javascript:void(0)').click(null);
        assert.deepEqual(events(page), []);
    });

    test(`${file}: a download sends the extension and the file name, before any outbound check`, () => {
        const page = open({ outbound: 'true', downloads: 'true' });
        page.click('https://cdn.partner.org/files/Annual%20Report.PDF?token=abc');
        page.click('/files/' + 'n'.repeat(80) + '.zip');
        const [report, long] = events(page);
        assert.equal(report.event_name, 'download');
        assert.deepEqual(report.props, { ext: 'pdf', file: 'Annual Report.PDF' });
        assert.equal(long.props.ext, 'zip');
        assert.equal(Array.from(long.props.file).length, 64);
        assert.equal(events(page).length, 2, 'A download to another domain is not also an outbound link.');
    });

    test(`${file}: only the closed list of extensions counts as a download`, () => {
        const page = open({ downloads: 'true' });
        for (const ext of ['pdf', 'zip', 'docx', 'xlsx', 'pptx', 'csv', 'mp3', 'mp4', 'dmg', 'exe']) page.click('/f/file.' + ext);
        page.click('/page.html').click('/archive.tar.gz').click('/folder.pdf/').click('/pdf');
        assert.deepEqual(events(page).map(event => event.props.ext), ['pdf', 'zip', 'docx', 'xlsx', 'pptx', 'csv', 'mp3', 'mp4', 'dmg', 'exe']);
    });

    test(`${file}: a page marked 404 by its meta tag sends not_found after the pageview`, () => {
        const page = open({ notFound: 'auto' }, { status: '404', path: '/old/page?ref=mail' });
        const sent = page.sent().map(item => item.data);
        assert.deepEqual(sent.map(data => data.type), ['pageview', 'event']);
        assert.equal(sent[1].event_name, 'not_found');
        assert.deepEqual(sent[1].props, { path: '/old/page' });
        assert.equal(events(open({ notFound: 'auto' }, { status: '200' })).length, 0);
        assert.equal(events(open({ notFound: 'auto' })).length, 0);
    });

    test(`${file}: the attribute data-not-found="true" marks the page itself`, () => {
        const page = open({ notFound: 'true' }, { path: '/missing/12345' });
        const [event] = events(page);
        assert.equal(event.event_name, 'not_found');
        assert.deepEqual(event.props, { path: '/missing/:redacted' });
    });

    test(`${file}: nothing is tracked automatically when the options are off`, () => {
        const page = open({}, { status: '404' });
        page.click('https://partner.org/').click('/file.pdf');
        assert.deepEqual(events(page), []);
        assert.equal(page.documentListeners.click, undefined, 'No listener is added for nothing.');
        assert.deepEqual(events(open({ outbound: 'false', downloads: 'no', notFound: 'false' }, { status: '404' }).click('https://partner.org/').click('/a.pdf')), []);
    });

    test(`${file}: automatic events wait for consent like the others`, () => {
        const page = browser(source, { required: true, attributes: { outbound: 'true', notFound: 'auto' }, status: '404', path: '/gone' });
        page.click('https://partner.org/');
        assert.equal(page.sent().length, 0);
        page.api.consent(true);
        page.click('https://partner.org/');
        assert.deepEqual(page.sent().map(item => item.data.event_name ?? item.data.type), ['pageview', 'not_found', 'outbound']);
        page.api.consent(true);
        assert.equal(events(page).filter(event => event.event_name === 'not_found').length, 1, 'One not_found per page.');
    });

    test(`${file}: excluded paths stop automatic events too`, () => {
        const page = open({ outbound: 'true', downloads: 'true', notFound: 'auto', excludePaths: '/private*' }, { status: '404', path: '/private/area' });
        page.click('https://partner.org/').click('/doc.pdf');
        assert.equal(page.sent().length, 0);
    });
}

for (const file of ['resources/js/lueur.js', 'public/tracker/lueur.v1.js']) {
    const source = readFileSync(file, 'utf8');
    const missing = page => page.sent().map(item => item.data).filter(data => data.event_name === 'not_found').map(data => data.props);

    test(`${file}: a page not found says where its link was`, () => {
        const open = referrer => browser(source, { required: false, attributes: { notFound: 'true' }, path: '/old', referrer });
        assert.deepEqual(missing(open('https://example.com/blog/12?x=1')), [{ path: '/old', from: '/blog/:redacted' }]);
        assert.deepEqual(missing(open('https://partner.org/list?user=ann')), [{ path: '/old', from: 'partner.org' }]);
        assert.deepEqual(missing(open(undefined)), [{ path: '/old' }]);
    });

    test(`${file}: after a navigation without reload, the link is on the page just left`, () => {
        const page = browser(source, { required: false, attributes: { notFound: 'auto' }, path: '/shop', referrer: 'https://partner.org/' });
        page.document.querySelector = () => ({ content: '404', getAttribute: () => '404' });
        page.history.pushState({}, '', '/shop/gone');
        assert.deepEqual(missing(page).at(-1), { path: '/shop/gone', from: '/shop' });
    });
}

for (const file of ['resources/js/lueur.js', 'public/tracker/lueur.v1.js']) {
    const source = readFileSync(file, 'utf8');
    const errors = page => page.sent().map(item => item.data).filter(data => data.event_name === 'js_error').map(data => data.props);
    const open = (attributes = { errors: 'true' }) => browser(source, { required: false, attributes });
    const thrown = (message, filename = 'https://example.com/assets/app.js?v=3', lineno = 12) => ({ message, filename, lineno });

    test(`${file}: an error of the page sends its message and where it is, once`, () => {
        const page = open();
        page.emit('error', thrown('TypeError: x is undefined')).emit('error', thrown('TypeError: x is undefined'));
        assert.deepEqual(errors(page), [{ message: 'TypeError: x is undefined', at: 'app.js:12' }]);
    });

    test(`${file}: addresses, e-mails and long identifiers leave the message`, () => {
        const page = open();
        page.emit('unhandledrejection', { reason: new Error('no user ann@example.org at https://shop.example/a?t=1 id 123456789') });
        assert.deepEqual(errors(page), [{ message: 'Error: no user … at … id …' }]);
    });

    test(`${file}: at most five per page, nothing from other origins, and nothing when off`, () => {
        const page = open();
        page.emit('error', thrown('Script error.', '', 0));
        for (let i = 0; i < 8; i++) page.emit('error', thrown('Boom ' + 'abcdefgh'[i]));
        assert.equal(errors(page).length, 5);
        const off = open({});
        off.emit('error', thrown('Boom'));
        assert.deepEqual(errors(off), []);
    });
}

for (const file of ['resources/js/lueur.js', 'public/tracker/lueur.v1.js']) {
    const source = readFileSync(file, 'utf8');
    test(`${file}: "Uncaught" is dropped, so the end of a message keeps its place`, () => {
        const page = browser(source, { required: false, attributes: { errors: 'true' } });
        page.emit('error', { message: "Uncaught TypeError: Cannot read properties of undefined (reading 'total')", filename: '', lineno: 1 });
        assert.equal(page.sent().at(-1).data.props.message, "TypeError: Cannot read properties of undefined (reading 'total')");
    });
}

for (const file of ['resources/js/lueur.js', 'public/tracker/lueur.v1.js']) {
    const source = readFileSync(file, 'utf8');
    const open = (attributes = { vitals: 'true' }) => browser(source, { required: false, attributes, path: '/cart' });
    const vitals = page => page.requests.filter(request => request.url.endsWith('/api/vitals')).map(request => request.data);

    test(`${file}: the grades of the page leave once, when it is hidden`, () => {
        const page = open();
        page.perf('largest-contentful-paint', { startTime: 3000 }).perf('layout-shift', { startTime: 100, value: 0.2 }, { startTime: 200, value: 0.1 }, { startTime: 5000, value: 0.01 }, { startTime: 5100, value: 9, hadRecentInput: true });
        page.perf('event', { duration: 900 }, { duration: 120, interactionId: 4 });
        page.hide();
        page.hide();
        assert.deepEqual(vitals(page), [{ site: vitals(page)[0].site, host: 'example.com', path: '/cart', consent: false, lcp: 'm', inp: 'g', cls: 'p' }]);
    });

    test(`${file}: without a paint or without the option nothing leaves`, () => {
        const silent = open();
        silent.hide();
        assert.deepEqual(vitals(silent), []);
        const off = open({});
        off.perf('largest-contentful-paint', { startTime: 100 }).hide();
        assert.deepEqual(vitals(off), []);
    });
}

for (const file of ['resources/js/lueur.js', 'public/tracker/lueur.v1.js']) {
    const source = readFileSync(file, 'utf8');
    test(`${file}: reading sends the visible time and the depth reached, then only what was added`, () => {
        const page = browser(source, { required: false, attributes: { reading: 'true' }, path: '/guide' });
        const reading = () => page.requests.filter(request => request.url.endsWith('/api/vitals')).map(({ data: { site: _, host: __, consent: ___, ...rest } }) => rest);
        page.advance(10000);
        page.scroll(800);
        page.hide();
        page.advance(60000);
        page.show().scroll(2400).advance(5000);
        page.hide();
        page.hide();
        assert.deepEqual(reading(), [
            { path: '/guide', time: 10, depth: 50, from: 0, first: true },
            { path: '/guide', time: 5, depth: 100, from: 50, first: false },
        ]);
    });

    test(`${file}: reading counts the page left without a reload on its own`, () => {
        const page = browser(source, { required: false, attributes: { reading: 'true' }, path: '/one' });
        page.advance(4000);
        page.history.pushState({}, '', '/two');
        page.advance(2000);
        page.hide();
        const sent = page.requests.filter(request => request.url.endsWith('/api/vitals')).map(request => [request.data.path, request.data.time, request.data.first]);
        assert.deepEqual(sent, [['/one', 4, true], ['/two', 2, true]]);
    });

    test(`${file}: reading stays silent without its attribute`, () => {
        const page = browser(source, { required: false, path: '/guide' });
        page.advance(10000);
        page.hide();
        assert.deepEqual(page.requests.filter(request => request.url.endsWith('/api/vitals')), []);
    });
}

for (const file of ['resources/js/lueur.js', 'public/tracker/lueur.v1.js']) {
    const source = readFileSync(file, 'utf8');

    test(`${file}: a browser set aside is no longer counted, until it asks to be again`, () => {
        const ignored = browser(source, { required: false, path: '/?perysee=ignore' });
        assert.deepEqual(ignored.sent(), []);
        const later = browser(source, { required: false, local: ignored.local });
        assert.deepEqual(later.sent(), []);
        const back = browser(source, { required: false, local: ignored.local, path: '/?perysee=count' });
        back.history.pushState({}, '', '/next');
        assert.ok(back.sent().length > 0);
    });
}
