<?php

namespace App\Jobs;

use App\Models\FbMarketplaceProperty;
use App\Models\Property;
use App\Services\FbMarketplaceOwnerDeletion;
use App\Services\FbMarketplaceReferenceLinks;
use App\Services\FbMarketplaceWorkflow;
use App\Services\RecurringIssues\RecurringGitHubClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
class CreatePropertyMarketplaceIssue implements ShouldQueue
{
    use Queueable;
    public int $tries = 1;
    public int $timeout = 180;
    public function __construct(public int $propertyId)
    {
    }
    public function handle(RecurringGitHubClient $github, FbMarketplaceWorkflow $workflow): void
    {
        Cache::lock('fb-property-issue:' . $this->propertyId, 240)->block(5, function () use ($github, $workflow) {
            $property = Property::find($this->propertyId);
            $work = FbMarketplaceProperty::where('property_id', $this->propertyId)->first();
            if (!$property || $property->status !== 'Published' || !$work || $work->origin !== 'new' || $work->issue_state === 'created') {
                return;
            }
            $marker = '<!-- fb-marketplace-property-v1 property_id=' . $property->id . ' -->';
            try {
                // ALL states: an uncertain POST could have produced an already-closed issue.
                $existing = collect($github->issues(\App\Support\RuntimePolicy::text('extension.texts.T_04bbea1dc2fea7f83cf289b9'), 'all', true))->first(fn($i) => str_contains($i['body'] ?? '', $marker));
                if ($existing) {
                    $work->update(['issue_state' => 'created', 'issue_url' => \App\Support\RuntimePolicy::text('extension.texts.T_2bc91332014c1185ae5966e9') . $existing['number'], 'issue_error' => null]);
                    return;
                }
                if ($work->post_started_at !== null) {
                    $work->update(['issue_state' => 'unconfirmed', 'issue_error' => 'POST pernah dimulai; tidak ditemukan saat rekonsiliasi. Jangan membuat issue pengganti secara otomatis.']);
                    return;
                }
                // Discovery can take minutes. Re-read eligibility after HTTP,
                // but only after reconciling any earlier uncertain POST marker.
                $property = Property::find($this->propertyId);
                $work->refresh();
                if (!$property || $property->status !== 'Published' || $work->origin !== 'new' || $work->issue_state === 'created' || $work->post_started_at !== null) {
                    return;
                }
                $profiles = collect($workflow->profiles())->map(fn($p) => '| ' . $p['facebookName'] . ' | ' . $p['chromeProfile'] . ' | ' . $p['facebookSellerId'] . ' | ' . $p['whatsapp'] . ' | 3 approved/active |')->implode("\n");
                $propertyUrl = route('properties.show', $property->slug);
                $body = $marker . "\n# Posting FB Marketplace — " . $property->title . "\n\n" . "Target **3 approved/active per profil, 9 total** untuk properti [ID {$property->id}]({$propertyUrl}). Under review/rejected/unknown tidak menyelesaikan target.\n\n" . '[Sumber properti](' . $propertyUrl . ') · [Tugas Posting](' . url('/dashboard/tugas-posting-fb-marketplace') . ') · [Inventaris web](' . url('/dashboard/fb-marketplace-inventory?propertyId=' . $property->id) . ")\n\n" . "| Profil | Chrome | Exact seller ID | WhatsApp | Target awal |\n|---|---|---|---|---|\n{$profiles}\n\n" . "- Baca manual live dan semua histori/mapping/skips di web. Tidak memakai spreadsheet.\n" . '<!-- ' . FbMarketplaceWorkflow::AUTHORIZATION_POLICY_VERSION . " -->\n- " . FbMarketplaceWorkflow::AUTHORIZATION_GUIDANCE . "\n" . "- Sumber harus Published dan harga/fakta/foto autentik dicek saat tindakan. Jangan memakai judul/angka issue yang sudah stale; ambil current source. Harga disembunyikan/fakta wajib hilang → hold, jangan mengarang.\n" . "- Tidak ada batas upload harian internal per profil; jumlah submit hari ini hanya informasi, bukan kuota/target. Sebelum setiap submit cek exact account, seluruh histori/offer/reservasi/manual/nonproperti dan semua skips/holds. Maksimal 3 slot historis properti/profil tetap berlaku; hari baru, rejection atau penghapusan tidak membuka slot pengganti. Issue bukan izin melewati batas Facebook. Prioritaskan properti belum pernah diposting; jangan top-up melebihi slot historis tanpa keputusan baru.\n" . "- Offer rejected/unknown atau submission belum pasti harus diverifikasi/dipulihkan pada item yang sama; jangan repost, memanipulasi media atau membuat varian pengganti untuk melewati penolakan/duplikat Facebook. Pending terkonfirmasi tetap memakai slot, bukan approved.\n" . '<!-- ' . FbMarketplaceWorkflow::SUBMISSION_POLICY_VERSION . " -->\n- " . FbMarketplaceWorkflow::SUBMISSION_GUIDANCE . "\n" . '- ' . FbMarketplaceWorkflow::PHOTO_GUIDANCE . "\n" . '<!-- ' . FbMarketplaceWorkflow::POSTER_POLICY_VERSION . " -->\n- " . FbMarketplaceWorkflow::POSTER_GUIDANCE . "\n" . '<!-- ' . FbMarketplaceWorkflow::IMAGE_PRICE_POLICY_VERSION . " -->\n- " . FbMarketplaceWorkflow::IMAGE_PRICE_GUIDANCE . "\n" . '- ' . FbMarketplaceOwnerDeletion::GUIDANCE . "\n" . '- ' . FbMarketplaceReferenceLinks::GUIDANCE . "\n" . "- Marketplace saja; foto autentik same-property atau poster sumber sesuai pengecualian di atas, mapped WhatsApp; tanpa group/promotion. Scaling field >Rp999.999.999: /1000; teks tetap harga sebenarnya dan periode/basis verified.\n" . "- Simpan satu tindakan in flight. Timeout → periksa exact URL/checkpoint, tidak submit ulang. Catat URL/item/seller dan waktu submit asli langsung di inventaris web sebagai under_review.\n" . "- Cek approval pada exact owner dan buyer akun berbeda: tanpa notice review/rejection, aktif dan Message tersedia. Baru catat active + bukti owner/buyer + baseline judul/harga current. Jangan repost yang sudah disubmit.\n" . "- Jika source title/price berubah, selesaikan offer yang sama di Tugas Update; jangan buat listing pengganti. Old offers >3, semua skips/holds/waiver/history dipertahankan.\n" . "- Tutup hanya setelah 3 active verified di MASING-MASING profil, atau keputusan owner exact-item yang tercatat; bukan 9 percobaan/9 URL/review. Approval Facebook tidak dijamin oleh generator.\n";
                // Final source check immediately before committing POST intent.
                if (Property::find($this->propertyId)?->status !== 'Published') {
                    return;
                }
                $work->update(['issue_state' => 'creating', 'post_started_at' => now(), 'issue_error' => null]);
                $url = $github->create(\App\Support\RuntimePolicy::text('extension.texts.T_04bbea1dc2fea7f83cf289b9'), ['title' => 'Posting FB Marketplace: ' . $property->title . ' — 3/profil (9 total)', 'body' => $body, 'labels' => ['AI task', 'fb-marketplace'], 'assignees' => [\App\Support\RuntimePolicy::text('extension.texts.T_6e3d328642f2227967f78df1')]]);
                $work->update(['issue_state' => 'created', 'issue_url' => $url]);
            } catch (\Throwable $error) {
                $work->refresh()->update(['issue_state' => $work->post_started_at ? 'unconfirmed' : 'pending', 'issue_error' => 'GitHub belum terkonfirmasi; rekonsiliasi marker sebelum retry. ' . class_basename($error)]);
                // Keep the property save successful and retain the durable outbox. No blind POST retry.
                report($error);
            }
        });
    }
}
