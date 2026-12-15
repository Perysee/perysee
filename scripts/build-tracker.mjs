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

import { build } from 'vite';
import { gzipSync } from 'node:zlib';
import { createHash } from 'node:crypto';
import { readFile, writeFile } from 'node:fs/promises';

await build({
    configFile: false,
    publicDir: false,
    build: {
        outDir: 'public/tracker', emptyOutDir: false, minify: true,
        lib: { entry: 'resources/js/lueur.js', name: 'Lueur', formats: ['iife'], fileName: () => 'lueur.v1.js' },
    },
});
const source = await readFile('public/tracker/lueur.v1.js');
const gzip = gzipSync(source, { level: 9 });
if (gzip.byteLength >= 5120) throw new Error('Lueur must stay below 5 KiB gzip.');
await writeFile('public/tracker/lueur.v1.js.gz', gzip);
// The fingerprint of the pages of the Core (/lueur.js?v=…), read by App\Analytics\Ingestion\TrackerAsset.
await writeFile('public/tracker/lueur.v1.json', JSON.stringify({ hash: createHash('sha256').update(source).digest('hex').slice(0, 12) }) + '\n');
console.log(`Lueur: ${source.byteLength} bytes minified, ${gzip.byteLength} bytes gzip.`);
