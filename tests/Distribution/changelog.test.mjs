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

import { test } from 'node:test'
import assert from 'node:assert/strict'
import { checkChanges, findSection, isExempt, parseSections, release, withoutSilentCommits } from '../../scripts/changelog.mjs'

const core = { mode: 'unreleased', files: ['CHANGELOG.md', 'CHANGELOG.fr.md'], exempt: ['tests/**', '.github/**', 'docs/**', '*.md'] }

const before = `# Changelog

## [Unreleased]

## [0.22.2] - 2026-12-14

> The cPanel installer adds the cron itself.

### Fixed
- The cron is added through crontab.
`

const withLine = (text, line) => text.replace('## [Unreleased]\n', `## [Unreleased]\n\n### Fixed\n- ${line}\n`)

/** read() over two snapshots of the repository. */
const files = (base, head) => (path, side) => (side === 'base' ? base : head)[path] ?? null

test('a code change without a line under Unreleased is refused, naming each file to complete', () => {
  const snapshot = { 'CHANGELOG.md': before, 'CHANGELOG.fr.md': before }
  const problems = checkChanges({ config: core, changed: ['app/Foo.php'], read: files(snapshot, snapshot) })
  assert.match(problems[0], /^CHANGELOG\.md: add a line .*Unreleased/)
  assert.match(problems[1], /^CHANGELOG\.fr\.md:/)
  assert.match(problems.at(-1), /app\/Foo\.php/)
})

test('a line in both languages under Unreleased passes', () => {
  const base = { 'CHANGELOG.md': before, 'CHANGELOG.fr.md': before }
  const head = { 'CHANGELOG.md': withLine(before, 'Faster reports.'), 'CHANGELOG.fr.md': withLine(before, 'Rapports plus rapides.') }
  assert.deepEqual(checkChanges({ config: core, changed: ['app/Foo.php', 'CHANGELOG.md', 'CHANGELOG.fr.md'], read: files(base, head) }), [])
})

test('one language alone is not enough', () => {
  const base = { 'CHANGELOG.md': before, 'CHANGELOG.fr.md': before }
  const head = { 'CHANGELOG.md': withLine(before, 'Faster reports.'), 'CHANGELOG.fr.md': before }
  const problems = checkChanges({ config: core, changed: ['app/Foo.php', 'CHANGELOG.md'], read: files(base, head) })
  assert.equal(problems.length, 2)
  assert.match(problems[0], /^CHANGELOG\.fr\.md:/)
})

test('a line added to an old release does not count', () => {
  const base = { 'CHANGELOG.md': before, 'CHANGELOG.fr.md': before }
  const edited = before.replace('- The cron is added through crontab.', '- The cron is added through crontab.\n- Rewritten.')
  const head = { 'CHANGELOG.md': edited, 'CHANGELOG.fr.md': edited }
  assert.equal(checkChanges({ config: core, changed: ['app/Foo.php'], read: files(base, head) }).length, 3)
})

test('tests, CI and docs alone need no line', () => {
  const snapshot = { 'CHANGELOG.md': before, 'CHANGELOG.fr.md': before }
  const changed = ['tests/Feature/FooTest.php', '.github/workflows/ci.yml', 'docs/STATE.md', 'README.md']
  assert.deepEqual(checkChanges({ config: core, changed, read: files(snapshot, snapshot) }), [])
})

test('the no-changelog label (CHANGELOG_SKIP) lifts the check', () => {
  const snapshot = { 'CHANGELOG.md': before, 'CHANGELOG.fr.md': before }
  assert.deepEqual(checkChanges({ config: core, changed: ['app/Foo.php'], read: files(snapshot, snapshot), skip: true }), [])
})

test('exemptions are globs: ** crosses folders, * stays in one', () => {
  assert.ok(isExempt('tests/Feature/a/b.php', ['tests/**']))
  assert.ok(isExempt('README.md', ['*.md']))
  assert.ok(!isExempt('modules/redis/README.md', ['*.md']))
  assert.ok(isExempt('modules/redis/README.md', ['**/*.md']))
  assert.ok(!isExempt('app/tests.php', ['tests/**']))
})

test('perysee-web dates its lines by deploy day', () => {
  const web = { mode: 'dated', files: ['CHANGELOG.md'], exempt: [] }
  const base = { 'CHANGELOG.md': '# Changelog\n\n## 2026-12-14\n\n- **Site** Old line.\n' }
  const head = { 'CHANGELOG.md': '# Changelog\n\n## 2026-12-15\n\n- **Portail** New line.\n\n## 2026-12-14\n\n- **Site** Old line.\n' }
  assert.deepEqual(checkChanges({ config: web, changed: ['apps/app/x.ts'], read: files(base, head) }), [])
  assert.match(checkChanges({ config: web, changed: ['apps/app/x.ts'], read: files(base, base) })[0], /under "## \d{4}-\d{2}-\d{2}"/)
})

test('a module change raises its version and describes it', () => {
  const config = { mode: 'modules', files: [], exempt: ['modules/*/tests/**'] }
  const manifest = (version) => JSON.stringify({ id: 'redis', version })
  const base = { 'modules/redis/module.json': manifest('1.3.0'), 'modules/redis/CHANGELOG.md': '## [1.3.0] - 2026-12-14\n\n- Socket.\n' }
  const sameVersion = checkChanges({ config, changed: ['modules/redis/src/A.php'], read: files(base, base) })
  assert.match(sameVersion[0], /raise "version" in module\.json \(still 1\.3\.0\)/)

  const bumped = { ...base, 'modules/redis/module.json': manifest('1.3.1') }
  assert.match(checkChanges({ config, changed: ['modules/redis/src/A.php'], read: files(base, bumped) })[0], /add "## \[1\.3\.1\]/)

  const described = { ...bumped, 'modules/redis/CHANGELOG.md': '## [1.3.1] - 2026-12-15\n\n- Fix.\n\n' + base['modules/redis/CHANGELOG.md'] }
  assert.deepEqual(checkChanges({ config, changed: ['modules/redis/src/A.php'], read: files(base, described) }), [])
  assert.deepEqual(checkChanges({ config, changed: ['modules/redis/tests/ATest.php'], read: files(base, base) }), [])
})

test('a release dates Unreleased and opens an empty one', () => {
  const text = withLine(before, 'Faster reports.')
  const released = release(text, '0.23.0', '2026-12-16')
  const sections = parseSections(released)
  assert.deepEqual(sections.map((s) => s.key), ['Unreleased', '0.23.0', '0.22.2'])
  assert.equal(sections[0].bullets.length, 0)
  assert.equal(sections[1].date, '2026-12-16')
  assert.deepEqual(sections[1].bullets, ['- Faster reports.'])
  assert.match(released, /## \[Unreleased\]\n\n## \[0\.23\.0\] - 2026-12-16\n\n### Fixed\n/)
})

test('a release refuses an empty Unreleased and a version already there', () => {
  assert.throws(() => release(before, '0.23.0', '2026-12-16'), /empty/)
  assert.throws(() => release(withLine(before, 'x'), '0.22.2', '2026-12-16'), /already/)
  assert.throws(() => release(withLine(before, 'x'), 'v0.23', '2026-12-16'), /not a version/)
})

test('extracting a version gives its title and lines, ready for the release notes', () => {
  const section = findSection(before, '0.22.2')
  assert.equal(section.date, '2026-12-14')
  assert.equal(section.body, '> The cPanel installer adds the cron itself.\n\n### Fixed\n- The cron is added through crontab.')
})

test('"Changelog: none" only silences the files of the commits that carry it', () => {
  const log = [
    '\x1erefactor: move a helper\n\nChangelog: none\n\x1f\napp/Helper.php\nscripts/tool.mjs\n',
    '\x1efeat: faster reports\n\x1f\napp/Reports.php\napp/Helper.php\n',
  ].join('')
  const changed = ['app/Helper.php', 'scripts/tool.mjs', 'app/Reports.php', 'app/NotCommitted.php']
  assert.deepEqual(withoutSilentCommits(changed, log), ['app/Helper.php', 'app/Reports.php', 'app/NotCommitted.php'])
})

test('the commits of a release brought back from main need no new line, the others still do', () => {
  // Merging main back into develop: the version bump is already described by the changelog of its release.
  const released = '\x1echore(release): v0.23.0\n\x1f\nconfig/perysee.php\n'
  const log = '\x1efeat: faster reports\n\x1f\napp/Reports.php\n'
  const changed = ['config/perysee.php', 'app/Reports.php']
  assert.deepEqual(withoutSilentCommits(changed, log, released), ['app/Reports.php'])
  assert.deepEqual(withoutSilentCommits(['config/perysee.php'], '', released), [])
})
