<?php

if (! function_exists('matching_buyers_for_property')) {
    /**
     * Find Buyer People records whose preferences match a given Property.
     * Uses overlap rules: any matching category id, any matching location id
     * (or any descendant), luas_tanah within range when set, and harga_global
     * within budget when set. Skips fields the buyer left empty.
     */
    function matching_buyers_for_property(\App\Models\Property $property): \Illuminate\Support\Collection
    {
        $catId = $property->category_id;
        $locId = $property->location_id;
        $locParents = $locId ? \App\Models\Location::find($locId)?->getAllParentIds() ?? [] : [];
        $locIds = array_values(array_unique(array_merge(array_filter([$locId]), $locParents)));
        $harga = $property->harga_global ?? $property->harga_jual;
        $luasTanah = $property->luas_tanah;

        return \App\Models\People::query()
            ->where('category', 'Buyer')
            ->where(function ($q) {
                $q->whereNull('buyer_status')
                  ->orWhere('buyer_status', '!=', \App\Models\People::BUYER_STATUS_NOT_SEARCHING);
            })
            ->get()
            ->filter(function (\App\Models\People $buyer) use ($catId, $locIds, $harga, $luasTanah) {
                $cats = is_array($buyer->property_categories_interest) ? $buyer->property_categories_interest : [];
                if (! empty($cats) && $catId && ! in_array($catId, array_map('intval', $cats), true)) {
                    return false;
                }

                $locs = is_array($buyer->locations_interest) ? $buyer->locations_interest : [];
                if (! empty($locs) && ! empty($locIds)) {
                    $intersect = array_intersect(array_map('intval', $locs), $locIds);
                    if (empty($intersect)) {
                        return false;
                    }
                }

                if ($buyer->min_budget && $harga && $harga < $buyer->min_budget) {
                    return false;
                }
                if ($buyer->max_budget && $harga && $harga > $buyer->max_budget) {
                    return false;
                }

                if ($buyer->min_luas_tanah && $luasTanah && $luasTanah < $buyer->min_luas_tanah) {
                    return false;
                }
                if ($buyer->max_luas_tanah && $luasTanah && $luasTanah > $buyer->max_luas_tanah) {
                    return false;
                }

                return true;
            })
            ->values();
    }
}
