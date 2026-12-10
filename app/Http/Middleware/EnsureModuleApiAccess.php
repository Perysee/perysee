<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Api\ApiError;
use App\Http\Api\ApiScopes;
use App\Modules\Api\ModuleApiRoutes;
use App\Modules\ModuleRegistry;
use App\Modules\ModuleScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after ResolveApiToken on every API route of a module: read-only, the token holds the module's own scope, and
 * the module is active for the site of the token. A module inactive for that site answers as if the route did not exist.
 */
class EnsureModuleApiAccess
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true)) {
            throw new ApiError(405, 'method_not_allowed', 'The API of a module is read-only.', [], ['Allow' => 'GET, HEAD']);
        }
        ApiScopes::require($request, ModuleApiRoutes::scope($module));
        // A module disabled while this process runs keeps its routes until the next boot: it answers like a missing one.
        if (! array_key_exists($module, app(ModuleRegistry::class)->enabled()) || ! app(ModuleScope::class)->isActiveFor($module, ModuleApiRoutes::site($request))) {
            throw ApiError::notFound();
        }

        return $next($request);
    }
}
