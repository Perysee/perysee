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

import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync, readdirSync, existsSync } from "node:fs";

const root = new URL("../../", import.meta.url);
const read = (path) => readFileSync(new URL(path, root), "utf8");

// Nuxt UI components are imported at compile time, so the application does not register them globally.
// A module reaches them with resolveComponent("UCard"), which only works if the application registers them.
const registered = () => {
    assert.ok(existsSync(new URL("resources/js/module-components.js", root)), "the application must expose Nuxt UI components to modules");
    return [...read("resources/js/module-components.js").matchAll(/^\s+(U[A-Za-z]+),?$/gm)].map((match) => match[1]);
};

const used = () => {
    // The official modules live in Perysee/perysee-modules and are only present when checked out here.
    const sources = (existsSync(new URL("modules/", root)) ? readdirSync(new URL("modules/", root), { withFileTypes: true }) : [])
        .filter((entry) => entry.isDirectory() || entry.isSymbolicLink())
        .map((entry) => `modules/${entry.name}/dist/module.js`)
        .filter((path) => existsSync(new URL(path, root)));
    sources.push("resources/module-template/dist/module.js.stub");

    return sources.flatMap((path) => [...read(path).matchAll(/resolveComponent\("(U[A-Za-z]+)"\)/g)].map((match) => [path, match[1]]));
};

test("every component a shipped module asks for is registered by the application", () => {
    const names = registered();

    for (const [path, name] of used()) {
        assert.ok(names.includes(name), `${path} uses ${name}, which the application does not register`);
    }
});

test("the module components are fetched only with a module, and registered before its scripts run", () => {
    assert.doesNotMatch(read("resources/js/app.js"), /module-components/);
    assert.match(read("resources/js/module-runtime.js"), /import\("\.\/module-components\.js"\).*registerModuleComponents\(app\)/);
    const workspace = read("resources/js/Pages/Workspace.vue");

    assert.match(workspace, /scripts\?\.length\)[\s\S]*await prepareModuleComponents\(app\)[\s\S]*await moduleHost\.load\(modules\)/);
});

test("the registry only lists real Nuxt UI components", () => {
    for (const name of registered()) {
        assert.ok(existsSync(new URL(`node_modules/@nuxt/ui/dist/runtime/components/${name.slice(1)}.vue`, root)), `${name} is not a Nuxt UI component`);
    }
});

test("an assistant can build a chat panel: the chat components and the slideover are registered", () => {
    const names = registered();

    for (const name of ["UChatMessages", "UChatMessage", "UChatPrompt", "UChatPromptSubmit", "USlideover"]) {
        assert.ok(names.includes(name), `${name} is not registered`);
    }
});

test("the top bar offers the slot app.topbar.actions with the site on screen", () => {
    const layout = read("resources/js/Components/WorkspaceLayout.vue");

    assert.match(layout, /<ModuleSlot\s+name="app\.topbar\.actions"\s+:site="hasSite \? p\.website : null"\s+:modules="p\.modules"/);
});
