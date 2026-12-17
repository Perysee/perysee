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
import { browser, form } from './harness.mjs';

// Automatic tracking of forms and of the internal search (tracker 1.4.0), each enabled by an attribute of the script
// and sent as ordinary events through track(): consent, DNT, excluded paths and property limits apply. A form is
// followed by its name and the name of its fields, never by what is typed in them.
const sources = ['resources/js/lueur.js', 'public/tracker/lueur.v1.js'];
const events = page => page.sent().map(item => item.data).filter(data => data.type === 'event');
const names = page => events(page).map(event => event.event_name);

for (const file of sources) {
    const source = readFileSync(file, 'utf8');
    const open = (attributes, options = {}) => browser(source, { required: false, attributes, ...options });

    test(`${file}: forms are not followed unless the script says so`, () => {
        const page = open({});
        const contact = form({ id: 'contact' });
        page.fire('focusin', contact.fields[0]).fire('submit', contact);
        assert.deepEqual(events(page), []);
        assert.equal(page.documentListeners.focusin, undefined);
    });

    test(`${file}: a form that is started once is counted once, then its submission`, () => {
        const page = open({ forms: 'true' });
        const contact = form({ id: 'contact' });
        page.fire('focusin', contact.fields[0]).fire('focusin', contact.fields[1]).fire('focusin', contact.fields[0]);
        page.fire('submit', contact);
        const sent = events(page);
        assert.deepEqual(sent.map(event => event.event_name), ['form_start', 'form_submit']);
        assert.deepEqual(sent[0].props, { form: 'contact' });
        assert.deepEqual(sent[1].props, { form: 'contact' });
        assert.ok(page.documentListeners.focusin.every(listener => listener.capture === true));
    });

    test(`${file}: a form is named by data-perysee-form, then its id, then the path of its action`, () => {
        const page = open({ forms: 'true' }, { path: '/offer' });
        page.fire('focusin', form({ id: 'contact', attributes: { 'data-perysee-form': 'quote' } }).fields[0]);
        page.fire('focusin', form({ id: 'newsletter' }).fields[0]);
        page.fire('focusin', form({ action: '/orders/12345/confirm?token=abc' }).fields[0]);
        page.fire('focusin', form({ action: '' }).fields[0]);
        assert.deepEqual(events(page).map(event => event.props.form), ['quote', 'newsletter', '/orders/:redacted/confirm', '/offer']);
    });

    test(`${file}: a field in error is named and counted once per form and page`, () => {
        const page = open({ forms: 'true' });
        const contact = form({ id: 'contact' });
        page.fire('invalid', contact.fields[0]).fire('invalid', contact.fields[0]).fire('invalid', contact.fields[1]);
        const sent = events(page);
        assert.deepEqual(sent.map(event => event.event_name), ['form_error', 'form_error']);
        assert.deepEqual(sent.map(event => event.props), [{ form: 'contact', field: 'email' }, { form: 'contact', field: 'message' }]);
        assert.ok(page.documentListeners.invalid.every(listener => listener.capture === true), 'invalid does not bubble');
    });

    test(`${file}: leaving a started form that was not sent is an abandon, with the last field touched`, () => {
        const page = open({ forms: 'true' });
        const contact = form({ id: 'contact' });
        page.fire('focusin', contact.fields[0]).fire('focusin', contact.fields[1]);
        page.dispatch('pagehide');
        page.hide();
        const sent = events(page);
        assert.deepEqual(sent.map(event => event.event_name), ['form_start', 'form_abandon']);
        assert.deepEqual(sent[1].props, { form: 'contact', field: 'message' });
    });

    test(`${file}: a form that was sent or never started is not abandoned`, () => {
        const page = open({ forms: 'true' });
        const sent = form({ id: 'sent' });
        const idle = form({ id: 'idle' });
        page.fire('focusin', sent.fields[0]).fire('submit', sent);
        page.dispatch('pagehide');
        assert.deepEqual(names(page), ['form_start', 'form_submit']);
        assert.ok(idle);
    });

    test(`${file}: no value typed in a field is ever read or sent, and a password field is never named`, () => {
        const page = open({ forms: 'true' });
        const login = form({ id: 'login', fields: ['user', { name: 'secret', type: 'password' }, { name: 'tok', type: 'hidden' }] });
        page.fire('focusin', login.fields[0]).fire('focusin', login.fields[1]).fire('focusin', login.fields[2]);
        page.fire('invalid', login.fields[1]);
        page.dispatch('pagehide');
        const body = JSON.stringify(events(page));
        assert.ok(!body.includes('secret') && !body.includes('tok'), 'neither a password field nor a hidden one is named');
        assert.ok(!body.includes('a secret value'));
        const abandon = events(page).find(event => event.event_name === 'form_abandon');
        assert.deepEqual(abandon.props, { form: 'login', field: 'user' });
        const error = events(page).find(event => event.event_name === 'form_error');
        assert.deepEqual(error.props, { form: 'login' });
    });

    test(`${file}: a form marked data-perysee-ignore, and a search form, are left alone`, () => {
        const page = open({ forms: 'true', search: 'q' });
        const hidden = form({ id: 'private', attributes: { 'data-perysee-ignore': '' } });
        const role = form({ id: 'find', attributes: { role: 'search' } });
        const field = form({ id: 'bar', fields: [{ name: 'q' }] });
        const typed = form({ id: 'bar2', fields: [{ name: 'term', type: 'search' }] });
        for (const target of [hidden, role, field, typed]) page.fire('focusin', target.fields[0]).fire('submit', target).fire('invalid', target.fields[0]);
        page.dispatch('pagehide');
        assert.deepEqual(events(page), []);
    });

    test(`${file}: nothing leaves before consent, then forms are followed once it is given`, () => {
        const page = browser(source, { required: true, attributes: { forms: 'true' } });
        const contact = form({ id: 'contact' });
        page.fire('focusin', contact.fields[0]);
        assert.deepEqual(events(page), []);
        page.api.consent(true);
        page.fire('focusin', form({ id: 'later' }).fields[0]);
        assert.deepEqual(events(page).map(event => event.props.form), ['later']);
    });

    test(`${file}: Do Not Track and Global Privacy Control stop the forms too`, () => {
        const page = open({ forms: 'true' }, { signal: true });
        page.fire('focusin', form({ id: 'contact' }).fields[0]).fire('submit', form({ id: 'contact' }));
        assert.deepEqual(events(page), []);
    });

    test(`${file}: the internal search is not followed unless the script lists its parameters`, () => {
        const page = open({}, { path: '/?s=shoes' });
        assert.deepEqual(events(page), []);
    });

    test(`${file}: a search term is lowered, folded and cut to 48 characters, and the page keeps no query`, () => {
        const page = open({ search: 'q,s' }, { path: '/shop?s=%20%20Red%20%20%20SHOES%20' });
        const all = page.sent().map(item => item.data);
        const [pageview] = all.filter(data => data.type === 'pageview');
        const [search] = all.filter(data => data.event_name === 'site_search');
        assert.equal(pageview.path, '/shop');
        assert.deepEqual(search.props, { term: 'red shoes' });
        const long = open({ search: 'q' }, { path: '/?q=' + 'é'.repeat(80) });
        assert.equal(Array.from(events(long)[0].props.term).length, 48);
    });

    test(`${file}: the first parameter of the list that has a term wins, and an empty one counts for nothing`, () => {
        assert.deepEqual(events(open({ search: 'q,s' }, { path: '/?q=&s=boots' })).map(event => event.props.term), ['boots']);
        assert.deepEqual(events(open({ search: 'q,s' }, { path: '/?q=%20&s=' })), []);
        assert.deepEqual(events(open({ search: 'q,s' }, { path: '/?other=boots' })), []);
        assert.deepEqual(events(open({ search: 'q,s' }, { path: '/?q=a&s=b' })).map(event => event.props.term), ['a']);
    });

    test(`${file}: a page that shows no result says so with the selector of the script`, () => {
        const none = open({ search: 'q', searchEmpty: '.no-results' }, { path: '/?q=nothing', present: ['.no-results'] });
        assert.deepEqual(events(none)[0].props, { term: 'nothing', empty: '1' });
        const some = open({ search: 'q', searchEmpty: '.no-results' }, { path: '/?q=boots' });
        assert.deepEqual(events(some)[0].props, { term: 'boots' });
        const plain = open({ search: 'q' }, { path: '/?q=boots', present: ['.no-results'] });
        assert.deepEqual(events(plain)[0].props, { term: 'boots' });
    });

    test(`${file}: a search is counted once per page and again when the term changes without a reload`, () => {
        const page = open({ search: 'q' }, { path: '/?q=boots' });
        page.api.pageview();
        page.api.pageview('/other');
        assert.deepEqual(names(page), ['site_search']);
        page.context.history.pushState(null, '', '/?q=shoes');
        page.context.history.pushState(null, '', '/?q=shoes');
        assert.deepEqual(events(page).map(event => event.props.term), ['boots', 'shoes']);
    });

    test(`${file}: no search is sent before consent, and the term waits for it`, () => {
        const page = browser(source, { required: true, attributes: { search: 'q' }, path: '/?q=boots' });
        assert.deepEqual(events(page), []);
        page.api.consent(true);
        assert.deepEqual(events(page).map(event => event.props.term), ['boots']);
    });

    test(`${file}: Do Not Track and an excluded path stop the search too`, () => {
        assert.deepEqual(events(open({ search: 'q' }, { path: '/?q=boots', signal: true })), []);
        assert.deepEqual(events(open({ search: 'q', excludePaths: '/private/*' }, { path: '/private/find?q=boots' })), []);
    });
}
