<?php

use App\Console\Commands\AuditPropertyDecimalSlugs;
use App\Console\Commands\BufferAutoPost;
use App\Console\Commands\BufferCleanupOldVideos;
use App\Console\Commands\BufferGenerateSlots;
use App\Console\Commands\BufferPostOtherProducts;
use App\Console\Commands\BufferPropertyPoolStatus;
use App\Console\Commands\CheckIssueCompletionReports;
use App\Console\Commands\CheckpointIssueEstimate;
use App\Console\Commands\CheckSqliteReadiness;
use App\Console\Commands\CleanupAuctionSocialPosts;
use App\Console\Commands\CloseConfirmedPropertyReminders;
use App\Console\Commands\CreateAuctionLotCompletionIssue;
use App\Console\Commands\EnforceAuctionSocialApproval;
use App\Console\Commands\ExpirePassedAuctions;
use App\Console\Commands\ExpireStaleListings;
use App\Console\Commands\FetchAndPushLelangCommand;
use App\Console\Commands\FixAuctionParcelAreas;
use App\Console\Commands\ImportFbMarketplaceInventory;
use App\Console\Commands\ImportRumah123Areas;
use App\Console\Commands\MaintainOrganizationIssues;
use App\Console\Commands\MapLocationRumah123Codes;
use App\Console\Commands\MediaMigrationControl;
use App\Console\Commands\MigrateMedia;
use App\Console\Commands\MirrorLelangPhotos;
use App\Console\Commands\PlanMarketplaceTitleUpdates;
use App\Console\Commands\PropertyCleanupOldMedia;
use App\Console\Commands\ReadyVideoTick;
use App\Console\Commands\ReconcileIssueEstimate;
use App\Console\Commands\RecoverIssueEstimateWorker;
use App\Console\Commands\RecoverIssueIntakeWorker;
use App\Console\Commands\ResetUnconfirmedRecurringIssue;
use App\Console\Commands\RollbackMedia;
use App\Console\Commands\Rumah123CleanupExports;
use App\Console\Commands\RumahpostSyncDaily;
use App\Console\Commands\RunRecurringIssues;
use App\Console\Commands\SyncAuctionsFromLelangGoId;

                                                                             
return [
    AuditPropertyDecimalSlugs::class,
    BufferAutoPost::class,
    BufferCleanupOldVideos::class,
    BufferGenerateSlots::class,
    BufferPostOtherProducts::class,
    BufferPropertyPoolStatus::class,
    CheckIssueCompletionReports::class,
    CheckSqliteReadiness::class,
    CheckpointIssueEstimate::class,
    CleanupAuctionSocialPosts::class,
    CloseConfirmedPropertyReminders::class,
    CreateAuctionLotCompletionIssue::class,
    EnforceAuctionSocialApproval::class,
    ExpirePassedAuctions::class,
    ExpireStaleListings::class,
    FetchAndPushLelangCommand::class,
    FixAuctionParcelAreas::class,
    ImportFbMarketplaceInventory::class,
    ImportRumah123Areas::class,
    MaintainOrganizationIssues::class,
    MapLocationRumah123Codes::class,
    MediaMigrationControl::class,
    MigrateMedia::class,
    MirrorLelangPhotos::class,
    PlanMarketplaceTitleUpdates::class,
    PropertyCleanupOldMedia::class,
    ReadyVideoTick::class,
    ReconcileIssueEstimate::class,
    RecoverIssueEstimateWorker::class,
    RecoverIssueIntakeWorker::class,
    ResetUnconfirmedRecurringIssue::class,
    RollbackMedia::class,
    Rumah123CleanupExports::class,
    RumahpostSyncDaily::class,
    RunRecurringIssues::class,
    SyncAuctionsFromLelangGoId::class,
];
