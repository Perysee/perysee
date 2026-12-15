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

// Full-page captures through the Chrome DevTools protocol, for side-by-side visual checks.
// Usage: node scripts/visual-capture.mjs <url> <name> [--out=storage/app/visual] [--widths=1440,1000,560,390]
// Chrome is expected on http://127.0.0.1:9222 (PERYSEE_CDP overrides it).
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

const [url, name, ...flags] = process.argv.slice(2);
if (!url || !name) {
    console.error('Usage: node scripts/visual-capture.mjs <url> <name> [--out=dir] [--widths=1440,390]');
    process.exit(1);
}
const option = (key, fallback) => flags.find((flag) => flag.startsWith(`--${key}=`))?.slice(key.length + 3) ?? fallback;
const out = option('out', 'storage/app/visual');
const widths = option('widths', '1440,1000,560,390').split(',').map(Number);
// A page that scrolls inside its own region only shows whole with a tall viewport.
const height = Number(option('height', 900));
const endpoint = process.env.PERYSEE_CDP || 'http://127.0.0.1:9222';

const target = await (await fetch(`${endpoint}/json/new?about:blank`, { method: 'PUT' })).json();
const socket = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((resolve, reject) => {
    socket.onopen = resolve;
    socket.onerror = () => reject(new Error('Chrome DevTools connection failed'));
});
let id = 0;
const pending = new Map();
const listeners = new Map();
const problems = [];
socket.onmessage = ({ data }) => {
    const message = JSON.parse(data);
    if (message.id) {
        const { resolve, reject } = pending.get(message.id);
        pending.delete(message.id);
        return message.error ? reject(new Error(message.error.message)) : resolve(message.result);
    }
    if (message.method === 'Runtime.exceptionThrown') problems.push(message.params.exceptionDetails.exception?.description);
    if (message.method === 'Network.requestWillBeSent') {
        const { hostname } = new URL(message.params.request.url);
        if (hostname && !['127.0.0.1', 'localhost'].includes(hostname)) problems.push(`external request: ${message.params.request.url}`);
    }
    listeners.get(message.method)?.();
};
const send = (method, params = {}) =>
    new Promise((resolve, reject) => {
        pending.set(++id, { resolve, reject });
        socket.send(JSON.stringify({ id, method, params }));
    });
const once = (method) => new Promise((resolve) => listeners.set(method, resolve));
const settle = () =>
    send('Runtime.evaluate', {
        expression: 'document.fonts.ready.then(() => new Promise((done) => setTimeout(done, 600)))',
        awaitPromise: true,
    });

try {
    mkdirSync(out, { recursive: true });
    for (const method of ['Page.enable', 'Runtime.enable', 'Network.enable']) await send(method);
    for (const theme of ['light', 'dark']) {
        await send('Emulation.setEmulatedMedia', {
            features: [
                { name: 'prefers-color-scheme', value: theme },
                { name: 'prefers-reduced-motion', value: 'reduce' },
            ],
        });
        for (const width of widths) {
            const viewport = { width, height, deviceScaleFactor: 1, mobile: false };
            await send('Emulation.setDeviceMetricsOverride', viewport);
            const loaded = once('Page.loadEventFired');
            await send('Page.navigate', { url });
            await loaded;
            // The app and the site remember the theme; the mockups read data-theme. A page that hydrates would
            // overwrite an early write, so it comes after the page has settled.
            await settle();
            await send('Runtime.evaluate', {
                expression: `localStorage.setItem('perysee-color-mode', '${theme}'); localStorage.setItem('nuxt-color-mode', '${theme}')`,
            });
            const reloaded = once('Page.loadEventFired');
            await send('Page.reload');
            await reloaded;
            await send('Runtime.evaluate', {
                expression: `if (document.querySelector('.pd, .pz')) document.documentElement.setAttribute('data-theme', '${theme}');
                    document.querySelectorAll('.pz-rv').forEach((element) => element.classList.add('in'))`,
            });
            await settle();
            const { cssContentSize } = await send('Page.getLayoutMetrics');
            await send('Emulation.setDeviceMetricsOverride', { ...viewport, height: Math.max(height, Math.min(Math.ceil(cssContentSize.height), 16000)) });
            await settle();
            const { data } = await send('Page.captureScreenshot', { format: 'png' });
            const file = join(out, `${name}-${theme}-${width}.png`);
            writeFileSync(file, Buffer.from(data, 'base64'));
            const overflow = cssContentSize.width > width ? ` (horizontal overflow: ${Math.ceil(cssContentSize.width)}px)` : '';
            console.log(file + overflow);
        }
    }
    for (const problem of new Set(problems)) console.log(`! ${problem}`);
} finally {
    socket.close();
    await fetch(`${endpoint}/json/close/${target.id}`);
}
