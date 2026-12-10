<?php

namespace App\Support;

use App\Analytics\Ingestion\TrackerAsset;
use App\Models\Website;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class Ui
{
    /** Properties the application shares with every page. A page that sends one of them would replace it for the whole interface. */
    private const SHARED = ['links', 'auth', 'branding', 'modules', 'assets', 'navigation', 'consolidatedAt', 'instanceTimezone', 'adminAttention', 'adminIssues', 'flash', 'currentUrl', 'docsUrl', 'errors'];

    public static function render(string $screen, array $data = []): Response
    {
        foreach (self::SHARED as $key) {
            if (array_key_exists($key, $data)) {
                throw new \LogicException("The page property \"{$key}\" is shared by the application and would replace it on screen \"{$screen}\". Use another name.");
            }
        }
        $site = $data['website'] ?? null;
        if ($site instanceof Website) {
            $data['canUpdate'] = $site->exists && Gate::allows('update', $site);
            $data['canShare'] = $site->exists && Gate::allows('share', $site);
            $data['canManageApiTokens'] = $site->exists && Gate::allows('manageApiTokens', $site);
            $data['siteLinks'] = $site->exists ? self::siteLinks($site) : null;
        }
        if ($screen === 'dashboard') {
            $data['period'] = collect($data['summaries'])->first()['period'] ?? ['from' => now('UTC')->subDays(6)->toDateString(), 'to' => now('UTC')->toDateString()];
            $data['today'] = now('UTC')->toDateString();
        }
        if ($screen === 'sites.form') {
            $data['timezones'] = \DateTimeZone::listIdentifiers();
        }
        if (isset($data['period'], $site)) {
            $data['today'] = now($site->timezone)->toDateString();
        }
        if (in_array($screen, ['sites.tracking', 'sites.verify'], true)) {
            $data['snippet'] = self::snippet($site);
        }
        if ($screen === 'sites.verify') {
            // The check loads the script at its fingerprinted address, as the pages of the Core do (ADR 015).
            $data['trackerFingerprint'] = app(TrackerAsset::class)->fingerprint();
        }
        if ($screen === 'install' && $data['authorized'] && ! $data['migrated']) {
            $data['databaseDefaults'] = collect(config('database.connections.mariadb'))->only(['host', 'port', 'database', 'username'])->all();
        }
        // Displayed as text, so they keep their absolute form: the tracking snippet and the instance settings.
        $verbatim = array_intersect_key($data, array_flip(['snippet', 'settings', 'invitationLink']));
        $data = $verbatim + self::relativize($data);
        foreach (['websites', 'sites'] as $key) {
            if (isset($data[$key])) {
                $data[$key]->through(fn (Website $website): array => $website->toArray() + ['url' => route('sites.show', $website, false), 'edit_url' => route('sites.edit', $website, false), 'tracking_url' => route('sites.tracking', $website, false), 'favicon_url' => route('sites.favicon', $website, false), 'can_update' => Gate::allows('update', $website)]);
                $data[$key]->withPath(request()->getPathInfo());
            }
        }

        return Inertia::render('Workspace', ['screen' => $screen] + $data);
    }

    /**
     * Turns the links of this application into paths. Nuxt UI renders any link that carries a protocol as an
     * external anchor, which reloads the whole document instead of making an Inertia visit, so every address
     * the interface may follow must be sent without its host.
     */
    public static function relativize(mixed $value): mixed
    {
        $root = rtrim(url('/'), '/');

        return match (true) {
            is_string($value) => str_starts_with($value, $root.'/') ? substr($value, strlen($root)) : $value,
            is_array($value) => array_map(fn (mixed $item): mixed => self::relativize($item), $value),
            // A list built with collect() (goals, funnels) carries links too.
            $value instanceof Collection => $value->map(fn (mixed $item): mixed => self::relativize($item)),
            default => $value,
        };
    }

    private static function siteLinks(Website $site): array
    {
        $links = [];
        foreach (['filter-options', 'show', 'overview', 'edit', 'tracking', 'sharing', 'team', 'export', 'favicon', 'update', 'destroy'] as $action) {
            $links[$action] = route('sites.'.$action, $site);
        }
        foreach (['pages', 'sources', 'campaigns', 'devices', 'countries', 'events', 'sessions', 'realtime'] as $section) {
            $links[$section] = route('sites.section', [$site, $section]);
        }
        $links['api-tokens'] = route('sites.api-tokens', $site);
        $links['funnels'] = route('sites.funnels.index', $site);
        $links['goals'] = route('sites.goals.index', $site);
        $links['journeys'] = route('sites.journeys', $site);
        // Installation check
        $links['verify'] = route('sites.verify', $site);
        $links['probe'] = route('sites.verify.probe', $site);
        $links['demo'] = $site->is_demo && app()->environment('local') ? route('demo.show', $site) : null;

        return $links;
    }

    /**
     * The tag a site pastes in its pages. Automatic tracking is enabled by attributes (tracker 1.3.0): outbound links,
     * with the other hosts of the site that are not outbound, downloads, and pages not found ("auto": the page says so
     * with <meta name="perysee:status" content="404">).
     */
    public static function snippet(Website $site): string
    {
        $attributes = ['data-site' => $site->public_id, 'data-mode' => $site->tracking_mode, 'data-consent-required' => $site->consent_required ? 'true' : 'false'];
        if ($site->excluded_paths) {
            $attributes['data-exclude-paths'] = implode(',', $site->excluded_paths);
        }
        if ($site->track_outbound) {
            $attributes['data-outbound'] = 'true';
            if (count($site->allowed_domains ?? []) > 1) {
                $attributes['data-allowed-domains'] = implode(',', $site->allowed_domains);
            }
        }
        if ($site->track_downloads) {
            $attributes['data-downloads'] = 'true';
        }
        if ($site->track_404) {
            $attributes['data-not-found'] = 'auto';
        }
        $html = '';
        foreach ($attributes as $name => $value) {
            $html .= ' '.$name.'="'.e($value).'"';
        }

        return '<script defer crossorigin="anonymous" referrerpolicy="no-referrer" src="'.route('tracker.script').'"'.$html.'></script>';
    }
}
