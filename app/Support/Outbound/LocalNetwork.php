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

namespace App\Support\Outbound;

use App\Modules\ModuleApi;

/**
 * Whether this instance may call a service on its own network: a language model served locally (Ollama) on the same
 * machine or on a private address. Only an instance that runs on a server of its own can, which it says in one of two
 * ways:
 *  - it runs from the Docker image (`perysee.install_mode` = docker);
 *  - or it was installed on a VPS without Docker and states it explicitly with PERYSEE_LOCAL_AI=true.
 *
 * A standard installation (cPanel, shared hosting) never can: the option is not offered and any local address is
 * refused on the server side. A model running on someone else's machine and the host's neighbours are not ours to
 * call, and a local model needs memory and processor time that a shared host does not give.
 *
 * What stays possible on shared hosting: a provider compatible with the OpenAI API at a public https address
 * (OpenRouter, Mistral, OpenAI…), checked by {@see OutboundUrl::check()} like any other outbound address. Only the
 * "local" mode is reserved to a VPS.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ASSISTANT_API_SINCE}.
 */
final class LocalNetwork
{
    public static function allowed(): bool
    {
        return config('perysee.install_mode') === 'docker' || config('perysee.local_ai') === true;
    }
}
