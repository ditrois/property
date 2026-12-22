<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireSourcePreviewReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(in_array($request->method(), ['GET', 'HEAD'], true), 405);

        return $next($request);
    }
}
