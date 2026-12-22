<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
class PublicApiController extends Controller
{
    private const PLACEHOLDER_IMAGE = 'property/photos/01K87DMAAP3WYFFWDN6ZYFV1CJ.svg';
    private const FILTER_CACHE_TTL = 600;
    public function meta(): JsonResponse
    {
        $sidebar = Cache::remember('properties:sidebar:v2', self::FILTER_CACHE_TTL, function () {
            return ['categories' => categories_with_aggregate_counts(), 'locations' => $this->locationsWithCounts()];
        });
        return response()->json(['data' => ['site' => ['name' => 'Devi Property Bali', 'whatsapp' => \App\Support\RuntimePolicy::text('extension.texts.T_48d0fb581349be9d12a35448'), 'tiktok' => 'https://www.tiktok.com/@devi_propertybali', 'instagram' => \App\Support\RuntimePolicy::text('extension.texts.T_0658772051ff9c695c58a382')], 'categories' => $sidebar['categories']->values(), 'locations' => $sidebar['locations']->values(), 'types' => ['Dijual', 'Disewakan'], 'sort_options' => [['value' => 'price_low_high', 'label' => 'Harga: rendah → tinggi'], ['value' => 'price_high_low', 'label' => 'Harga: tinggi → rendah'], ['value' => 'newest', 'label' => 'Terbaru'], ['value' => 'name_asc', 'label' => 'Nama: A → Z'], ['value' => 'name_desc', 'label' => 'Nama: Z → A']]]]);
    }
    public function properties(Request $request): JsonResponse
    {
        $filters = $request->only(['search', 'category_id', 'location_id', 'min_price', 'max_price', 'bedrooms', 'bathrooms', 'min_area', 'max_area', 'floors', 'sort', 'type']);
        $perPage = (int) $request->query('per_page', 12);
        if ($perPage < 1 || $perPage > 50) {
            $perPage = 12;
        }
        $query = Property::query()->select(['id', 'slug', 'title', 'type', 'photos', 'primary_image', 'photo_denah', 'selling_points', 'hide_price', 'harga_jual', 'harga_per', 'harga_global', 'luas_tanah', 'luas_bangunan', 'jumlah_kamar', 'jumlah_kamar_mandi', 'jumlah_lantai', 'category_id', 'location_id', 'status', 'priority', 'verified_at', 'created_at'])->with(['marketplaceCode:property_id,code', 'location:id,name,parent_id,full_path', 'category:id,name,parent_id,full_path'])->where('status', 'Published');
        if (!empty($filters['type']) && in_array($filters['type'], ['Dijual', 'Disewakan'], true)) {
            $query->where('type', $filters['type']);
        }
        if (!empty($filters['search'])) {
            $matchingLocationIds = Location::searchWithParents($filters['search']);
            $query->where(function ($q) use ($filters, $matchingLocationIds) {
                $q->where('title', 'like', '%' . $filters['search'] . '%');
                $q->orWhereHas('marketplaceCode', fn($code) => $code->where('code', strtoupper(trim($filters['search']))));
                if (!empty($matchingLocationIds)) {
                    $q->orWhereIn('location_id', $matchingLocationIds);
                }
            });
        }
        if (!empty($filters['category_id'])) {
            $category = PropertyCategory::find($filters['category_id']);
            if ($category) {
                $categoryIds = array_merge([$category->id], $category->getAllChildrenIds());
                $query->whereIn('category_id', $categoryIds);
            }
        }
        if (!empty($filters['location_id'])) {
            $location = Location::find($filters['location_id']);
            if ($location) {
                $locationIds = array_merge([$location->id], $location->getAllChildrenIds());
                $query->whereIn('location_id', $locationIds);
            }
        }
        if (!empty($filters['min_price'])) {
            $query->where('hide_price', false)->where('harga_jual', '>=', $filters['min_price']);
        }
        if (!empty($filters['max_price'])) {
            $query->where('hide_price', false)->where('harga_jual', '<=', $filters['max_price']);
        }
        if (!empty($filters['bedrooms'])) {
            $query->where('jumlah_kamar', '=', $filters['bedrooms']);
        }
        if (!empty($filters['bathrooms'])) {
            $query->where('jumlah_kamar_mandi', '=', $filters['bathrooms']);
        }
        if (!empty($filters['min_area'])) {
            $query->where('luas_tanah', '>=', $filters['min_area']);
        }
        if (!empty($filters['max_area'])) {
            $query->where('luas_tanah', '<=', $filters['max_area']);
        }
        if (!empty($filters['floors'])) {
            $query->where('jumlah_lantai', '=', $filters['floors']);
        }
        switch ($filters['sort'] ?? 'price_low_high') {
            case 'price_high_low':
                $query->orderBy('hide_price')->orderByRaw('CASE WHEN hide_price = 0 THEN harga_global END desc');
                break;
            case 'name_asc':
                $query->orderBy('title');
                break;
            case 'name_desc':
                $query->orderBy('title', 'desc');
                break;
            case 'newest':
                $query->latest();
                break;
            default:
                $query->orderBy('hide_price')->orderByRaw('CASE WHEN hide_price = 0 THEN harga_global END asc');
        }
        // Offset pagination needs a total order: equal prices (including
        // hidden prices), names or creation times must not move between pages.
        $query->orderBy('id');
        $paginator = $query->paginate($perPage)->withQueryString();
        $items = $paginator->getCollection()->map(fn($p) => $this->transformProperty($p));
        return response()->json(['data' => $items, 'meta' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total(), 'from' => $paginator->firstItem(), 'to' => $paginator->lastItem()], 'links' => ['first' => $paginator->url(1), 'last' => $paginator->url($paginator->lastPage()), 'prev' => $paginator->previousPageUrl(), 'next' => $paginator->nextPageUrl()], 'filters' => $filters]);
    }
    public function property(string $key): JsonResponse
    {
        $property = Property::query()->with(['marketplaceCode:property_id,code', 'category:id,name,parent_id,full_path', 'location:id,name,parent_id,full_path'])->where('slug', $key)->first();
        if (!$property && ctype_digit($key)) {
            $property = Property::query()->with(['category:id,name,parent_id,full_path', 'location:id,name,parent_id,full_path'])->find((int) $key);
        }
        // 'Published' — the stored value is capitalised, as the index query and
        // every other status check in this app already assume. The lowercase
        // comparison here 404'd this endpoint for every property.
        if (!$property || $property->status !== 'Published') {
            return response()->json(['message' => 'Property not found'], 404);
        }
        return response()->json(['data' => $this->transformPropertyDetail($property)]);
    }
    public function categories(): JsonResponse
    {
        $cats = Cache::remember('api:categories:v1', self::FILTER_CACHE_TTL, function () {
            return categories_with_aggregate_counts()->values();
        });
        return response()->json(['data' => $cats]);
    }
    public function locations(): JsonResponse
    {
        $locs = Cache::remember('api:locations:v1', self::FILTER_CACHE_TTL, function () {
            return $this->locationsWithCounts()->values();
        });
        return response()->json(['data' => $locs]);
    }
    private function transformProperty(Property $p): array
    {
        $hg = $p->harga_global;
        return [
            'id' => $p->id,
            'marketplace_code' => $p->marketplaceCode?->code,
            'slug' => $p->slug,
            'url' => route('properties.show', $p->slug ?: $p->id),
            'title' => $p->publicText($p->title),
            'description' => $p->selling_points ? implode(', ', array_slice($p->publicTexts($p->selling_points), 0, 3)) : '',
            'type' => $p->type,
            'priority' => $p->priority,
            'verified_at' => optional($p->verified_at)->toIso8601String(),
            'is_verified' => $p->isVerified(),
            'category' => $p->category?->full_path,
            'category_id' => $p->category_id,
            'location' => $p->location?->full_path,
            'location_id' => $p->location_id,
            'hide_price' => (bool) $p->hide_price,
            'price' => $p->hide_price ? null : $p->harga_jual,
            'price_per' => $p->hide_price ? null : $p->harga_per,
            'price_total' => $p->hide_price ? null : $hg,
            'currency' => 'IDR',
            // Explicit Marketplace contract: this is the configured Gambar
            // Utama (or the model's safe fallback) and must be uploaded first.
            'primary_image' => $this->absoluteImage($p->coverImagePath() ?? self::PLACEHOLDER_IMAGE),
            'image' => $this->absoluteImage($p->coverImagePath() ?? self::PLACEHOLDER_IMAGE),
            'images' => collect($p->galleryImagePaths())->map(fn($x) => $this->absoluteImage($x))->values(),
            // Variant covers must be property photos, not SHM, maps or floor plans.
            'marketplace_images' => collect($p->photos ?? [])->map(fn($x) => $this->absoluteImage($x))->values(),
            'specs' => array_filter(['bedrooms' => $p->jumlah_kamar, 'bathrooms' => $p->jumlah_kamar_mandi, 'floors' => $p->jumlah_lantai, 'land_area_m2' => $p->luas_tanah, 'building_area_m2' => $p->luas_bangunan], fn($v) => $v !== null && $v !== ''),
            'created_at' => optional($p->created_at)->toIso8601String(),
        ];
    }
    private function transformPropertyDetail(Property $p): array
    {
        $base = $this->transformProperty($p);
        $base['photos'] = collect($p->galleryImagePaths())->map(fn($x) => $this->absoluteImage($x))->values();
        $base['photo_denah'] = collect(is_array($p->photo_denah) ? $p->photo_denah : [])->map(fn($x) => $this->absoluteImage($x))->values();
        $base['videos'] = collect(is_array($p->video) ? $p->video : [])->map(fn($x) => $this->absoluteImage($x))->values();
        $base['selling_points'] = array_values(array_filter($p->publicTexts($p->selling_points), fn($v) => trim((string) $v) !== ''));
        $base['benefit_tambahan'] = array_values(array_filter($p->publicTexts($p->benefit_tambahan), fn($v) => trim((string) $v) !== ''));
        $base['hadap_ke'] = is_array($p->hadap_ke) ? array_values($p->hadap_ke) : [];
        $base['detail_lainnya'] = $p->publicText($p->detail_lainnya);
        $base['lebar_jalan'] = $p->lebar_jalan;
        $base['lebar_depan'] = $p->lebar_depan;
        $base['panjang'] = $p->panjang;
        $base['daya_listrik'] = $p->daya_listrik;
        $base['carport'] = $p->carport;
        $base['hook'] = (bool) $p->hook;
        $base['akses_jalan'] = $p->akses_jalan;
        $base['air'] = $p->air;
        $base['zona'] = $p->zona;
        $base['pajak'] = $p->pajak;
        // Staff-only fields intentionally NOT exposed: harga_nett, komisi,
        // private_details, note_lokasi, titik_koordinat, photo_shm,
        // link_gmaps, link_gdrive, lister.email.
        return $base;
    }
    public function transactions(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 20);
        if ($perPage < 1 || $perPage > 100) {
            $perPage = 20;
        }
        $query = Transaction::query()->with(['buyer', 'notaris', 'listingAgent', 'buyerAgent', 'createdBy', 'property:id,slug,title,type,hide_price,harga_jual,harga_per,harga_global,status,category_id,location_id', 'property.category:id,name,parent_id,full_path', 'property.location:id,name,parent_id,full_path']);
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($propertyId = $request->query('property_id')) {
            $query->where('property_id', (int) $propertyId);
        }
        if ($buyerId = $request->query('buyer_id')) {
            $query->where('buyer_id', (int) $buyerId);
        }
        switch ($request->query('sort', 'newest')) {
            case 'oldest':
                $query->oldest();
                break;
            case 'amount_desc':
                $query->orderBy('harga_deal_global', 'desc');
                break;
            case 'amount_asc':
                $query->orderBy('harga_deal_global', 'asc');
                break;
            default:
                $query->latest();
        }
        $paginator = $query->paginate($perPage)->withQueryString();
        $items = $paginator->getCollection()->map(fn(Transaction $t) => $this->transformTransaction($t));
        return response()->json(['data' => $items, 'meta' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total(), 'from' => $paginator->firstItem(), 'to' => $paginator->lastItem()], 'links' => ['first' => $paginator->url(1), 'last' => $paginator->url($paginator->lastPage()), 'prev' => $paginator->previousPageUrl(), 'next' => $paginator->nextPageUrl()]]);
    }
    public function transaction(string $key): JsonResponse
    {
        if (!ctype_digit($key)) {
            return response()->json(['message' => 'Transaction not found'], 404);
        }
        $transaction = Transaction::query()->with(['buyer', 'notaris', 'listingAgent', 'buyerAgent', 'createdBy', 'property', 'property.category:id,name,parent_id,full_path', 'property.location:id,name,parent_id,full_path'])->find((int) $key);
        if (!$transaction) {
            return response()->json(['message' => 'Transaction not found'], 404);
        }
        return response()->json(['data' => $this->transformTransaction($transaction)]);
    }
    private function transformTransaction(Transaction $t): array
    {
        $payments = array_values(array_map(function ($p) {
            return ['date' => $p['date'] ?? null, 'amount' => isset($p['amount']) ? (float) $p['amount'] : null, 'notes' => $p['notes'] ?? null];
        }, is_array($t->commission_payments) ? $t->commission_payments : []));
        $paidCommission = array_sum(array_map(fn($p) => (float) ($p['amount'] ?? 0), $payments));
        return ['id' => $t->id, 'status' => $t->status, 'status_label' => Transaction::getStatuses()[$t->status] ?? $t->status, 'harga_deal_global' => $t->harga_deal_global !== null ? (int) $t->harga_deal_global : null, 'total_commission' => $t->total_commission !== null ? (float) $t->total_commission : null, 'paid_commission' => $paidCommission, 'currency' => 'IDR', 'commission_payments' => $payments, 'buyer_id' => $t->buyer_id, 'notaris_id' => $t->notaris_id, 'listing_agent_id' => $t->listing_agent_id, 'buyer_agent_id' => $t->buyer_agent_id, 'property_id' => $t->property_id, 'created_by_id' => $t->created_by, 'listing_agent_bagi_hasil_percentage' => (float) $t->listing_agent_bagi_hasil_percentage, 'buyer_agent_bagi_hasil_percentage' => (float) $t->buyer_agent_bagi_hasil_percentage, 'notes' => $t->notes, 'buyer' => $t->buyer ? ['id' => $t->buyer->id, 'name' => $t->buyer->name, 'whatsapp_number' => $t->buyer->whatsapp_number, 'category' => $t->buyer->category] : null, 'notaris' => $t->notaris ? ['id' => $t->notaris->id, 'name' => $t->notaris->name, 'whatsapp_number' => $t->notaris->whatsapp_number, 'category' => $t->notaris->category] : null, 'listing_agent' => $t->listingAgent ? ['id' => $t->listingAgent->id, 'name' => $t->listingAgent->name, 'role' => $t->listingAgent->role] : null, 'buyer_agent' => $t->buyerAgent ? ['id' => $t->buyerAgent->id, 'name' => $t->buyerAgent->name, 'role' => $t->buyerAgent->role] : null, 'property' => $t->property ? ['id' => $t->property->id, 'slug' => $t->property->slug, 'title' => $t->property->publicText($t->property->title), 'type' => $t->property->type, 'status' => $t->property->status, 'hide_price' => (bool) $t->property->hide_price, 'price' => $t->property->hide_price ? null : $t->property->harga_jual, 'price_per' => $t->property->hide_price ? null : $t->property->harga_per, 'price_total' => $t->property->hide_price ? null : $t->property->harga_global, 'category' => $t->property->category?->full_path, 'category_id' => $t->property->category_id, 'location' => $t->property->location?->full_path, 'location_id' => $t->property->location_id, 'url' => $t->property->slug || $t->property->id ? route('properties.show', $t->property->slug ?: $t->property->id) : null] : null, 'created_by' => $t->createdBy ? ['id' => $t->createdBy->id, 'name' => $t->createdBy->name, 'role' => $t->createdBy->role] : null, 'created_at' => optional($t->created_at)->toIso8601String(), 'updated_at' => optional($t->updated_at)->toIso8601String()];
    }
    private function absoluteImage(?string $path): string
    {
        return property_image_url($path, 1200, 80);
    }
    private function locationsWithCounts(): \Illuminate\Support\Collection
    {
        $allLocations = Location::query()->select('id', 'name', 'parent_id', 'full_path')->orderBy('name')->get();
        if ($allLocations->isEmpty()) {
            return collect();
        }
        $directCounts = Property::query()->select('location_id')->selectRaw('COUNT(*) as cnt')->where('status', 'Published')->whereNotNull('location_id')->groupBy('location_id')->pluck('cnt', 'location_id');
        $childrenByParent = [];
        $byId = [];
        foreach ($allLocations as $loc) {
            $byId[$loc->id] = $loc;
            $childrenByParent[$loc->parent_id ?? 0][] = $loc->id;
        }
        $aggregate = [];
        $aggregateFor = function (int $id) use (&$aggregateFor, &$aggregate, $childrenByParent, $directCounts): int {
            if (isset($aggregate[$id])) {
                return $aggregate[$id];
            }
            $sum = (int) ($directCounts[$id] ?? 0);
            foreach ($childrenByParent[$id] ?? [] as $childId) {
                $sum += $aggregateFor($childId);
            }
            return $aggregate[$id] = $sum;
        };
        $result = collect();
        $emit = function (int $id, int $depth) use (&$emit, $byId, $childrenByParent, $aggregateFor, $result) {
            $loc = $byId[$id] ?? null;
            if (!$loc) {
                return;
            }
            $count = $aggregateFor($id);
            if ($count <= 0) {
                return;
            }
            $result->push(['id' => $loc->id, 'name' => $loc->name, 'full_path' => $loc->full_path ?? $loc->name, 'parent_id' => $loc->parent_id, 'depth' => $depth, 'count' => $count]);
            foreach ($childrenByParent[$id] ?? [] as $childId) {
                $emit($childId, $depth + 1);
            }
        };
        foreach ($childrenByParent[0] ?? [] as $rootId) {
            $emit($rootId, 0);
        }
        return $result;
    }
}
