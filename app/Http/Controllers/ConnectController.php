<?php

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

namespace App\Http\Controllers;

use App\Analytics\Ingestion\CrawlerStats;
use App\Analytics\Reporting\ReportSections;
use App\Models\ApiToken;
use App\Models\User;
use App\Models\Website;
use App\Support\AccessLog;
use App\Support\Ui;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * One-click connection of the WordPress plugin. The signed-in person agrees on a screen of this instance, which sends
 * a single-use code back to their wp-admin. The WordPress server trades that code, with the verifier only it knows
 * (PKCE), for the public identifier of the site and a read token: no token ever travels in an address.
 */
class ConnectController extends Controller
{
    private const CODE_SECONDS = 600;

    public function show(Request $request): Response
    {
        [$asked, $host] = $this->asked($request);
        $sites = $this->manageable($request->user());
        $match = $sites->first(fn (Website $site): bool => Str::lower($site->domain) === Str::lower(Str::after($host, 'www.')) || Str::lower($site->domain) === $host);

        return Ui::render('connect.wordpress', [
            'host' => $host,
            'asked' => $asked,
            // Not "sites": the renderer takes that key for the paginated list.
            'choices' => $sites->map(fn (Website $site): array => ['id' => $site->id, 'name' => $site->name, 'domain' => $site->domain])->values()->all(),
            'selected' => ($match ?? $sites->first())?->id,
            'approveUrl' => route('connect.wordpress.approve', [], false),
        ])->toResponse($request);
    }

    public function approve(Request $request): Response
    {
        [$asked] = $this->asked($request);
        if ($request->boolean('refused')) {
            return $this->back($asked['return'], ['error' => 'denied', 'state' => $asked['state']]);
        }
        $site = Website::findOrFail((int) $request->input('site'));
        Gate::authorize('manageApiTokens', $site);
        abort_if($site->deleting_at || $site->is_demo, 404);

        $code = bin2hex(random_bytes(32));
        Cache::put($this->key($code), ['site' => $site->id, 'user' => $request->user()->id, 'challenge' => $asked['challenge'], 'host' => $this->host($asked['return'])], self::CODE_SECONDS);

        return $this->back($asked['return'], ['code' => $code, 'state' => $asked['state']]);
    }

    /** Server to server, no session: the code and its verifier are the credential, and both are spent here. */
    public function exchange(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'size:64'], 'verifier' => ['required', 'string', 'min:43', 'max:128']]);
        $grant = Cache::pull($this->key($data['code']));
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $data['verifier'], true)), '+/', '-_'), '=');
        $user = $grant ? User::find($grant['user']) : null;
        $site = $grant ? Website::find($grant['site']) : null;
        abort_unless($grant && hash_equals($grant['challenge'], $challenge) && $user && $site && ! $site->deleting_at && Gate::forUser($user)->allows('manageApiTokens', $site), 404);

        $label = Str::limit('WordPress – '.$grant['host'], 120, '');
        $site->apiTokens()->where('label', $label)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $days = config('perysee.api.max_expiry_days');
        [, $secret] = ApiToken::issue($site, $user, $label, ReportSections::WORDPRESS, (int) config('perysee.api.default_rate', 60), $days ? now()->addDays((int) $days) : null);
        AccessLog::record(AccessLog::PLUGIN_CONNECTED, $user, $request, ['site_id' => $site->id, 'host' => $grant['host']]);

        return response()->json(['site_id' => $site->public_id, 'name' => $site->name, 'domain' => $site->domain, 'token' => $secret, 'crawl_key' => app(CrawlerStats::class)->issueKey($site)])->header('Cache-Control', 'no-store');
    }

    /** @return array{0: array{return: string, state: string, challenge: string}, 1: string} */
    private function asked(Request $request): array
    {
        $return = (string) $request->input('return');
        $state = (string) $request->input('state');
        $challenge = (string) $request->input('challenge');
        $parts = parse_url($return) ?: [];
        $host = $this->host($return);
        $local = in_array($host, ['localhost', '127.0.0.1'], true) || str_ends_with($host, '.test');
        $scheme = $parts['scheme'] ?? '';
        // Only ever back to the administration of a WordPress, over HTTPS unless it is a machine of one's own.
        abort_unless(
            $host !== '' && ($scheme === 'https' || ($scheme === 'http' && $local))
            && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['fragment'])
            && str_ends_with($parts['path'] ?? '', '/wp-admin/admin.php')
            && preg_match('/^[A-Za-z0-9_-]{8,100}$/', $state) === 1 && preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge) === 1
            && strlen($return) <= 500,
            422, 'This connection request is not valid. Start it again from WordPress.'
        );

        return [['return' => $return, 'state' => $state, 'challenge' => $challenge], $host];
    }

    private function host(string $url): string
    {
        return Str::lower((string) parse_url($url, PHP_URL_HOST));
    }

    /** @return Collection<int, Website> */
    private function manageable(User $user)
    {
        return Website::query()->whereNull('deleting_at')->where('is_demo', false)->orderBy('name')->get()->filter(fn (Website $site): bool => Gate::forUser($user)->allows('manageApiTokens', $site))->values();
    }

    /** @param  array<string, string>  $query */
    private function back(string $return, array $query): Response
    {
        return Inertia::location($return.(str_contains($return, '?') ? '&' : '?').http_build_query($query));
    }

    private function key(string $code): string
    {
        return 'connect:'.hash('sha256', $code);
    }
}
