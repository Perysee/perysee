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

namespace App\Mail\Outbox;

use App\Mail\ModuleNotificationMail;
use App\Modules\ModuleRegistry;
use InvalidArgumentException;

/**
 * The kinds of message the outgoing queue can rebuild: "core.notification" and those modules declare. A key is
 * "<module id>.<name>", like a notification channel key, so a module cannot take another's.
 */
final class MailTypes
{
    public const CORE = 'core';

    private const KEY_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])?\.[a-z0-9][a-z0-9._-]{0,39}$/D';

    /** @var array<string, array{module: string, class: class-string<QueuedMail>}> */
    private array $types;

    public function __construct()
    {
        $this->types = ['core.notification' => ['module' => self::CORE, 'class' => ModuleNotificationMail::class]];
    }

    /** @param class-string<QueuedMail> $class */
    public function register(string $module, string $key, string $class): void
    {
        if (! preg_match(self::KEY_PATTERN, $key) || ! str_starts_with($key, $module.'.')) {
            throw new InvalidArgumentException("Mail type \"{$key}\" must be \"{$module}.<name>\" (letters, digits, dashes, dots, underscores).");
        }
        if (isset($this->types[$key])) {
            throw new InvalidArgumentException("Mail type \"{$key}\" is already declared.");
        }
        if (! is_subclass_of($class, QueuedMail::class)) {
            throw new InvalidArgumentException("\"{$class}\" does not implement the QueuedMail contract.");
        }
        $this->types[$key] = ['module' => $module, 'class' => $class];
    }

    /**
     * The class that rebuilds a message of this type, or null when nobody declares it or its module is disabled.
     *
     * @return class-string<QueuedMail>|null
     */
    public function resolve(string $key): ?string
    {
        $entry = $this->types[$key] ?? null;
        if ($entry === null || ($entry['module'] !== self::CORE && ! (app(ModuleRegistry::class)->all()[$entry['module']]->enabled ?? false))) {
            return null;
        }

        return $entry['class'];
    }
}
