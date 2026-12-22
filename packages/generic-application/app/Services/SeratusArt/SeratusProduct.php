<?php

namespace App\Services\SeratusArt;

/**
 * One product from public/seratus_products.json — the data source for
 * "Seratus Art" Buffer accounts (handmade wood carvings / statues), used
 * instead of a Property row.
 *
 * Shape of each JSON row:
 *   { "kode": "C103", "nama": "Ukiran Rama Sita ...", "gambar": ["https://...", ...] }
 */
final class SeratusProduct
{
    /**
     * @param  array<int, string>  $gambar  Absolute image URLs (Shopee CDN).
     */
    public function __construct(
        public readonly string $kode,
        public readonly string $nama,
        public readonly array $gambar,
    ) {}

    /**
     * @param  array<string, mixed>  $row
     */
    public static function fromArray(array $row): self
    {
        $gambar = array_values(array_filter(array_map(
            fn ($u) => trim((string) $u),
            (array) ($row['gambar'] ?? []),
        ), fn ($u) => $u !== ''));

        return new self(
            kode: trim((string) ($row['kode'] ?? '')),
            nama: trim((string) ($row['nama'] ?? '')),
            gambar: $gambar,
        );
    }

    /**
     * Stable per-product identifier used for the "once every 2 weeks" cooldown.
     * Most products have a `kode` (C103, B95, …); the handful with a blank kode
     * fall back to a short hash of the name so they can still be tracked.
     */
    public function id(): string
    {
        return $this->kode !== ''
            ? $this->kode
            : 'nama:' . substr(sha1($this->nama), 0, 16);
    }
}
