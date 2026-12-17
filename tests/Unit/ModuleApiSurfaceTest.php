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

namespace Tests\Unit;

use App\Analytics\Tracking\UpdateTrackingOptions;
use App\Funnels\ArchiveFunnel;
use App\Funnels\CreateFunnel;
use App\Funnels\FunnelArchived;
use App\Funnels\FunnelDefinition;
use App\Funnels\UpdateFunnel;
use App\Goals\ArchiveGoal;
use App\Goals\CreateGoal;
use App\Goals\GoalArchived;
use App\Goals\GoalDefinition;
use App\Goals\PathMatcher;
use App\Goals\UpdateGoal;
use App\Mail\Outbox\Outbox;
use App\Mail\Outbox\QueuedMail;
use App\Modules\Api\ModuleApiRoutes;
use App\Modules\Contracts\DomainEvent;
use App\Modules\Contracts\NotificationChannel;
use App\Modules\Contracts\ReportSource;
use App\Modules\ModuleProvider;
use App\Modules\ModuleQr;
use App\Modules\ModuleSettings;
use App\Modules\Notifications\Notification;
use App\Modules\Notifications\NotificationChannels;
use App\Modules\Reports\ModuleReports;
use App\Modules\Reports\PrintDocument;
use App\Modules\Reports\ReportSection;
use App\Modules\Reports\ReportSources;
use App\Support\Integration\PlatformReport;
use App\Support\Outbound\LocalNetwork;
use App\Support\Outbound\OutboundFailed;
use App\Support\Outbound\OutboundHttp;
use App\Support\Outbound\OutboundUrl;
use App\Support\Outbound\ResolvedUrl;
use App\Support\Outbound\UnsafeUrl;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;

/**
 * The surface of the classes that modules call or extend (@api): public members, and protected ones of the classes a
 * module extends. A module written for API 1 must keep working on every later release, so every change fails here
 * and is reviewed. A new method, class or constant is an addition: add it to the snapshot, with a SINCE note in
 * ModuleApi. Changing or removing a signature (an optional parameter at the end included) breaks modules and needs a
 * new API version.
 */
class ModuleApiSurfaceTest extends TestCase
{
    /** @var array<class-string, list<string>> */
    public const SNAPSHOT = [
        ArchiveFunnel::class => [
            '__invoke(App\\Models\\Website $site, int $funnelId): int',
        ],
        CreateFunnel::class => [
            '__invoke(App\\Models\\Website $site, App\\Funnels\\FunnelDefinition $definition): int',
        ],
        FunnelArchived::class => [
            'property int $funnelId',
        ],
        FunnelDefinition::class => [
            'const MIN_STEPS',
            'const MAX_STEPS',
            'property string $name',
            'property array $steps',
            'static fromInput(array $input): self',
            'stepsJson(): string',
        ],
        UpdateFunnel::class => [
            '__invoke(App\\Models\\Website $site, int $funnelId, App\\Funnels\\FunnelDefinition $definition): int',
        ],
        ArchiveGoal::class => [
            '__invoke(App\\Models\\Website $site, int $goalId): int',
        ],
        CreateGoal::class => [
            'const MAX_ACTIVE',
            '__invoke(App\\Models\\Website $site, App\\Goals\\GoalDefinition $definition): int',
        ],
        GoalArchived::class => [
            'property int $goalId',
        ],
        GoalDefinition::class => [
            'const EVENT_NAME',
            'const EVENT_NAME_MESSAGE',
            'const MATCH_MESSAGE',
            'const PATTERN_MESSAGE',
            'property string $name',
            'property string $type',
            'property string $value',
            'property int $threshold',
            'property string $match',
            'static fromInput(array $input): self',
        ],
        PathMatcher::class => [
            'const MODES',
            'static matches(string $mode, string $pattern, string $path): bool',
            'static validPattern(string $mode, string $pattern): bool',
            'static like(string $mode, string $pattern): ?string',
        ],
        ModuleApiRoutes::class => [
            'static scope(string $module): string',
            'static site(Illuminate\\Http\\Request $request): App\\Models\\Website',
        ],
        UpdateGoal::class => [
            '__invoke(App\\Models\\Website $site, int $goalId, App\\Goals\\GoalDefinition $definition): int',
        ],
        DomainEvent::class => [
            'name(): string',
            'schema(): int',
            'payload(): array',
            'siteId(): ?int',
        ],
        NotificationChannel::class => [
            'label(): string',
            'configured(): bool',
            'send(App\\Modules\\Notifications\\Notification $notification, string $target): void',
        ],
        ReportSource::class => [
            'label(): string',
            'sections(int $siteId, Illuminate\\Support\\Carbon $from, Illuminate\\Support\\Carbon $to): array',
        ],
        ModuleProvider::class => [
            'property App\\Modules\\Module $module',
            'protected loadModuleRoutes(string $file): void',
            'protected loadPublicRoutes(string $file): void',
            'protected loadApiRoutes(string $file): void',
            'protected loadShortRoutes(string $file): void',
            'protected addNavigation(string $zone, string $label, string $icon, string $route, string $place = \'modules\', array $keywords = array (
)): void',
            'protected schedule(Closure $callback): void',
            'protected shareData(Closure $resolver): void',
            'protected brand(Closure $resolver): void',
            'protected healthCard(Closure $resolver): void',
            'protected chartMarkers(Closure $resolver): void',
            'protected listen(string $event, Closure|string $listener): void',
            'protected notificationChannel(string $key, App\\Modules\\Contracts\\NotificationChannel|string $channel): void',
            'protected reportSource(string $key, App\\Modules\\Contracts\\ReportSource|string $source): void',
            'protected mailType(string $key, string $class): void',
        ],
        Outbox::class => [
            'const MAX_PAYLOAD_BYTES',
            'queue(string $module, string $to, string $type, array $payload, ?string $key = NULL): bool',
            'queueNotification(string $module, string $to, App\\Modules\\Notifications\\Notification $notification, ?string $key = NULL): bool',
        ],
        OutboundUrl::class => [
            'check(string $url, bool $allowPrivate = false): App\\Support\\Outbound\\ResolvedUrl',
            'checkLocalService(string $url): App\\Support\\Outbound\\ResolvedUrl',
            'static isPublic(string $ip): bool',
        ],
        OutboundHttp::class => [
            'const TIMEOUT_SECONDS',
            'const MAX_TIMEOUT_SECONDS',
            'toLocalService(): self',
            'withTimeout(int $seconds): self',
            'getJson(string $url, array $headers = array (
)): Illuminate\\Http\\Client\\Response',
            'postJson(string $url, array $body, array $headers = array (
), bool $allowPrivate = false): Illuminate\\Http\\Client\\Response',
            'send(string $url, string $json, array $headers = array (
), bool $allowPrivate = false): Illuminate\\Http\\Client\\Response',
        ],
        ResolvedUrl::class => [
            'property string $url',
            'property string $host',
            'property int $port',
            'property array $ips',
        ],
        UnsafeUrl::class => [
            'property string $reason',
        ],
        OutboundFailed::class => [
            'property ?int $status',
            'property ?string $hint',
            'static hintOf(string $body): ?string',
        ],
        QueuedMail::class => [
            'static fromPayload(array $payload): Illuminate\\Mail\\Mailable',
        ],
        ModuleQr::class => [
            'const MAX_LENGTH',
            'static svg(string $text, int $size = 200): ?string',
        ],
        ModuleSettings::class => [
            'get(string $module, string $key, mixed $default = NULL): mixed',
            'all(string $module): array',
            'set(string $module, string $key, mixed $value): void',
            'forget(string $module, string $key): void',
        ],
        Notification::class => [
            'const LEVELS',
            'const SUBJECT_LIMIT',
            'const BODY_LIMIT',
            'property string $subject',
            'property string $body',
            'property string $level',
            'property ?string $url',
        ],
        NotificationChannels::class => [
            'const CORE',
            'register(string $module, string $key, App\\Modules\\Contracts\\NotificationChannel|string $channel): void',
            'available(): array',
            'send(string $key, string $target, App\\Modules\\Notifications\\Notification $notification): bool',
        ],
        ModuleReports::class => [
            'const MAX_ROWS',
            'const ASSISTANT_ROWS',
            'const RECENT_DAYS',
            'const SEARCH_DAYS',
            'const BREAKDOWNS',
            'const FILTERS',
            'const FILTER_VALUES',
            'const LIVE_MINUTES',
            'for(string $module): self',
            'totals(int $siteId, Illuminate\\Support\\Carbon $from, Illuminate\\Support\\Carbon $to): array',
            'series(int $siteId, Illuminate\\Support\\Carbon $from, Illuminate\\Support\\Carbon $to, string $granularity = \'day\'): array',
            'breakdown(int $siteId, Illuminate\\Support\\Carbon $from, Illuminate\\Support\\Carbon $to, string $dimension, int $limit = 20): array',
            'goals(int $siteId, Illuminate\\Support\\Carbon $from, Illuminate\\Support\\Carbon $to): array',
            'compare(int $siteId, Illuminate\\Support\\Carbon $from, Illuminate\\Support\\Carbon $to, Illuminate\\Support\\Carbon $previousFrom, Illuminate\\Support\\Carbon $previousTo): array',
            'activity(array $siteIds): array',
            'brand(int $siteId): array',
            'eventNames(int $siteId, Illuminate\\Support\\Carbon $from, Illuminate\\Support\\Carbon $to, int $limit = 50): array',
            'searchPaths(int $siteId, string $text, int $limit = 50): array',
            'eventCounts(int $siteId, array $names, Illuminate\\Support\\Carbon $from, Illuminate\\Support\\Carbon $to): array',
            'eventProperty(int $siteId, string $event, string $key, Illuminate\\Support\\Carbon $from, Illuminate\\Support\\Carbon $to, int $limit = 50): array',
            'goalReport(int $siteId, int $goalId, Illuminate\\Support\\Carbon $from, Illuminate\\Support\\Carbon $to): array',
            'trackingSetup(int $siteId): array',
            'filteredBreakdown(int $siteId, Illuminate\\Support\\Carbon $from, Illuminate\\Support\\Carbon $to, string $dimension, array $filter, int $limit = 20): array',
            'funnels(int $siteId): array',
            'funnel(int $siteId, int $funnelId, Illuminate\\Support\\Carbon $from, Illuminate\\Support\\Carbon $to): array',
            'live(int $siteId): array',
        ],
        PrintDocument::class => [
            'const MAX_ROWS',
            'const MAX_POINTS',
            'const MAX_ATTACHMENT_BYTES',
            'pdf(): string',
            'downloadLink(string $url, ?string $label = NULL): self',
            'pdfAttachment(string $filename): ?Illuminate\\Mail\\Mailables\\Attachment',
            'pdfResponse(string $filename, bool $download = false, int $status = 200): Illuminate\\Http\\Response',
            'static make(string $title, ?App\\Models\\Website $site = NULL): self',
            'subtitle(string $subtitle): self',
            'footer(string $footer): self',
            'text(?string $heading, string $text): self',
            'metrics(array $metrics, ?string $heading = NULL): self',
            'chart(string $heading, array $points): self',
            'table(string $heading, array $columns, array $rows, ?string $empty = NULL): self',
            'items(?string $heading, array $items): self',
            'notice(string $text, string $tone = \'info\'): self',
            'render(): string',
            'response(int $status = 200): Illuminate\\Http\\Response',
        ],
        ReportSection::class => [
            'const TITLE_LIMIT',
            'const LABEL_LIMIT',
            'const VALUE_LIMIT',
            'const ROW_LIMIT',
            'property string $title',
            'property array $rows',
        ],
        ReportSources::class => [
            'const CORE',
            'const SECTIONS_PER_SOURCE',
            'const SECTIONS_TOTAL',
            'register(string $module, string $key, App\\Modules\\Contracts\\ReportSource|string $source): void',
            'collect(int $siteId, Illuminate\\Support\\Carbon $from, Illuminate\\Support\\Carbon $to): array',
        ],
        LocalNetwork::class => [
            'static allowed(): bool',
        ],
        PlatformReport::class => [
            'const PLATFORMS',
            'const FLAGS',
            'record(App\\Models\\Website $site, string $platform, string $version, array $flags = array (
)): void',
            'of(App\\Models\\Website $site): ?array',
            'forget(App\\Models\\Website $site): void',
        ],
        UpdateTrackingOptions::class => [
            'const OPTIONS',
            '__invoke(App\\Models\\Website $site, array $options, ?int $actorId = NULL): array',
        ],
    ];

    public function test_every_snapshotted_signature_still_exists_unchanged(): void
    {
        foreach (self::SNAPSHOT as $class => $expected) {
            $this->assertTrue(class_exists($class) || interface_exists($class), "{$class} was removed from the module API.");
            $actual = self::surface($class);
            foreach ($expected as $signature) {
                $this->assertContains($signature, $actual, "{$class}: \"{$signature}\" changed or was removed. Signatures of the module API may only be added.");
            }
        }
    }

    public function test_every_api_class_of_these_namespaces_is_snapshotted(): void
    {
        foreach (self::files() as $file) {

            $source = (string) file_get_contents($file);
            if (! preg_match('/^namespace (.+);$/m', $source, $namespace) || ! preg_match('/\*\s+@api\b/', $source)) {
                continue;
            }
            $class = $namespace[1].'\\'.basename($file, '.php');
            $this->assertArrayHasKey($class, self::SNAPSHOT, "{$class} is marked @api: add its signatures to the snapshot.");
            $this->assertEqualsCanonicalizing(self::surface($class), self::SNAPSHOT[$class], "{$class}: the snapshot is out of date. A new signature is fine: add it.");

        }
    }

    /**
     * Every class file that may carry @api. Domain events have their own contract test (DomainEventCatalogTest).
     *
     * @return list<string>
     */
    public static function files(): array
    {
        $root = dirname(__DIR__, 2);
        $files = [...glob($root.'/app/Goals/*.php'), ...glob($root.'/app/Funnels/*.php'), ...glob($root.'/app/Mail/Outbox/*.php'), ...glob($root.'/app/Support/Outbound/*.php'), ...glob($root.'/app/Support/Integration/*.php'), ...glob($root.'/app/Analytics/Tracking/*.php')];
        $modules = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/app/Modules', \FilesystemIterator::SKIP_DOTS));
        foreach ($modules as $file) {
            if ($file->getExtension() === 'php' && ! str_contains($file->getPathname(), '/app/Modules/Events/')) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    /** @return list<string> */
    public static function surface(string $class): array
    {
        $reflection = new ReflectionClass($class);
        // A module extends the classes that are not final: their protected members are part of the API too.
        $visible = fn (\ReflectionClassConstant|\ReflectionProperty|ReflectionMethod $member): bool => $member->isPublic() || ($member->isProtected() && ! $reflection->isFinal());
        $surface = [];
        foreach ($reflection->getReflectionConstants() as $constant) {
            if ($visible($constant) && $constant->getDeclaringClass()->getName() === $class) {
                // The name is the contract; a limit such as CreateGoal::MAX_ACTIVE may change between releases.
                $surface[] = 'const '.$constant->getName();
            }
        }
        foreach ($reflection->getProperties() as $property) {
            if ($visible($property) && $property->getDeclaringClass()->getName() === $class) {
                $surface[] = 'property '.self::type($property->getType(), $class).' $'.$property->getName();
            }
        }
        foreach ($reflection->getMethods() as $method) {
            // Modules resolve these classes from the container: constructors and their dependencies are not part of the API.
            if (! $visible($method) || $method->getDeclaringClass()->getName() !== $class || $method->isConstructor()) {
                continue;
            }
            $parameters = array_map(fn (ReflectionParameter $parameter): string => self::type($parameter->getType(), $class).' $'.$parameter->getName().($parameter->isDefaultValueAvailable() ? ' = '.var_export($parameter->getDefaultValue(), true) : ''), $method->getParameters());
            $surface[] = ($method->isProtected() ? 'protected ' : '').($method->isStatic() ? 'static ' : '').$method->getName().'('.implode(', ', $parameters).'): '.self::type($method->getReturnType(), $class);
        }

        return $surface;
    }

    /** The class itself is written self: PHP 8.5 reflects a declared self as the class name, earlier versions as self. */
    private static function type(?ReflectionType $type, string $class): string
    {
        return match (true) {
            $type === null => 'mixed',
            $type instanceof ReflectionNamedType => ($type->allowsNull() && $type->getName() !== 'mixed' && $type->getName() !== 'null' ? '?' : '').($type->getName() === $class ? 'self' : $type->getName()),
            $type instanceof ReflectionUnionType => implode('|', array_map(fn (ReflectionType $part): string => self::type($part, $class), $type->getTypes())),
            default => (string) $type,
        };
    }
}
