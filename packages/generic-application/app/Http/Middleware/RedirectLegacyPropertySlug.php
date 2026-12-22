<?php

namespace App\Http\Middleware;

use App\Models\PropertySlugHistory;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectLegacyPropertySlug
{
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD'], true)
            && preg_match('#^(properties|dashboard/properties|api/v1/properties)/([^/]+)(/.*)?$#', $request->path(), $parts)) {
            $property = PropertySlugHistory::where('slug', $parts[2])->first()?->property;
            if ($property && $property->slug !== $parts[2]
                && ($parts[1] !== 'api/v1/properties' || $property->status === 'Published')) {
                $target = url($parts[1].'/'.$property->slug.($parts[3] ?? ''));
                if ($request->getQueryString()) {
                    $target .= '?'.$request->getQueryString();
                }

                return redirect()->to($target, 301);
            }
        }

        return $next($request);
    }
}
