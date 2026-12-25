<?php

namespace App\Services\SeratusArt;

use App\Models\BufferAccount;
use App\Models\BufferPost;

/**
 * Loads the Seratus Art product catalogue from the release's operating data
 * and picks one to post. Older installations can still use the legacy public file.
 *
 * Selection is random, but a single product may only be posted once every
 * two weeks PER ACCOUNT (mirrors BufferPropertySelector's per-account
 * cooldown, just product-based instead of property-based). When every product
 * is inside its cooldown window we fall back to the full catalogue so the slot
 * still posts something instead of going silent.
 */
class SeratusProductRepository
{
    /** A product won't be re-picked for an account within this many days. */
    public const COOLDOWN_DAYS = 14;

    /**
     * @param  ?string  $path  Override the JSON path (tests inject a fixture).
     *                         Defaults to the private release data, when present.
     */
    public function __construct(private ?string $path = null) {}

    private function path(): string
    {
        if ($this->path !== null) {
            return $this->path;
        }

        $private = base_path('.github/data/seratus_products.json');

        return file_exists($private) || is_link($private) ? $private : public_path('seratus_products.json');
    }

    /**
     * Every usable product (has a name and at least one image).
     *
     * @return array<int, SeratusProduct>
     */
    public function all(): array
    {
        $path = $this->path();
        if (is_link($path) || ! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $raw = json_decode((string) file_get_contents($path), true);
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(
            array_map(
                fn ($row) => is_array($row) ? SeratusProduct::fromArray($row) : null,
                $raw,
            ),
            fn (?SeratusProduct $p) => $p !== null && $p->nama !== '' && ! empty($p->gambar),
        ));
    }

    /**
     * A random product, ignoring cooldown. Used by the manual test-video flow.
     */
    public function random(): ?SeratusProduct
    {
        $all = $this->all();
        return $all === [] ? null : $all[random_int(0, count($all) - 1)];
    }

    /**
     * A random product this account hasn't posted in the last COOLDOWN_DAYS.
     */
    public function pickForAccount(BufferAccount $account): ?SeratusProduct
    {
        $all = $this->all();
        if ($all === []) {
            return null;
        }

        $blocked = array_flip(
            BufferPost::query()
                ->where('buffer_account_id', $account->id)
                ->where('status', BufferPost::STATUS_POSTED)
                ->where('posted_at', '>=', now()->subDays(self::COOLDOWN_DAYS))
                ->whereNotNull('seratus_product_kode')
                ->pluck('seratus_product_kode')
                ->all(),
        );

        $eligible = array_values(array_filter(
            $all,
            fn (SeratusProduct $p) => ! isset($blocked[$p->id()]),
        ));

        // All within the 2-week window → fall back to the whole catalogue so
        // the scheduled slot still posts rather than skipping.
        $pool = $eligible !== [] ? $eligible : $all;

        return $pool[random_int(0, count($pool) - 1)];
    }
}
