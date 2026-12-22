<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LokerGianyarListing;
use App\Services\LokerImageDownloader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LokerGianyarController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'active' => ['sometimes', 'boolean'],
        ]);
        $query = LokerGianyarListing::query()->latest('id');
        if ($request->boolean('active')) {
            $query->postable()->mediaAvailable();
        }

        return response()->json($query->paginate($input['per_page'] ?? 20));
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(['data' => LokerGianyarListing::findOrFail($id)]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => LokerGianyarListing::create($this->validated($request))], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $input = $this->validated($request);
        $lokerGianyarListing = DB::transaction(function () use ($id, $input) {
            $listing = LokerGianyarListing::query()->lockForUpdate()->findOrFail($id);
            $listing->update($input);
            if (array_key_exists('images', $input)) {
                DB::table('loker_media_cooldowns')->where('listing_id', $listing->id)->delete();
            }

            return $listing;
        });

        return response()->json(['data' => $lokerGianyarListing->fresh()]);
    }

    public function destroy(string $id): JsonResponse
    {
        // Record deletion is explicit. Never delete the externally hosted images.
        LokerGianyarListing::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request): array
    {
        $required = $request->isMethod('patch') ? 'sometimes' : 'required';

        return $request->validate([
            'id' => ['prohibited'],
            'created_at' => ['prohibited'],
            'updated_at' => ['prohibited'],
            'images' => [$required, 'array', 'list', 'min:1', 'max:10'],
            'images.*' => ['bail', 'required', 'string', 'url:https', 'max:2048', 'distinct', function ($attribute, $value, $fail) {
                try {
                    LokerImageDownloader::host($value);
                } catch (\Throwable $exception) {
                    $fail('Images must use public HTTPS URLs without credentials.');
                }
            }],
            'details' => [$required, 'string', 'min:1', 'max:10000'],
        ]);
    }
}
