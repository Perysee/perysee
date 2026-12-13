<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * A screen of the workspace that could not load or render in the browser of a member, written to the log of the
 * instance: the error screen tells to read it, and the console of a phone is out of reach.
 */
final class ClientErrorController extends Controller
{
    public function store(Request $request): Response
    {
        $report = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:500'],
            'screen' => ['nullable', 'string', 'max:100'],
            'url' => ['nullable', 'string', 'max:500'],
        ]);
        Log::warning('A screen of the workspace could not load in the browser', [
            'name' => $report['name'] ?? null,
            'message' => $report['message'],
            'screen' => $report['screen'] ?? null,
            'url' => $report['url'] ?? null,
            'user' => $request->user()->id,
            'browser' => mb_substr((string) $request->userAgent(), 0, 300),
        ]);

        return response()->noContent();
    }
}
