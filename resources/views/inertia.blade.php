{{--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <script src="{{ asset('color-mode.js') }}"></script>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    @php($brand = $page['props']['branding'] ?? [])
    @if (! empty($brand['favicon']))
    <link rel="icon" href="{{ $brand['favicon'] }}" data-brand-icon>
    @else
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=5" data-brand-icon>
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- The brand colour is painted with the first frame; applyBrand() takes this element over on the client. The CSS is built from a validated hex colour only. --}}
    @php($accentCss = \App\Support\BrandCss::accent($brand['accent'] ?? null))
    @if ($accentCss !== '')
    <style id="perysee-accent">{!! $accentCss !!}</style>
    @endif
    @inertiaHead
</head>
<body class="antialiased">
    {{-- Nuxt UI needs an isolated root so its popovers, drawers and toasts stack above the page. --}}
    <div class="isolate">@inertia</div>
    <noscript><p>{{ $brand['name'] ?? 'Perysee' }}'s interface requires JavaScript. Your tracking and scheduled consolidation remain independent of this interface.</p></noscript>
</body>
</html>
