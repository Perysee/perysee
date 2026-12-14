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

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** The machine-readable description of the API. It is public: it contains no data and no secret. */
class OpenApiController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $document = json_decode((string) file_get_contents(resource_path('openapi/v1.json')), true, flags: JSON_THROW_ON_ERROR);
        $document['servers'] = [['url' => url('/api/v1')]];

        return response()->json($document);
    }
}
