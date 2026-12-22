<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;

class SetActiveMenu
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $currentRoute = $request->route()->getName();
        
        // Set active menu based on current route
        $activeMenu = match(true) {
            str_starts_with($currentRoute, 'properties.') => 'properties',
            default => 'home',
        };

        // Share active menu with all views
        View::share('activeMenu', $activeMenu);
        
        return $next($request);
    }
}
