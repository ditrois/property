<?php

namespace App\PrivateRuntime\Catalogue;

use App\Contracts\MarketplaceStaffRuntime;
use App\Jobs\CreatePropertyMarketplaceIssue;
use App\Models\Property;
use App\Services\FbMarketplaceHistoricalBaselines;
use App\Services\FbMarketplaceOwnerDeletion;
use App\Services\FbMarketplaceReferenceLinks;
use App\Services\FbMarketplaceWorkflow;
final class OperationalMarketplaceStaff implements MarketplaceStaffRuntime
{
    public function profiles(): array
    {
        return app(FbMarketplaceWorkflow::class)->profiles();
    }
    public function imported(): bool
    {
        return app(FbMarketplaceWorkflow::class)->imported();
    }
    public function progress(Property $property): array
    {
        return app(FbMarketplaceWorkflow::class)->progress($property);
    }
    public function postingGuidance(): array
    {
        return [['kind' => 'photo', 'version' => FbMarketplaceWorkflow::PHOTO_POLICY_VERSION, 'text' => FbMarketplaceWorkflow::PHOTO_GUIDANCE], ['kind' => 'poster', 'version' => FbMarketplaceWorkflow::POSTER_POLICY_VERSION, 'text' => FbMarketplaceWorkflow::POSTER_GUIDANCE], ['kind' => 'image-price', 'version' => FbMarketplaceWorkflow::IMAGE_PRICE_POLICY_VERSION, 'text' => FbMarketplaceWorkflow::IMAGE_PRICE_GUIDANCE], ['kind' => 'submission', 'version' => FbMarketplaceWorkflow::SUBMISSION_POLICY_VERSION, 'text' => FbMarketplaceWorkflow::SUBMISSION_GUIDANCE], ['kind' => 'authorization', 'version' => FbMarketplaceWorkflow::AUTHORIZATION_POLICY_VERSION, 'text' => FbMarketplaceWorkflow::AUTHORIZATION_GUIDANCE], ['kind' => 'owner-deletion', 'version' => FbMarketplaceOwnerDeletion::KEY, 'text' => FbMarketplaceOwnerDeletion::GUIDANCE], ['kind' => 'reference', 'version' => null, 'text' => FbMarketplaceReferenceLinks::GUIDANCE]];
    }
    public function requestPropertyIssue(int $propertyId): void
    {
        CreatePropertyMarketplaceIssue::dispatch($propertyId);
    }
    public function updateWork(bool $includeBaselines): array
    {
        $service = app(FbMarketplaceWorkflow::class);
        $work = $service->updateWork($includeBaselines);
        return $work + ['issue_gate' => $service->updateIssueDecision($work)];
    }
    public function sourceClockGuidance(): string
    {
        return FbMarketplaceWorkflow::SOURCE_CLOCK_GUARD;
    }
    public function updateIssueGuidance(): string
    {
        return \App\Support\RuntimePolicy::text('extension.texts.T_70c37bf261e172a6dc6cac12');
    }
    public function historicalBaselineKey(): string
    {
        return FbMarketplaceHistoricalBaselines::KEY;
    }
    public function historicalBaselineConfirmation(): string
    {
        return 'Terima histori eligible apa adanya sebagai titik awal perubahan judul/harga website, sesuai keputusan owner 17 November 2026? Ini bukan verifikasi atau approval Facebook. Semua skips/holds/bukti/status lama tetap. Tidak boleh mereset baseline existing; perubahan sumber atau versi membatalkan preview.';
    }
    public function previewHistoricalBaselines(): array
    {
        return app(FbMarketplaceHistoricalBaselines::class)->preview();
    }
    public function acceptHistoricalBaselines(string $fingerprint): array
    {
        return app(FbMarketplaceHistoricalBaselines::class)->accept($fingerprint);
    }
    public function historicalBaselineReceipt(): ?array
    {
        return app(FbMarketplaceHistoricalBaselines::class)->receipt();
    }
}
