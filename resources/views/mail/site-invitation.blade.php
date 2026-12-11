{!! $inviter ?? 'An owner' !!} invited you to join "{!! $siteName !!}" on {!! $appName !!} as {{ in_array($role, ['owner', 'analyst'], true) ? 'an' : 'a' }} {{ strtolower(\App\Support\SiteRole::of($role)?->label() ?? $role) }}.

Open this link to accept the invitation:
{!! $url !!}

The link works once and expires on {{ $expiresOn }}. If you were not expecting this message, ignore it: nothing happens until the link is used.
