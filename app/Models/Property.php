<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

final class Property extends Model
{
    use SoftDeletes;

    public const PRIORITY_HIGH = 'High Priority';

    public const PRIORITY_PAID_ENDORSE = 'Paid Endorse';

    public const PRIORITY_MEDIUM = 'Medium Priority';

    public const PRIORITY_LOW = 'Low Priority';

    protected $casts = [
        'photos' => 'array', 'photo_denah' => 'array', 'video' => 'array',
        'hadap_ke' => 'array', 'selling_points' => 'array', 'benefit_tambahan' => 'array',
        'harga_jual' => 'float', 'harga_global' => 'float', 'hide_price' => 'boolean',
        'status_updated_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(PropertyCategory::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function publicPriceData(): array
    {
        $price = $this->hide_price ? null : $this->harga_jual;
        $total = $this->hide_price ? null : $this->harga_global;

        return [
            'hide_price' => (bool) $this->hide_price,
            'price' => $price,
            'price_formatted' => $price === null ? null : format_price_idr($price),
            'price_per' => $this->hide_price ? null : $this->harga_per,
            'total_price' => $total,
            'total_price_formatted' => $total === null ? null : format_price_idr($total),
        ];
    }

    public function publicText(?string $text): string
    {
        if (! $this->hide_price) {
            return (string) $text;
        }

        return trim(preg_replace(
            '/(?:\b(?:Rp\.?|IDR)\s*\d[\d.,]*(?:\s*(?:juta|jt|miliar|milyar|ribu|rb|m))?|\b\d[\d.,]*\s*(?:juta|jt|miliar|milyar|ribu|rb)\b)(?:\s*(?:\/|per\s+)(?:are|bulan|tahun))?/iu',
            'Hubungi kami untuk harga',
            (string) $text,
        ) ?? '');
    }

    public function publicTexts(?array $texts): array
    {
        return array_map(
            fn ($text) => $this->publicText(is_array($text) ? (string) ($text['value'] ?? '') : (string) $text),
            $texts ?? [],
        );
    }

    public function coverImagePath(): ?string
    {
        $photos = $this->imagePaths('photos');
        $primary = trim((string) $this->primary_image);

        return $primary !== '' && in_array($primary, [...$photos, ...$this->imagePaths('photo_denah')], true)
            ? $primary : ($photos[0] ?? null);
    }

    public function galleryImagePaths(): array
    {
        $photos = $this->imagePaths('photos');
        $cover = $this->coverImagePath();

        return $cover === null ? $photos : array_values(array_unique([$cover, ...$photos]));
    }

    private function imagePaths(string $attribute): array
    {
        return array_values(array_filter(array_map(
            fn ($item) => is_string($item) ? trim($item) : '',
            (array) $this->{$attribute},
        ), fn (string $item) => $item !== ''));
    }
}
