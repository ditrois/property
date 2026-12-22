<?php

namespace App\Http\Middleware;

use App\Models\Property;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckOverdueTasks
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request); //sementara
        // Only check for authenticated users
        if (!auth()->check()) {
            return $next($request);
        }

        $user = auth()->user();
        
        // Skip check for tugas-update-statuses and tugas-lengkapi-listing pages
        if ($request->is('dashboard/tugas-update-statuses*') || 
            $request->is('dashboard/tugas-lengkapi-listing*')) {
            return $next($request);
        }
        
        // Allow access to edit and create pages for any resource
        if ($request->is('dashboard/*/edit') || 
            $request->is('dashboard/*/create') ||
            $request->is('dashboard/*/*/edit') ||
            $request->is('dashboard/*/*/create')) {
            return $next($request);
        }
        
        // Only check on index pages (dashboard root and resource index pages)
        $isIndexPage = $request->is('dashboard') || 
                       $request->is('dashboard/properties') ||
                       $request->is('dashboard/transactions') ||
                       $request->is('dashboard/people') ||
                       $request->is('dashboard/locations') ||
                       $request->is('dashboard/property-categories') ||
                       $request->is('dashboard/social-media-posts') ||
                       $request->is('dashboard/users') ||
                       preg_match('#^dashboard/[^/]+$#', $request->path());
        
        if (!$isIndexPage) {
            return $next($request);
        }

        // Check for Tugas Update Statuses with 7+ days late (highest priority)
        $hasOverdueUpdateStatus = Property::query()
            ->where('status', 'Published')
            ->where('property_lister_id', $user->id)
            ->where(function($query) {
                $query->where('status_updated_at', '<', now()->subDays(14))
                    ->orWhere(function($q) {
                        $q->whereNull('status_updated_at')
                          ->where('created_at', '<', now()->subDays(14));
                    });
            })
            ->exists();

        if ($hasOverdueUpdateStatus) {
            Notification::make()
                ->title('Tugas Update Status Terlambat')
                ->body('Tugas anda tidak dikerjakan lebih dari 7 Hari. Tolong selesaikan semua tugas anda yang sudah terlambat terlebih dahulu. Anda tidak bisa menggunakan website untuk hal lain sebelum menyelesaikan tugas.')
                ->danger()
                ->persistent()
                ->send();
                
            return redirect()->route('filament.dashboard.resources.tugas-update-statuses.index');
        }

        // Check for Tugas Lengkapi Listing with 7+ days late (secondary priority)
        $hasOverdueLengkapiListing = Property::query()
            ->where('status', 'Published')
            ->where('property_lister_id', $user->id)
            ->where(function($query) {
                $query->where(function($q) {
                    // No foto SHM (only for category_id == 3 and shm_not_provided = false)
                    $q->where('category_id', '=', 3)
                          ->where('shm_not_provided', '=', false)
                          ->where(function($subQ) {
                              $subQ->whereNull('photo_shm')
                                   ->orWhereJsonLength('photo_shm', 0);
                          });
                })
                ->orWhere(function($q) {
                    // No Google Maps link
                    $q->whereNull('link_gmaps')
                      ->orWhere('link_gmaps', '');
                })
                ->orWhere(function($q) {
                    // No foto zona (only for category_id == 3 and shm_not_provided = false)
                    $q->where('category_id', '=', 3)
                          ->where('shm_not_provided', '=', false)
                          ->where(function($subQ) {
                              $subQ->whereNull('photo_zona')
                                   ->orWhereJsonLength('photo_zona', 0);
                          });
                })
                ->orWhere(function($q) {
                    // No orang terkait
                    $q->whereDoesntHave('people');
                })
                ->orWhere(function($q) {
                    // No komisi
                    $q->whereNull('komisi')
                      ->orWhere('komisi', '');
                })
                ->orWhere(function($q) {
                    // No property images or < 3 images
                    $q->whereNull('photos')
                      ->orWhereJsonLength('photos', '<', 3);
                });
            })
            ->where('created_at', '<', now()->subDays(7))
            ->exists();

        if ($hasOverdueLengkapiListing) {
            Notification::make()
                ->title('Tugas Lengkapi Listing Terlambat')
                ->body('Tugas anda tidak dikerjakan lebih dari 7 Hari. Tolong selesaikan semua tugas anda yang sudah terlambat terlebih dahulu. Anda tidak bisa menggunakan website untuk hal lain sebelum menyelesaikan tugas.')
                ->danger()
                ->persistent()
                ->send();
                
            return redirect()->route('filament.dashboard.resources.tugas-lengkapi-listing.tugas-lengkapi-listings.index');
        }

        return $next($request);
    }
}
