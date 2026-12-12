<?php

use App\Models\Property;
use App\Models\PropertyCategory;
use Illuminate\Support\Collection;

function format_price_idr(float $price): string
{
    foreach ([1_000_000_000 => 'Miliar', 1_000_000 => 'Juta', 1_000 => 'Ribu'] as $unit => $label) {
        if ($price >= $unit) {
            return rtrim(rtrim(number_format($price / $unit, 2, ',', '.'), '0'), ',').' '.$label;
        }
    }

    return 'Rp '.number_format($price, 0, ',', '.');
}

function categories_with_aggregate_counts(): Collection
{
    $categories = PropertyCategory::query()->select('id', 'name', 'parent_id', 'full_path')->orderBy('name')->get();
    $counts = Property::query()->where('status', 'Published')->whereNotNull('category_id')
        ->selectRaw('category_id, count(*) as total')->groupBy('category_id')->pluck('total', 'category_id');

    $children = $categories->groupBy(fn (PropertyCategory $category) => $category->parent_id ?? 0);
    $totals = [];
    $visiting = [];
    $totalFor = function (int $id) use (&$totalFor, &$totals, &$visiting, $children, $counts): int {
        if (isset($visiting[$id])) {
            return 0;
        }
        if (isset($totals[$id])) {
            return $totals[$id];
        }
        $visiting[$id] = true;
        $total = (int) ($counts[$id] ?? 0);
        foreach ($children[$id] ?? [] as $child) {
            $total += $totalFor($child->id);
        }
        unset($visiting[$id]);

        return $totals[$id] = $total;
    };

    return $categories->map(function (PropertyCategory $category) use ($totalFor): array {

        return [
            'id' => $category->id,
            'name' => $category->full_path,
            'count' => $totalFor($category->id),
        ];
    })->filter(fn (array $category) => $category['count'] > 0)->values();
}
