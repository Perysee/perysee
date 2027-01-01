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

declare(strict_types=1);

namespace App\Modules;

use App\Models\Website;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

/**
 * What enabled modules contribute to the existing interface: navigation entries, per-module page data
 * and the instance branding. The core decides where each contribution appears and validates it.
 */
final class ModuleExtensions
{
    public const ZONES = ['workspace', 'admin', 'site'];

    /** Where a site entry shows: beside the report menus, inside one of them, in Manage, or in the Modules menu. */
    public const PLACES = ['modules', 'reports', 'manage', 'email', 'traffic', 'audience', 'behavior'];

    /** The places that are reports, for the command palette. */
    public const REPORT_PLACES = ['reports', 'email', 'traffic', 'audience', 'behavior'];

    public const DEFAULT_BRANDING = ['name' => 'Perysee', 'logo' => null, 'accent' => null, 'logo_dark' => null, 'favicon' => null];

    public function __construct(private ModuleScope $scope) {}

    /** @var array<string, list<array{module: string, label: string, icon: string, route: string, place: string, keywords: list<string>}>> */
    private array $navigation = ['workspace' => [], 'admin' => [], 'site' => []];

    /** @var array<string, Closure(Request): array<string, mixed>> */
    private array $data = [];

    /** @var array<string, Closure(?Website): array<string, mixed>> */
    private array $branding = [];

    /** @var array<string, Closure(): array<string, mixed>> */
    private array $healthCards = [];

    /** @var array<string, Closure(Website, string, string): array<int, mixed>> */
    private array $chartMarkers = [];

    /** @var array<string, true> Modules that serve API routes, by id. */
    private array $apiModules = [];

    private ?string $shortModule = null;

    public const MAX_MARKERS = 100;

    /** Words a module may add so the command palette finds its entry: at most 8, each up to 40 characters. */
    public const MAX_KEYWORDS = 8;

    public const MAX_KEYWORD_LENGTH = 40;

    /**
     * @param  array<int, mixed>  $keywords
     */
    public function addNavigation(string $module, string $zone, string $label, string $icon, string $route, string $place = 'modules', array $keywords = []): void
    {
        if (! in_array($zone, self::ZONES, true)) {
            throw new InvalidArgumentException("Unknown navigation zone \"{$zone}\". Use one of: ".implode(', ', self::ZONES).'.');
        }
        // An unknown place is not an error: a newer module keeps working, its entry listed under Modules.
        $place = in_array($place, self::PLACES, true) ? $place : 'modules';
        $this->navigation[$zone][] = ['module' => $module, 'label' => $label, 'icon' => $icon, 'route' => $route, 'place' => $place, 'keywords' => self::keywords($keywords)];
    }

    /**
     * Keywords are search aids, never an error: what is not a short string is dropped.
     *
     * @param  array<int, mixed>  $keywords
     * @return list<string>
     */
    private static function keywords(array $keywords): array
    {
        $kept = [];
        foreach ($keywords as $keyword) {
            if (! is_string($keyword)) {
                continue;
            }
            $keyword = trim($keyword);
            if ($keyword === '' || mb_strlen($keyword) > self::MAX_KEYWORD_LENGTH || in_array($keyword, $kept, true)) {
                continue;
            }
            $kept[] = $keyword;
            if (count($kept) === self::MAX_KEYWORDS) {
                break;
            }
        }

        return $kept;
    }

    /**
     * @param  Closure(Request): array<string, mixed>  $resolver
     */
    public function shareData(string $module, Closure $resolver): void
    {
        $this->data[$module] = $resolver;
    }

    /**
     * @param  Closure(?Website): array<string, mixed>  $resolver
     */
    public function brand(string $module, Closure $resolver): void
    {
        $this->branding[$module] = $resolver;
    }

    /**
     * A status card on the instance health page, resolved each time an administrator opens it.
     *
     * @param  Closure(): array<string, mixed>  $resolver
     */
    public function healthCard(string $module, Closure $resolver): void
    {
        $this->healthCards[$module] = $resolver;
    }

    /**
     * Each card is reduced to a title, a status and a short list of label/value lines of plain text, so a module
     * can report a state but never inject markup. A card that fails or has no title is left out.
     *
     * @return list<array{module: string, title: string, status: string, items: list<array{label: string, value: string}>}>
     */
    public function healthCards(): array
    {
        $cards = [];
        foreach ($this->healthCards as $module => $resolver) {
            try {
                $card = $resolver();
            } catch (Throwable $exception) {
                Log::warning("Module {$module} could not provide its health card.", ['exception' => $exception]);
                app(ModuleFailures::class)->report($module, $exception, 'health card');

                continue;
            }
            $title = is_string($card['title'] ?? null) ? $this->plain($card['title'], 60) : '';
            if ($title === '') {
                continue;
            }
            $items = [];
            foreach (is_array($card['items'] ?? null) ? $card['items'] : [] as $item) {
                $value = is_array($item) ? ($item['value'] ?? null) : null;
                if (! is_string($item['label'] ?? null) || ! (is_string($value) || is_int($value) || is_float($value))) {
                    continue;
                }
                $items[] = ['label' => $this->plain($item['label'], 60), 'value' => $this->plain((string) $value, 200)];
            }
            $cards[] = ['module' => $module, 'title' => $title, 'status' => ($card['status'] ?? null) === 'ok' ? 'ok' : 'attention', 'items' => array_slice($items, 0, 12)];
        }

        return $cards;
    }

    /**
     * @param  Closure(Website, string, string): array<int, mixed>  $resolver
     */
    public function api(string $module): void
    {
        $this->apiModules[$module] = true;
    }

    /** The module that answers on /l/{code}: the first to ask keeps it, any other is refused. */
    public function claimShort(string $module): ?string
    {
        $this->shortModule ??= $module;

        return $this->shortModule === $module ? null : $this->shortModule;
    }

    /** @return list<string> The modules that serve API routes, whatever the site. */
    public function apiModules(): array
    {
        return array_keys($this->apiModules);
    }

    public function chartMarkers(string $module, Closure $resolver): void
    {
        $this->chartMarkers[$module] = $resolver;
    }

    /**
     * The dated notes modules draw on the charts of $site between two local days (Y-m-d, both included). Only modules
     * active on the site are asked; each marker is checked here and reduced to plain text, at most MAX_MARKERS in all.
     *
     * @return list<array{module: string, date: string, label: string, description: string|null}>
     */
    public function markers(Website $site, string $from, string $to): array
    {
        $markers = [];
        foreach ($this->chartMarkers as $module => $resolver) {
            if (! $this->scope->isActiveFor($module, $site)) {
                continue;
            }
            try {
                $items = $resolver($site, $from, $to);
            } catch (Throwable $exception) {
                Log::warning("Module {$module} could not provide its chart markers.", ['exception' => $exception]);
                app(ModuleFailures::class)->report($module, $exception, 'chart markers');

                continue;
            }
            foreach (is_array($items) ? $items : [] as $item) {
                $date = is_array($item) ? ($item['date'] ?? null) : null;
                $label = is_array($item) && is_string($item['label'] ?? null) ? $this->plain($item['label'], 80) : '';
                if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || $date < $from || $date > $to || $label === '') {
                    continue;
                }
                $description = is_string($item['description'] ?? null) ? $this->plain($item['description'], 200) : '';
                $markers[] = ['module' => $module, 'date' => $date, 'label' => $label, 'description' => $description !== '' ? $description : null];
                if (count($markers) === self::MAX_MARKERS) {
                    return $markers;
                }
            }
        }

        return $markers;
    }

    private function plain(string $text, int $limit): string
    {
        return trim(mb_substr(preg_replace('/\p{Cc}+/u', ' ', $text) ?? '', 0, $limit));
    }

    /**
     * @return array<string, list<array{module: string, label: string, icon: string, url: string}>>
     */
    public function navigation(bool $includeAdmin, ?Website $site = null): array
    {
        $zones = [];
        foreach (self::ZONES as $zone) {
            $items = match ($zone) {
                'admin' => $includeAdmin ? $this->navigation[$zone] : [],
                // Site entries exist only inside a site, and only for modules active on it.
                'site' => $site ? array_filter($this->navigation[$zone], fn (array $item): bool => $this->scope->isActiveFor($item['module'], $site)) : [],
                default => $this->navigation[$zone],
            };
            $zones[$zone] = array_values(array_map(fn (array $item): array => [
                'module' => $item['module'],
                'label' => $item['label'],
                'icon' => $item['icon'],
                'place' => $item['place'],
                'keywords' => $item['keywords'],
                'url' => $zone === 'site' ? route($item['route'], $site) : route($item['route']),
            ], $items));
        }

        return $zones;
    }

    /**
     * The reports modules add to a site (the report places), for the command palette outside that site.
     *
     * @return list<array{label: string, icon: string, keywords: list<string>, url: string}>
     */
    public function siteReports(Website $site): array
    {
        $reports = array_filter($this->navigation['site'], fn (array $item): bool => in_array($item['place'], self::REPORT_PLACES, true) && $this->scope->isActiveFor($item['module'], $site));

        return array_values(array_map(fn (array $item): array => [
            'label' => $item['label'],
            'icon' => $item['icon'],
            'keywords' => $item['keywords'],
            'url' => route($item['route'], $site, false),
        ], $reports));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function data(Request $request, ?Website $site = null): array
    {
        $shared = [];
        foreach ($this->data as $module => $resolver) {
            if (! $this->scope->isActiveFor($module, $site)) {
                continue;
            }
            try {
                $shared[$module] = $resolver($request);
            } catch (Throwable $exception) {
                Log::warning("Module {$module} could not provide its page data.", ['exception' => $exception]);
                app(ModuleFailures::class)->report($module, $exception, 'page data');
            }
        }

        return $shared;
    }

    /**
     * The first module with a valid branding wins. The resolver receives the site being viewed (null on the sign-in page
     * and instance pages), so a module can give each client its own brand. Each value is validated here, so a module
     * can only change the name, image addresses and one colour, never inject markup or styles.
     *
     * @return array{name: string, logo: string|null, accent: string|null, logo_dark: string|null, favicon: string|null}
     */
    public function branding(?Website $site = null): array
    {
        $resolved = $this->resolveBranding($site);
        if ($resolved === null) {
            return self::DEFAULT_BRANDING;
        }
        $custom = $resolved['custom'];
        $name = is_string($custom['name'] ?? null) ? trim($custom['name']) : '';
        $accent = $custom['accent'] ?? null;

        return [
            'name' => $name !== '' && mb_strlen($name) <= 40 && ! preg_match('/[\p{Cc}<>]/u', $name) ? $name : self::DEFAULT_BRANDING['name'],
            'logo' => $this->imageAddress($custom['logo'] ?? null),
            'accent' => is_string($accent) && preg_match('/^#[0-9a-fA-F]{6}$/D', $accent) ? $accent : null,
            'logo_dark' => $this->imageAddress($custom['logo_dark'] ?? null),
            'favicon' => $this->imageAddress($custom['favicon'] ?? null),
        ];
    }

    /** Largest logo file read for a PDF, in bytes. */
    public const MAX_LOGO_FILE_BYTES = 1_048_576;

    /**
     * The bytes of the brand logo, for a PDF: a module gives it as "logo_file", a path on the local disk inside its
     * own folder (storage/app/modules/<id>/). Null when the brand has none, or the path leaves that folder.
     */
    public function brandLogoFile(?Website $site = null): ?string
    {
        $resolved = $this->resolveBranding($site);
        $file = $resolved['custom']['logo_file'] ?? null;
        if (! is_string($file) || str_contains($file, '..') || str_contains($file, "\0") || ! str_starts_with($file, 'modules/'.$resolved['module'].'/')) {
            return null;
        }
        $disk = Storage::disk('local');
        if (! $disk->exists($file) || $disk->size($file) > self::MAX_LOGO_FILE_BYTES) {
            return null;
        }

        return $disk->get($file);
    }

    /** Whether no module can rename or dress this instance, on any page or site. */
    public function hasStockBranding(): bool
    {
        return $this->branding === [];
    }

    /**
     * The brand chosen for a site: the first module whose resolver answers, with what it answered.
     *
     * @return array{module: string, custom: array<string, mixed>}|null
     */
    private function resolveBranding(?Website $site): ?array
    {
        foreach ($this->branding as $module => $resolver) {
            // A site-limited module brands only the pages of its sites, never the sign-in page or instance pages.
            if (! $this->scope->coversAllSites($module) && ($site === null || ! $this->scope->isActiveFor($module, $site))) {
                continue;
            }
            try {
                $custom = $resolver($site);
            } catch (Throwable $exception) {
                Log::warning("Module {$module} could not provide its branding.", ['exception' => $exception]);
                app(ModuleFailures::class)->report($module, $exception, 'branding');

                continue;
            }

            return ['module' => $module, 'custom' => is_array($custom) ? $custom : []];
        }

        return null;
    }

    /** An https or same-site image address with nothing that could leave an HTML attribute, or null. */
    private function imageAddress(mixed $value): ?string
    {
        return is_string($value) && preg_match('#^(https://|/)[^\s"\'<>\\\\]+$#D', $value) ? $value : null;
    }
}
