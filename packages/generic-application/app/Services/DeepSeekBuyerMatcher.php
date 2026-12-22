<?php

namespace App\Services;

use App\Models\Location;
use App\Models\People;
use App\Models\Property;
use App\Models\PropertyCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class DeepSeekBuyerMatcher
{
    /**
     * @param  Collection<int, People>  $buyers
     * @return array<int, array{buyer_id:int, score:int, reason:string, suggested_follow_up:?string}>
     */
    public function match(Property $property, Collection $buyers): array
    {
        $apiKey = config('services.deepseek.api_key');

        if (blank($apiKey)) {
            throw new RuntimeException('DEEPSEEK_API_KEY is not configured.');
        }

        if ($buyers->isEmpty()) {
            return [];
        }

        $property->loadMissing(['category', 'location']);
        [$categoryNames, $locationNames] = $this->preferenceNames($buyers);

        $matches = [];
        $batchSize = max(1, (int) config('buyer_matching.batch_size', 40));

        foreach ($buyers->chunk($batchSize) as $batch) {
            $candidates = $batch
                ->map(fn (People $buyer) => $this->buyerPayload($buyer, $categoryNames, $locationNames))
                ->values()
                ->all();

            $response = $this->requestMatches($this->propertyPayload($property), $candidates);
            $validBuyerIds = $batch->pluck('id')->map(fn ($id) => (int) $id)->all();

            foreach ($response as $match) {
                $normalized = $this->normalizeMatch($match, $validBuyerIds);

                if ($normalized !== null) {
                    $matches[$normalized['buyer_id']] = $normalized;
                }
            }
        }

        return array_values($matches);
    }

    /**
     * @param  Collection<int, Property>  $properties
     * @return array<int, array{property_id:int, score:int, reason:string, suggested_follow_up:?string}>
     */
    public function matchProperties(People $buyer, Collection $properties): array
    {
        $apiKey = config('services.deepseek.api_key');

        if (blank($apiKey)) {
            throw new RuntimeException('DEEPSEEK_API_KEY is not configured.');
        }

        if ($properties->isEmpty()) {
            return [];
        }

        [$categoryNames, $locationNames] = $this->preferenceNames(new Collection([$buyer]));
        $buyerPayload = $this->buyerPayload($buyer, $categoryNames, $locationNames);
        $matches = [];
        $batchSize = max(1, (int) config('buyer_matching.property_batch_size', 30));

        foreach ($properties->chunk($batchSize) as $batch) {
            $candidates = $batch
                ->map(fn (Property $property) => $this->propertyPayload($property))
                ->values()
                ->all();

            $response = $this->requestPropertyMatches($buyerPayload, $candidates);
            $validPropertyIds = $batch->pluck('id')->map(fn ($id) => (int) $id)->all();

            foreach ($response as $match) {
                $normalized = $this->normalizePropertyMatch($match, $validPropertyIds);

                if ($normalized !== null) {
                    $matches[$normalized['property_id']] = $normalized;
                }
            }
        }

        return array_values($matches);
    }

    /**
     * @param  Collection<int, People>  $buyers
     * @return array{0:Collection<int,string>,1:Collection<int,string>}
     */
    protected function preferenceNames(Collection $buyers): array
    {
        $categoryIds = $buyers
            ->flatMap(fn (People $buyer) => $buyer->property_categories_interest ?? [])
            ->filter()
            ->unique()
            ->values();

        $locationIds = $buyers
            ->flatMap(fn (People $buyer) => $buyer->locations_interest ?? [])
            ->filter()
            ->unique()
            ->values();

        return [
            PropertyCategory::query()->whereKey($categoryIds->all())->pluck('full_path', 'id'),
            Location::query()->whereKey($locationIds->all())->pluck('full_path', 'id'),
        ];
    }

    /**
     * @param  Collection<int,string>  $categoryNames
     * @param  Collection<int,string>  $locationNames
     * @return array<string,mixed>
     */
    protected function buyerPayload(People $buyer, Collection $categoryNames, Collection $locationNames): array
    {
        return [
            'buyer_id' => $buyer->id,
            'property_categories' => collect($buyer->property_categories_interest ?? [])
                ->map(fn ($id) => $categoryNames->get((int) $id))
                ->filter()
                ->values()
                ->all(),
            'property_interest' => $this->sanitize($buyer->property_interest),
            'locations' => collect($buyer->locations_interest ?? [])
                ->map(fn ($id) => $locationNames->get((int) $id))
                ->filter()
                ->values()
                ->all(),
            'legacy_location_interest' => $this->sanitize($buyer->location_interest),
            'location_details' => $this->sanitize($buyer->location_interest_details),
            'minimum_land_area_m2' => $buyer->min_luas_tanah,
            'maximum_land_area_m2' => $buyer->max_luas_tanah,
            'minimum_budget_idr' => $buyer->min_budget,
            'maximum_budget_idr' => $buyer->max_budget,
            'other_requirements' => $this->sanitize($buyer->note),
        ];
    }

    /** @return array<string,mixed> */
    protected function propertyPayload(Property $property): array
    {
        return [
            'property_id' => $property->id,
            'title' => $this->sanitize($property->title),
            'offer_type' => $property->type,
            'category' => $property->category?->full_path,
            'location' => $property->location?->full_path,
            'sale_price_idr' => $property->harga_global,
            'price_basis' => $property->harga_per,
            'land_area_m2' => $property->luas_tanah,
            'building_area_m2' => $property->luas_bangunan,
            'bedrooms' => $property->jumlah_kamar,
            'bathrooms' => $property->jumlah_kamar_mandi,
            'road_access' => $property->akses_jalan,
            'road_width_m' => $property->lebar_jalan,
            'selling_points' => collect($property->selling_points ?? [])
                ->map(fn ($value) => $this->sanitize($value))
                ->filter()
                ->values()
                ->all(),
            'additional_benefits' => collect($property->benefit_tambahan ?? [])
                ->map(fn ($value) => $this->sanitize($value))
                ->filter()
                ->values()
                ->all(),
            'other_details' => $this->sanitize($property->detail_lainnya),
        ];
    }

    /**
     * @param  array<string,mixed>  $property
     * @param  array<int,array<string,mixed>>  $candidates
     * @return array<int,array<string,mixed>>
     */
    protected function requestMatches(array $property, array $candidates): array
    {
        $minimumScore = (int) config('buyer_matching.minimum_score', 70);
        $prompt = <<<PROMPT
Anda adalah mesin pencocokan buyer dengan listing properti untuk tim agen properti Indonesia.
Nilai kecocokan secara konservatif berdasarkan jenis properti, lokasi, budget, luas, spesifikasi, dan kebutuhan lain.
Anggap budget maksimum, luas minimum/maksimum, jenis properti, dan lokasi eksplisit sebagai batas penting.
Jangan menganggap buyer cocok hanya karena datanya kosong. Jangan mengarang buyer_id atau fakta.
Kembalikan hanya kandidat dengan skor {$minimumScore}–100 dalam JSON persis berbentuk:
{"matches":[{"buyer_id":123,"score":85,"reason":"alasan singkat dan spesifik","suggested_follow_up":"pertanyaan atau penawaran yang sebaiknya disampaikan"}]}
Jika tidak ada yang cukup cocok, kembalikan JSON {"matches":[]}.
PROMPT;

        return $this->requestJsonMatches($prompt, [
            'property' => $property,
            'buyer_candidates' => $candidates,
        ]);
    }

    /**
     * @param  array<string,mixed>  $buyer
     * @param  array<int,array<string,mixed>>  $candidates
     * @return array<int,array<string,mixed>>
     */
    protected function requestPropertyMatches(array $buyer, array $candidates): array
    {
        $minimumScore = (int) config('buyer_matching.minimum_score', 70);
        $prompt = <<<PROMPT
Anda adalah mesin pencocokan buyer dengan listing properti untuk tim agen properti Indonesia.
Nilai setiap listing secara konservatif berdasarkan jenis properti, lokasi, budget, luas, spesifikasi, dan kebutuhan buyer.
Anggap budget maksimum, luas minimum/maksimum, jenis properti, dan lokasi eksplisit sebagai batas penting.
Jangan menganggap listing cocok hanya karena data buyer atau listing kosong. Jangan mengarang property_id atau fakta.
Kembalikan hanya listing dengan skor {$minimumScore}–100 dalam JSON persis berbentuk:
{"matches":[{"property_id":123,"score":85,"reason":"alasan singkat dan spesifik","suggested_follow_up":"cara terbaik menawarkan listing ini kepada buyer"}]}
Jika tidak ada yang cukup cocok, kembalikan JSON {"matches":[]}.
PROMPT;

        return $this->requestJsonMatches($prompt, [
            'buyer' => $buyer,
            'property_candidates' => $candidates,
        ]);
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<int,array<string,mixed>>
     */
    protected function requestJsonMatches(string $systemPrompt, array $input): array
    {
        $payload = [
            'model' => config('services.deepseek.model', 'deepseek-v4-flash'),
            'messages' => [
                [
                    'role' => 'system',
                    'content' => $systemPrompt,
                ],
                [
                    'role' => 'user',
                    'content' => 'Cocokkan buyer dan listing berikut. Output wajib JSON.'."\n".json_encode(
                        $input,
                        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                    ),
                ],
            ],
            'response_format' => ['type' => 'json_object'],
            'thinking' => ['type' => 'disabled'],
            'temperature' => 0.1,
            'max_tokens' => 4000,
            'stream' => false,
        ];

        $lastError = null;

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $response = Http::withToken(config('services.deepseek.api_key'))
                ->acceptJson()
                ->timeout((int) config('services.deepseek.timeout', 120))
                ->post(rtrim(config('services.deepseek.base_url', 'https://api.deepseek.com'), '/').'/chat/completions', $payload);

            if (! $response->successful()) {
                $lastError = "DeepSeek API returned HTTP {$response->status()}.";
                Log::warning('DeepSeek buyer matching request failed', [
                    'attempt' => $attempt,
                    'status' => $response->status(),
                    'body' => Str::limit($response->body(), 500),
                ]);

                continue;
            }

            $content = $response->json('choices.0.message.content');

            if (! is_string($content) || blank($content)) {
                $lastError = 'DeepSeek returned empty content.';

                continue;
            }

            try {
                $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                $lastError = 'DeepSeek returned invalid JSON: '.$exception->getMessage();

                continue;
            }

            if (is_array($decoded) && is_array($decoded['matches'] ?? null)) {
                return $decoded['matches'];
            }

            $lastError = 'DeepSeek JSON did not contain a matches array.';
        }

        throw new RuntimeException($lastError ?? 'DeepSeek buyer matching failed.');
    }

    /**
     * @param  array<string,mixed>  $match
     * @param  array<int,int>  $validBuyerIds
     * @return array{buyer_id:int, score:int, reason:string, suggested_follow_up:?string}|null
     */
    protected function normalizeMatch(array $match, array $validBuyerIds): ?array
    {
        $buyerId = filter_var($match['buyer_id'] ?? null, FILTER_VALIDATE_INT);
        $score = filter_var($match['score'] ?? null, FILTER_VALIDATE_INT);
        $reason = trim((string) ($match['reason'] ?? ''));
        $minimumScore = (int) config('buyer_matching.minimum_score', 70);

        if ($buyerId === false || ! in_array($buyerId, $validBuyerIds, true)) {
            return null;
        }

        if ($score === false || $score < $minimumScore || $score > 100 || $reason === '') {
            return null;
        }

        $suggestedFollowUp = trim((string) ($match['suggested_follow_up'] ?? ''));

        return [
            'buyer_id' => $buyerId,
            'score' => $score,
            'reason' => Str::limit($reason, 1000),
            'suggested_follow_up' => $suggestedFollowUp !== ''
                ? Str::limit($suggestedFollowUp, 1000)
                : null,
        ];
    }

    /**
     * @param  array<string,mixed>  $match
     * @param  array<int,int>  $validPropertyIds
     * @return array{property_id:int, score:int, reason:string, suggested_follow_up:?string}|null
     */
    protected function normalizePropertyMatch(array $match, array $validPropertyIds): ?array
    {
        $propertyId = filter_var($match['property_id'] ?? null, FILTER_VALIDATE_INT);
        $score = filter_var($match['score'] ?? null, FILTER_VALIDATE_INT);
        $reason = trim((string) ($match['reason'] ?? ''));
        $minimumScore = (int) config('buyer_matching.minimum_score', 70);

        if ($propertyId === false || ! in_array($propertyId, $validPropertyIds, true)) {
            return null;
        }

        if ($score === false || $score < $minimumScore || $score > 100 || $reason === '') {
            return null;
        }

        $suggestedFollowUp = trim((string) ($match['suggested_follow_up'] ?? ''));

        return [
            'property_id' => $propertyId,
            'score' => $score,
            'reason' => Str::limit($reason, 1000),
            'suggested_follow_up' => $suggestedFollowUp !== ''
                ? Str::limit($suggestedFollowUp, 1000)
                : null,
        ];
    }

    protected function sanitize(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        $text = preg_replace('/[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}/', '[email disembunyikan]', $text) ?? $text;
        $text = preg_replace('/(?:\+?62|0)[\d\s()\-]{8,}/', '[nomor disembunyikan]', $text) ?? $text;

        return Str::limit($text, 1000);
    }
}
