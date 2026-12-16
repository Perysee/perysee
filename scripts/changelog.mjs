#!/usr/bin/env node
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

// Keeps the changelog of this repository honest. The same file lives in the Core, perysee-web, perysee-modules and
// perysee-wordpress; .changelog.json at the root says how this repository keeps its changelog:
//
//   mode "unreleased"  every change adds a line under "## [Unreleased]" of each file in `files`; a release dates it.
//   mode "dated"       every change adds a line under a "## YYYY-MM-DD" section (perysee-web deploys on merge).
//   mode "modules"     every change to modules/<id>/ raises the version in its module.json and adds the
//                      "## [X.Y.Z] - YYYY-MM-DD" section of that version to modules/<id>/CHANGELOG.md.
//
// Changes that only touch the paths of `exempt` (tests, CI, internal docs) need no line, nor do the files that only
// commits with the trailer "Changelog: none" touched (a refactor nobody can see), nor those that only commits already
// on origin/main touched (main merged back into develop after a release). CHANGELOG_SKIP=1 lifts the check (the PR
// label no-changelog in CI).
//
//   node scripts/changelog.mjs check [--base <ref>]          exit 1 with what to write when a line is missing
//   node scripts/changelog.mjs extract <version> [--file F]  print the section of a version (release notes)
//   node scripts/changelog.mjs release <version> [--date D]  turn [Unreleased] into the dated version section
import { execFileSync } from 'node:child_process'
import { readFileSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'

const DATE = /^\d{4}-\d{2}-\d{2}$/
const VERSION = /^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/

/** A glob of .changelog.json (`**` crosses folders, `*` does not) as a regular expression. */
export function globToRegExp(glob) {
  let pattern = ''
  for (let i = 0; i < glob.length; i++) {
    const c = glob[i]
    if (c === '*' && glob[i + 1] === '*') {
      i++
      if (glob[i + 1] === '/') {
        i++
        pattern += '(?:.*/)?'
      } else {
        pattern += '.*'
      }
    } else if (c === '*') {
      pattern += '[^/]*'
    } else {
      pattern += c.replace(/[.+?^${}()|[\]\\]/g, '\\$&')
    }
  }
  return new RegExp(`^${pattern}$`)
}

export function isExempt(path, exempt) {
  return exempt.some((glob) => globToRegExp(glob).test(path))
}

/**
 * The sections of a Keep a Changelog file: the heading key ("Unreleased", "0.22.2" or "2026-12-15"), its date,
 * its body and its bullet lines.
 */
export function parseSections(text) {
  const sections = []
  let current = null
  for (const line of (text ?? '').split('\n')) {
    const heading = line.match(/^## \[?([^\]\s]+)\]?(?:\s+-\s+(\d{4}-\d{2}-\d{2}))?\s*$/)
    if (heading) {
      current = { key: heading[1], date: heading[2] ?? (DATE.test(heading[1]) ? heading[1] : null), lines: [] }
      sections.push(current)
      continue
    }
    if (current) current.lines.push(line)
  }
  for (const section of sections) {
    while (section.lines.length && section.lines.at(-1).trim() === '') section.lines.pop()
    while (section.lines.length && section.lines[0].trim() === '') section.lines.shift()
    section.body = section.lines.join('\n')
    section.bullets = section.lines.filter((line) => /^\s*[-*] \S/.test(line)).map((line) => line.trim())
  }
  return sections
}

export function findSection(text, key) {
  return parseSections(text).find((section) => section.key === key) ?? null
}

/** Bullet lines of the matching sections at head that were not there at base. */
function newBullets(baseText, headText, accept) {
  const before = new Set(parseSections(baseText).filter(accept).flatMap((section) => section.bullets))
  return parseSections(headText).filter(accept).flatMap((section) => section.bullets).filter((line) => !before.has(line))
}

/**
 * The verdict for a range of changes. `read(path, side)` returns a file at 'base' or 'head' (null when absent).
 * Returns the list of problems, empty when the changelog follows the change.
 */
export function checkChanges({ config, changed, read, skip = false }) {
  if (skip) return []
  const exempt = config.exempt ?? []
  const counted = changed.filter((path) => !isExempt(path, exempt))
  if (config.mode === 'modules') return checkModules({ counted, read })
  if (counted.length === 0) return []

  const problems = []
  for (const file of config.files) {
    const accept = config.mode === 'dated' ? (section) => DATE.test(section.key) : (section) => section.key === 'Unreleased'
    if (newBullets(read(file, 'base'), read(file, 'head'), accept).length > 0) continue
    problems.push(
      config.mode === 'dated'
        ? `${file}: add a line for this change under "## ${today()}" (create the section if it is missing).`
        : `${file}: add a line for this change under "## [Unreleased]".`
    )
  }
  if (problems.length) problems.push(`Changed: ${counted.slice(0, 8).join(', ')}${counted.length > 8 ? ', …' : ''}`)
  return problems
}

function checkModules({ counted, read }) {
  const problems = []
  const modules = [...new Set(counted.map((path) => path.match(/^modules\/([^/]+)\//)?.[1]).filter(Boolean))]
  for (const id of modules) {
    const version = (side) => {
      const manifest = read(`modules/${id}/module.json`, side)
      return manifest ? JSON.parse(manifest).version : null
    }
    const head = version('head')
    if (head === null) continue // the module was removed
    const base = version('base')
    if (base === head) {
      problems.push(`modules/${id}: raise "version" in module.json (still ${head}) and describe it in modules/${id}/CHANGELOG.md.`)
      continue
    }
    const section = findSection(read(`modules/${id}/CHANGELOG.md`, 'head'), head)
    if (!section || section.bullets.length === 0) {
      problems.push(`modules/${id}/CHANGELOG.md: add "## [${head}] - ${today()}" with a line for each change.`)
    }
  }
  return problems
}

/**
 * Drops the files that only commits with the trailer "Changelog: none" touched, or only commits already released on
 * main (`released`: brought back into develop after a release, whose changelog describes them). `log` and `released`
 * are outputs of `git log --format=%x1e%B%x1f --name-only`: per commit, a record separator, the message, a unit
 * separator, the files.
 */
export function withoutSilentCommits(changed, log, released = '') {
  const silent = new Set()
  const spoken = new Set()
  const records = (text) => text.split('\x1e').filter((part) => part.includes('\x1f')).map((part) => part.split('\x1f'))
  const files = (names) => names.split('\n').map((line) => line.trim()).filter(Boolean)
  for (const [message, names] of records(log)) {
    const target = /^Changelog: none\s*$/im.test(message) ? silent : spoken
    for (const name of files(names)) target.add(name)
  }
  for (const [, names] of records(released)) {
    for (const name of files(names)) silent.add(name)
  }
  return changed.filter((path) => spoken.has(path) || !silent.has(path))
}

/** Turns "## [Unreleased]" into "## [version] - date" and opens an empty one above it. */
export function release(text, version, date) {
  if (!VERSION.test(version)) throw new Error(`${version} is not a version such as 1.2.3.`)
  if (!DATE.test(date)) throw new Error(`${date} is not a date such as 2026-12-15.`)
  if (findSection(text, version)) throw new Error(`The changelog already has a section for ${version}.`)
  const unreleased = findSection(text, 'Unreleased')
  if (!unreleased || unreleased.bullets.length === 0) throw new Error('"## [Unreleased]" is empty: describe the release first.')
  return text.replace(/^## \[Unreleased\][ \t]*$/m, `## [Unreleased]\n\n## [${version}] - ${date}`)
}

function today() {
  return new Date().toISOString().slice(0, 10)
}

function git(args, cwd) {
  return execFileSync('git', args, { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] })
}

/** Like git(), but null when the command fails (a ref this clone does not have, such as origin/main). */
function gitOrNull(args, cwd) {
  try {
    return git(args, cwd)
  } catch {
    return null
  }
}

function readAt(root, ref) {
  return (path, side) => {
    try {
      return git(['show', `${side === 'head' ? 'HEAD' : ref}:${path}`], root)
    } catch {
      return null
    }
  }
}

function option(args, name) {
  const index = args.indexOf(name)
  return index === -1 ? undefined : args[index + 1]
}

function main(argv) {
  const root = git(['rev-parse', '--show-toplevel'], process.cwd()).trim()
  const config = JSON.parse(readFileSync(join(root, '.changelog.json'), 'utf8'))
  const [command, ...args] = argv

  if (command === 'check') {
    const base = option(args, '--base') ?? config.base ?? 'origin/main'
    const mergeBase = git(['merge-base', base, 'HEAD'], root).trim()
    // What a push sends: the commits, never the files left uncommitted.
    const changed = git(['diff', '--name-only', mergeBase, 'HEAD'], root).split('\n').filter(Boolean)
    // The commits of main this branch brings (main merged back into develop after a release) were described when
    // they were released: the newest of them is where HEAD and main last met.
    const main = gitOrNull(['merge-base', 'HEAD', 'origin/main'], root)?.trim() || mergeBase
    const format = ['log', '--format=%x1e%B%x1f', '--name-only']
    const log = git([...format, `${mergeBase}..HEAD`, `^${main}`], root)
    const released = main === mergeBase ? '' : git([...format, `${mergeBase}..${main}`], root)
    const skip = process.env.CHANGELOG_SKIP === '1'
    const problems = checkChanges({ config, changed: withoutSilentCommits(changed, log, released), read: readAt(root, mergeBase), skip })
    if (problems.length) {
      console.error('The changelog does not describe this change yet:')
      for (const problem of problems) console.error(`  - ${problem}`)
      console.error('Write it for the people who use Perysee. A change nobody can see: add the trailer "Changelog: none" to a commit.')
      return 1
    }
    console.log('Changelog: up to date.')
    return 0
  }

  if (command === 'extract') {
    const [version] = args
    const file = option(args, '--file') ?? config.files?.[0] ?? 'CHANGELOG.md'
    const section = findSection(readFileSync(join(root, file), 'utf8'), version)
    if (!section || section.bullets.length === 0) {
      console.error(`${file} has no section for ${version}.`)
      return 1
    }
    console.log(section.body)
    return 0
  }

  if (command === 'release') {
    const [version] = args
    const date = option(args, '--date') ?? today()
    for (const file of config.files) {
      const path = join(root, file)
      writeFileSync(path, release(readFileSync(path, 'utf8'), version, date))
    }
    console.log(`Changelog: ${version} dated ${date} in ${config.files.join(', ')}.`)
    return 0
  }

  console.error('Usage: changelog.mjs check [--base <ref>] | extract <version> [--file F] | release <version> [--date D]')
  return 2
}

if (import.meta.url === `file://${process.argv[1]}`) {
  try {
    process.exitCode = main(process.argv.slice(2))
  } catch (error) {
    console.error(error.message)
    process.exitCode = 1
  }
}
