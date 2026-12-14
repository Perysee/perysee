{{--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
--}}
@props(['title' => 'Perysee', 'website' => null])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · Perysee</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=5">
    <script src="{{ asset('color-mode.js') }}"></script>
    @vite(['resources/css/legacy.css'])
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <header><x-brand /></header>
    <main id="main">{{ $slot }}</main>
    <footer>Local Lueur test page · Your data. Your infrastructure.</footer>
</body>
</html>
