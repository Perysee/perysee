{{--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
--}}
{!! $inviter ?? 'An owner' !!} invited you to join "{!! $siteName !!}" on {!! $appName !!} as {{ in_array($role, ['owner', 'analyst'], true) ? 'an' : 'a' }} {{ strtolower(\App\Support\SiteRole::of($role)?->label() ?? $role) }}.

Open this link to accept the invitation:
{!! $url !!}

The link works once and expires on {{ $expiresOn }}. If you were not expecting this message, ignore it: nothing happens until the link is used.
