<?php

namespace App\Http\Middleware;

use App\Support\MediaStorage;
use Closure;
use Illuminate\Http\Request;

class PauseMediaWrites
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            && ! $request->is('dashboard/login', 'dashboard/logout') && MediaStorage::writesPaused()) {
            return response()->json(['message' => 'Penyimpanan media sedang diperbarui. Silakan coba kembali sebentar lagi.'], 503)
                ->header('Retry-After', '60');
        }

        return $next($request);
    }
}
