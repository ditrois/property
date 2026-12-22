<?php

namespace App\Services;

use App\Models\Property;
use App\Models\PropertySlugHistory;
use App\Support\PropertySlug;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PropertyDecimalSlugRepair
{
    public function run(bool $apply = false): array
    {
        $rows = [];
        $scanned = 0;
        $reserved = [];
        Property::withTrashed()->select('id', 'title', 'slug', 'status', 'deleted_at')->orderBy('id')->each(function ($property) use ($apply, &$rows, &$scanned, &$reserved) {
            $scanned++;
            $base = PropertySlug::base($property->title);
            if (! preg_match('/\d[.,]\d/', $property->title ?? '')) {
                return;
            }
            $legacy = Str::slug($property->title ?? '') ?: 'properti';
            $legacyMatch = preg_match('/^'.preg_quote($legacy, '/').'(?:-\d+)?$/', $property->slug);
            $new = Property::generateUniqueSlug($property->title, $property->id, $reserved);
            $status = ! str_contains($base, '-koma-') ? 'separator_review'
                : ($new === $property->slug ? 'already_correct' : ($legacyMatch ? 'needs_repair' : 'manual_review'));
            if ($status === 'needs_repair') {
                $reserved[] = $new;
            }
            $row = ['id' => $property->id, 'title' => $property->title, 'status' => $property->status,
                'deleted' => $property->trashed(), 'old_slug' => $property->slug, 'new_slug' => $new, 'result' => $status];
            if ($apply && $status === 'needs_repair') {
                DB::transaction(function () use ($property, &$row): void {
                    $current = Property::withTrashed()->lockForUpdate()->findOrFail($property->id);
                    if ($current->slug !== $property->slug || $current->title !== $property->title) {
                        throw new \RuntimeException('Property changed during slug audit; retry the audit.');
                    }
                    $row['new_slug'] = Property::generateUniqueSlug($current->title, $current->id);
                    $alias = PropertySlugHistory::firstOrCreate(['slug' => $current->slug], ['property_id' => $current->id]);
                    if ((int) $alias->property_id !== (int) $current->id) {
                        throw new \RuntimeException('Old slug is reserved for another property.');
                    }
                    // Slug only: no availability/status/price changes, model events or external jobs.
                    DB::table('properties')->where('id', $current->id)->update(['slug' => $row['new_slug']]);
                });
                foreach ([$row['old_slug'], $row['new_slug']] as $slug) {
                    Cache::forget('property:show:'.$slug);
                    Cache::forget('property:show:v2:'.$slug);
                }
                $row['result'] = 'repaired';
            }
            $rows[] = $row;
        });
        if ($apply) {
            foreach (['home:v2', 'home:v3', 'home:v4', 'properties:sidebar:v2', 'sitemap:v1'] as $key) {
                Cache::forget($key);
            }
        }

        return ['scanned' => $scanned, 'applied' => $apply, 'listings' => $rows];
    }
}
