<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->refreshCompletionFlags(requireRoadWidth: false);
    }

    public function down(): void
    {
        $this->refreshCompletionFlags(requireRoadWidth: true);
    }

    private function refreshCompletionFlags(bool $requireRoadWidth): void
    {
        DB::table('auctions')
            ->select([
                'id',
                'titik_koordinat',
                'link_gmaps',
                'zona',
                'lebar_jalan',
                'akses_jalan',
                'hadap_ke',
                'photo_bidang',
                'detail_tidak_tersedia',
            ])
            ->orderBy('id')
            ->chunkById(500, function ($lots) use ($requireRoadWidth): void {
                $complete = [];
                $incomplete = [];

                foreach ($lots as $lot) {
                    $unavailable = $this->decodeArray($lot->detail_tidak_tersedia);
                    $photos = $this->decodeArray($lot->photo_bidang);

                    $missing = [];

                    if (! in_array('maps', $unavailable, true)
                        && ! $this->filled($lot->titik_koordinat)
                        && ! $this->filled($lot->link_gmaps)) {
                        $missing[] = 'maps';
                    }

                    foreach (['zona', 'akses_jalan', 'hadap_ke'] as $field) {
                        if (! in_array($field, $unavailable, true) && ! $this->filled($lot->{$field})) {
                            $missing[] = $field;
                        }
                    }

                    if ($requireRoadWidth
                        && ! in_array('lebar_jalan', $unavailable, true)
                        && ! $this->filled($lot->lebar_jalan)) {
                        $missing[] = 'lebar_jalan';
                    }

                    if (! in_array('photo_bidang', $unavailable, true) && $photos === []) {
                        $missing[] = 'photo_bidang';
                    }

                    if ($missing === []) {
                        $complete[] = $lot->id;
                    } else {
                        $incomplete[] = $lot->id;
                    }
                }

                if ($complete !== []) {
                    DB::table('auctions')->whereIn('id', $complete)->update(['detail_incomplete' => false]);
                }

                if ($incomplete !== []) {
                    DB::table('auctions')->whereIn('id', $incomplete)->update(['detail_incomplete' => true]);
                }
            });
    }

    /** @return array<int, string> */
    private function decodeArray(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_map('strval', $value));
        }

        if (! is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
    }

    private function filled(mixed $value): bool
    {
        return $value !== null && (! is_string($value) || trim($value) !== '');
    }
};
