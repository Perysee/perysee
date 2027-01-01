{{--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
--}}
{{-- Served without a session, so it cannot tell a client of an agency from a member: as soon as a module can rebrand
  this instance, the page stays neutral. --}}
@php($stock = rescue(fn () => app(\App\Modules\ModuleExtensions::class)->hasStockBranding(), false))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Page not found</title>
    <script src="{{ asset('color-mode.js') }}"></script>
    <style>body{font-family:'Rethink Sans',system-ui,sans-serif;margin:0;min-height:100vh;display:grid;place-items:center;padding:1rem;box-sizing:border-box;color:#1d1d1f;background:#f5f5f7}main{max-width:24rem;text-align:center}img{display:block;margin:0 auto 1.25rem}h1{margin:0;font-size:1.625rem;font-weight:500;letter-spacing:-.02em}p{margin:.5rem 0 1.5rem;color:#55555b}a{display:inline-flex;align-items:center;height:40px;padding:0 1rem;border-radius:6px;background:#06c;color:#fff;font-size:.875rem;font-weight:500;text-decoration:none}a:focus-visible{outline:2px solid #4791da;outline-offset:3px}.dark body{color:#f5f5f7;background:#05070f}.dark p{color:#a4abba}</style>
</head>
<body>
    <main>
        @if ($stock)
        <picture aria-hidden="true">
            <source media="(prefers-reduced-motion: reduce)" srcset="{{ asset('pery/surprised-still.webp') }}">
            <img src="{{ asset('pery/surprised.webp') }}" alt="" width="144" height="144">
        </picture>
        @endif
        <h1>Nothing on this page</h1>
        <p>The address is wrong, or the page has moved.</p>
        <a href="{{ url('/') }}">Back to my sites</a>
    </main>
</body>
</html>
