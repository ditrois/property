<?php

namespace Database\Factories;

use App\Models\Auction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Auction>
 */
class AuctionFactory extends Factory
{
    protected $model = Auction::class;

    public function definition(): array
    {
        // Normal lots remain pending admin review; publishing tests explicitly
        // opt into approvedForSocial(). Keep the default below the price ceiling.
        $limit = fake()->numberBetween(50_000_000, Auction::MAX_POSTABLE_LIMIT);

        return [
            // Hand-entered lots carry no upstream id. Kept populated by default
            // so factory rows stay distinguishable; pass null to exercise the
            // manual case.
            'external_id' => (string) fake()->unique()->uuid(),
            // Manual by default: a test that wants the sync to own a row has to
            // say so, which keeps the safe case the implicit one.
            'source' => Auction::SOURCE_MANUAL,
            'title' => 'Lot '.fake()->unique()->words(3, true),
            'category' => fake()->randomElement(['Tanah', 'Rumah', 'Ruko', 'Hotel dan Villa']),
            'province' => 'Bali',
            'kota' => fake()->randomElement(['Denpasar', 'Badung', 'Gianyar', 'Tabanan']),
            'kecamatan' => fake()->word(),
            'alamat' => fake()->address(),
            'harga_limit' => $limit,
            'nilai_jaminan' => (int) round($limit * 0.2),
            'tanggal_lelang' => fake()->dateTimeBetween('+1 day', '+30 days'),
            'batas_akhir_penawaran' => fake()->dateTimeBetween('+8 days', '+25 days'),
            'kpknl_name' => 'KPKNL Denpasar',
            'description' => fake()->paragraph(),
            'photos' => [
                'https://example.test/photo-'.fake()->uuid().'.jpg',
            ],
            'status' => Auction::STATUS_ACTIVE,
            'social_posting_enabled' => true,
        ];
    }

    /** A lot the lelang.go.id sync owns and may overwrite. */
    public function fromUpstream(): static
    {
        return $this->state(fn () => [
            'source' => Auction::SOURCE_UPSTREAM,
            'last_synced_at' => now(),
        ]);
    }

    public function ended(): static
    {
        return $this->state(fn () => [
            'status' => Auction::STATUS_ENDED,
            'tanggal_lelang' => now()->subDay(),
        ]);
    }

    /** Explicit fixture for publishing tests; production/default factory lots remain pending. */
    public function approvedForSocial(): static
    {
        return $this->afterCreating(function (Auction $auction) {
            $admin = User::factory()->admin()->create();
            $auction->forceFill(['social_review_status' => 'approved', 'social_reviewed_by' => $admin->id,
                'social_reviewed_at' => now(), 'social_review_fingerprint' => $auction->socialApprovalFingerprint(),
            ])->saveQuietly();
        });
    }
}
