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

class MatchNewBuyerToProperties implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public int $uniqueFor = 3600;

    public function __construct(public int $buyerId) {}

    public function uniqueId(): string
    {
        return (string) $this->buyerId;
    }

    /** @return array<int,int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(DeepSeekBuyerMatcher $matcher, GitHubIssueCreator $github): void
    {
        $buyer = People::query()
            ->with('creator')
            ->find($this->buyerId);

        if (
            ! $buyer
            || $buyer->category !== 'Buyer'
            || ! $buyer->isSearchingForProperty()
            || filled($buyer->property_search_issue_url)
        ) {
            return;
        }

        $githubUsername = $buyer->creator?->github_username;

        if (blank($githubUsername)) {
            Log::warning('New buyer property search skipped because creator has no GitHub username', [
                'buyer_id' => $buyer->id,
                'created_by' => $buyer->created_by,
            ]);

            return;
        }

        $githubUsername = GitHubIssueAssignee::resolve($githubUsername);

        if ($buyer->property_search_analyzed_at === null) {
            $this->analyze($buyer, $matcher);
            $buyer->refresh()->load('creator');
        }

        $matches = BuyerPropertyMatch::query()
            ->where('people_id', $buyer->id)
            ->with(['property.category', 'property.location'])
            ->orderByDesc('score')
            ->get();

        $label = config('buyer_matching.github_label');
        $issueUrl = $github->create(
            title: Str::limit("Cari dan tawarkan pilihan properti untuk buyer #{$buyer->id}", 240, ''),
            body: $this->issueBody($buyer, $matches, $githubUsername),
            labels: filled($label) ? [$label] : [],
            assignees: [$githubUsername],
        );

        if ($issueUrl === null) {
            throw new RuntimeException("Failed to create new buyer property search issue for {$githubUsername}.");
        }

        DB::transaction(function () use ($buyer, $matches, $issueUrl): void {
            $buyer->forceFill(['property_search_issue_url' => $issueUrl])->saveQuietly();

            BuyerPropertyMatch::query()
                ->whereKey($matches->modelKeys())
                ->whereNull('github_issue_url')
                ->update(['github_issue_url' => $issueUrl]);
        });
    }

    protected function analyze(People $buyer, DeepSeekBuyerMatcher $matcher): void
    {
        $properties = Property::query()
            ->where('status', 'Published')
            ->with(['category', 'location'])
            ->orderBy('id')
            ->get();

        $results = $properties->isEmpty()
            ? []
            : $matcher->matchProperties($buyer, $properties);

        DB::transaction(function () use ($buyer, $properties, $results): void {
            foreach ($results as $result) {
                /** @var Property|null $property */
                $property = $properties->firstWhere('id', $result['property_id']);

                if (! $property || ! $buyer->creator) {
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

            $buyer->forceFill(['property_search_analyzed_at' => now()])->saveQuietly();
        });
    }

    /**
     * @param  Collection<int,BuyerPropertyMatch>  $matches
     */
    protected function issueBody(
        People $buyer,
        Collection $matches,
        string $githubUsername,
    ): string {
        $buyerUrl = url("/dashboard/people/{$buyer->id}");
        $lines = [
            '## Buyer baru yang harus dilayani',
            '',
            "- **Buyer:** [Buka buyer #{$buyer->id} di dashboard]({$buyerUrl})",
            "- **Penanggung jawab:** @{$githubUsername}",
            '',
            'Periksa seluruh kebutuhan, lokasi, budget, luas, spesifikasi, tujuan pembelian, dan target waktu buyer di dashboard sebelum mencari atau menawarkan properti.',
            '',
            'Jangan menyalin nama, nomor WhatsApp, isi chat, atau data pribadi buyer ke GitHub maupun posting publik.',
            '',
            '## Rekomendasi listing Ditrois yang sudah Published',
            '',
        ];

        if ($matches->isEmpty()) {
            $lines[] = 'DeepSeek belum menemukan listing internal yang cukup cocok. Tetap lakukan pencarian luas dari sumber eksternal sesuai tugas di bawah.';
            $lines[] = '';
        }

        foreach ($matches->values() as $index => $match) {
            $property = $match->property;

            if (! $property || $property->status !== 'Published') {
                continue;
            }

            $number = $index + 1;
            $publicUrl = route('properties.show', $property);
            $dashboardUrl = url('/dashboard/properties/'.$property->getRouteKey());
            $category = $property->category?->full_path ?? 'Belum diisi';
            $location = $property->location?->full_path ?? 'Belum diisi';
            $price = $property->harga_global !== null
                ? 'Rp '.number_format($property->harga_global, 0, ',', '.')
                : 'Belum diisi';

            $lines[] = "### {$number}. [{$property->title}]({$publicUrl}) — {$match->score}/100";
            $lines[] = '';
            $lines[] = "- **Dashboard:** [Periksa listing]({$dashboardUrl})";
            $lines[] = "- **Kategori:** {$category}";
            $lines[] = "- **Lokasi:** {$location}";
            $lines[] = "- **Harga:** {$price}";
            $lines[] = "- **Alasan cocok:** {$match->reason}";

            if (filled($match->suggested_follow_up)) {
                $lines[] = "- **Saran penawaran:** {$match->suggested_follow_up}";
            }

            $lines[] = '- [ ] Status, harga, dan ketersediaan properti sudah diverifikasi';
            $lines[] = '- [ ] Properti sudah ditawarkan kepada buyer dan responsnya dicatat di dashboard';
            $lines[] = '';
        }

        $lines = array_merge($lines, [
            '## Cari pilihan tambahan sebanyak mungkin',
            '',
            'Jangan berhenti pada rekomendasi internal. Cari aktif properti lain yang memenuhi kebutuhan buyer melalui:',
            '',
            '- Facebook Marketplace dan Facebook Group jual-beli properti yang relevan dengan area buyer.',
            '- Buat posting pencarian di Facebook Group dengan format: **“Dicari untuk dibeli: [jenis properti], area [lokasi], budget [rentang], kebutuhan [ringkas]. Pemilik langsung atau agen yang bersedia kerja sama silakan hubungi.”** Jangan cantumkan identitas buyer.',
            '- TikTok, termasuk akun agen, pemilik, dan konten listing di area terkait.',
            '- Rumah123 dan portal properti lain seperti OLX, Lamudi, Pinhome, atau portal lokal yang relevan.',
            '- Instagram, WhatsApp network, komunitas lokal, Google, papan iklan di lokasi, serta jaringan owner, broker, developer, dan agen lain.',
            '- Database Ditrois, termasuk listing draft atau data lama yang dapat diverifikasi dan diaktifkan kembali.',
            '',
            'Cari dari berbagai kata kunci, kategori, area sekitar, dan rentang harga yang masih masuk akal. Kumpulkan pilihan sebanyak mungkin tanpa mengorbankan kecocokan dan validitas data.',
            '',
            '## Kerja sama dan komisi wajib disepakati lebih dahulu',
            '',
            '- Prioritaskan owner langsung agar Ditrois memperoleh komisi penuh.',
            '- Jika harus bekerja sama, usahakan maksimal bagi dua.',
            '- Batas paling banyak adalah **bagi tiga bendera**; bagian Ditrois wajib minimal **1/3 atau 33,33% dari total komisi**.',
            '- Jangan lanjut memasukkan atau memasarkan listing jika skema kerja sama, pihak yang berwenang, dan bagian komisi Ditrois belum jelas serta disetujui.',
            '- Catat sumber listing dan kesepakatan kerja sama pada data internal. Jangan menaruh detail sensitif atau nomor pribadi di GitHub.',
            '',
            '## Untuk setiap properti yang ditemukan',
            '',
            '1. Hubungi owner atau pemegang listing dan pastikan properti masih tersedia.',
            '2. Verifikasi harga, lokasi, legalitas, luas, akses, spesifikasi, foto/video, dan informasi penting lainnya.',
            '3. Sepakati kerja sama serta pembagian komisi sesuai batas di atas sebelum memasarkan.',
            '4. Masukkan data selengkap mungkin ke dashboard Property, tetapkan property lister yang benar, lengkapi media dan detail, lalu lanjutkan sampai status **Published**.',
            '5. Setelah Published, tawarkan properti kepada buyer, kirim link listing, jelaskan kecocokannya, dan ajak survei bila buyer tertarik.',
            '6. Catat respons buyer, hasil follow-up, jadwal survei, penolakan, dan perubahan kebutuhan di dashboard.',
            '',
            '## Checklist selesai',
            '',
            '- [ ] Data dan kebutuhan buyer sudah diperiksa serta dilengkapi',
            '- [ ] Semua rekomendasi internal yang masih relevan sudah ditawarkan',
            '- [ ] Facebook Marketplace dan Facebook Group relevan sudah dicari',
            '- [ ] Posting “Dicari untuk dibeli” sudah dibuat di Facebook Group relevan',
            '- [ ] TikTok, Rumah123, portal properti lain, media sosial, dan jaringan agen/owner sudah dicari',
            '- [ ] Kerja sama dan komisi seluruh listing eksternal sudah disepakati, maksimal bagi tiga',
            '- [ ] Semua pilihan valid yang ditemukan sudah dimasukkan lengkap dan dipublish di website',
            '- [ ] Semua pilihan yang cocok sudah ditawarkan kepada buyer',
            '- [ ] Respons dan tindak lanjut buyer sudah dicatat di dashboard',
            '',
            'Tutup issue hanya setelah pencarian luas selesai, seluruh pilihan valid sudah dipublish, dan semua properti yang cocok sudah ditawarkan kepada buyer.',
            '',
            '<sub>Rekomendasi internal dibuat otomatis oleh DeepSeek dan wajib diverifikasi manusia. Issue dibuat otomatis saat buyer baru ditambahkan melalui dashboard.</sub>',
        ]);

        return implode("\n", $lines);
    }
}
