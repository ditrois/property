<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiReadAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $resource = $request->route('resource');

        // Only an explicit, configured catalogue allowlist is public. Unknown
        // resources and specialized internal routes fail closed by default.
        if (is_string($resource) && config("api.resources.{$resource}.public_read") === true) {
            return $next($request);
        }

        // Reuse the existing privileged API credential; no new secret or
        // configuration change is needed. Never authenticate from query strings.
        return app(EnsureApiWriteToken::class)->handle($request, $next);
    }
}
