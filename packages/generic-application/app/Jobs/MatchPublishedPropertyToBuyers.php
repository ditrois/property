<?php

namespace App\Jobs;

use App\Models\BuyerPropertyMatch;
use App\Models\People;
use App\Models\Property;
use App\Services\DeepSeekBuyerMatcher;
use App\Services\GitHubIssueAssignee;
use App\Services\GitHubIssueCreator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class MatchPublishedPropertyToBuyers implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public int $uniqueFor = 3600;

    public function __construct(public int $propertyId) {}

    public function uniqueId(): string
    {
        return (string) $this->propertyId;
    }

    /** @return array<int,int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(DeepSeekBuyerMatcher $matcher, GitHubIssueCreator $github): void
    {
        $property = Property::query()
            ->with(['category', 'location'])
            ->find($this->propertyId);

        if (! $property || $property->status !== 'Published') {
            return;
        }

        if ($property->buyer_matching_analyzed_at === null) {
            $this->analyze($property, $matcher);
            $property->refresh();
        }

        $this->createPendingIssues($property, $github);
    }

    protected function analyze(Property $property, DeepSeekBuyerMatcher $matcher): void
    {
        $buyers = People::query()
            ->where('category', 'Buyer')
            ->searchingForProperty()
            ->whereNotNull('created_by')
            ->with('creator')
            ->orderBy('id')
            ->get();

        $unassigned = $buyers->filter(fn (People $buyer) => blank($buyer->creator?->github_username));

        if ($unassigned->isNotEmpty()) {
            Log::warning('Buyer matching skipped buyers whose owner has no GitHub username', [
                'property_id' => $property->id,
                'buyer_ids' => $unassigned->modelKeys(),
            ]);
        }

        $eligibleBuyers = $buyers
            ->reject(fn (People $buyer) => blank($buyer->creator?->github_username))
            ->values();

        $results = $eligibleBuyers->isEmpty()
            ? []
            : $matcher->match($property, $eligibleBuyers);

        DB::transaction(function () use ($property, $eligibleBuyers, $results): void {
            foreach ($results as $result) {
                /** @var People|null $buyer */
                $buyer = $eligibleBuyers->firstWhere('id', $result['buyer_id']);

                if (! $buyer || ! $buyer->creator) {
                    continue;
                }

                BuyerPropertyMatch::query()->updateOrCreate(
                    [
                        'property_id' => $property->id,
                        'people_id' => $buyer->id,
                    ],
                    [
                        'assigned_user_id' => $buyer->creator->id,
                        'score' => $result['score'],
                        'reason' => $result['reason'],
                        'suggested_follow_up' => $result['suggested_follow_up'],
                    ],
                );
            }

            $property->forceFill(['buyer_matching_analyzed_at' => now()])->saveQuietly();
        });
    }

    protected function createPendingIssues(Property $property, GitHubIssueCreator $github): void
    {
        $pendingMatches = BuyerPropertyMatch::query()
            ->where('property_id', $property->id)
            ->whereNull('github_issue_url')
            ->whereHas('buyer', fn ($query) => $query->searchingForProperty())
            ->with(['buyer', 'assignedUser'])
            ->orderByDesc('score')
            ->get();

        foreach ($pendingMatches->groupBy('assigned_user_id') as $matches) {
            /** @var BuyerPropertyMatch $first */
            $first = $matches->first();
            $githubUsername = $first->assignedUser?->github_username;

            if (blank($githubUsername)) {
                Log::warning('Buyer match issue could not be assigned because GitHub username is missing', [
                    'property_id' => $property->id,
                    'user_id' => $first->assigned_user_id,
                ]);

                continue;
            }

            $githubUsername = GitHubIssueAssignee::resolve($githubUsername);

            $label = config('buyer_matching.github_label');
            $issueUrl = $github->create(
                title: Str::limit("Follow up buyer cocok: {$property->title}", 240, ''),
                body: $this->issueBody($property, $matches),
                labels: filled($label) ? [$label] : [],
                assignees: [$githubUsername],
            );

            if ($issueUrl === null) {
                throw new RuntimeException("Failed to create buyer matching issue for {$githubUsername}.");
            }

            BuyerPropertyMatch::query()
                ->whereKey($matches->modelKeys())
                ->update(['github_issue_url' => $issueUrl]);
        }
    }

    /**
     * @param  Collection<int,BuyerPropertyMatch>  $matches
     */
    protected function issueBody(Property $property, Collection $matches): string
    {
        $publicUrl = route('properties.show', $property);
        $dashboardUrl = url('/dashboard/properties/'.$property->getRouteKey());
        $category = $property->category?->full_path ?? 'Belum diisi';
        $location = $property->location?->full_path ?? 'Belum diisi';
        $price = $property->harga_global !== null
            ? 'Rp '.number_format($property->harga_global, 0, ',', '.')
            : 'Belum diisi';

        $lines = [
            '## Properti baru yang perlu ditawarkan',
            '',
            "- **Properti:** [{$property->title}]({$publicUrl})",
            "- **Dashboard:** [Buka data properti]({$dashboardUrl})",
            "- **Tipe/kategori:** {$property->type} · {$category}",
            "- **Lokasi:** {$location}",
            "- **Harga:** {$price}",
            '',
            'DeepSeek menemukan buyer berikut sebagai kandidat yang mungkin tertarik. Periksa kembali data buyer dan properti sebelum menghubungi mereka.',
            '',
            '## Buyer yang perlu di-follow up',
            '',
        ];

        foreach ($matches->values() as $index => $match) {
            $buyer = $match->buyer;

            if (! $buyer) {
                continue;
            }

            $number = $index + 1;
            $buyerUrl = url("/dashboard/people/{$buyer->id}");
            $lines[] = "### {$number}. [{$buyer->name}]({$buyerUrl}) — {$match->score}/100";
            $lines[] = '';
            $lines[] = "- **Alasan cocok:** {$match->reason}";

            if (filled($match->suggested_follow_up)) {
                $lines[] = "- **Saran follow-up:** {$match->suggested_follow_up}";
            }

            $lines[] = "- [ ] Buyer [ID {$buyer->id}]({$buyerUrl}) sudah dihubungi dan hasil follow-up dicatat di dashboard";
            $lines[] = '';
        }

        $lines[] = '## Selesai jika';
        $lines[] = '';
        $lines[] = '- [ ] Data setiap buyer dan properti sudah diperiksa manual';
        $lines[] = '- [ ] Semua buyer dalam daftar sudah dihubungi';
        $lines[] = '- [ ] Hasil follow-up sudah dicatat di dashboard';
        $lines[] = '';
        $lines[] = 'Jangan menyalin nomor WhatsApp atau isi chat pribadi ke GitHub. Tutup issue setelah semua buyer di atas selesai di-follow up.';
        $lines[] = '';
        $lines[] = '<sub>Rekomendasi dibuat otomatis oleh DeepSeek saat properti dipublish. Hasil AI adalah bantuan awal dan wajib diverifikasi manusia.</sub>';

        return implode("\n", $lines);
    }
}
