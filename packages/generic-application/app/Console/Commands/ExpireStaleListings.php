<?php

namespace App\Console\Commands;

use App\Models\Property;
use App\Models\User;
use App\Services\GitHubIssueAssignee;
use App\Services\GitHubIssueCreator;
use App\Services\PropertyReminderCompletion;
use App\Services\StatusUpdateQueue;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

   
                                                                           
                                                                         
                     
                                                                            
                                                                              
   
class ExpireStaleListings extends Command
{
    protected $signature = 'property:expire-stale-listings
                            {--retention-days=30 : Full days overdue after the priority deadline before filing a reminder}
                            {--dry-run : Report reminders and expirations without changing data or GitHub}';

    protected $description = 'Remind after 30 days overdue; expire only after more than 14 further days without status confirmation.';

    public function handle(GitHubIssueCreator $github): int
    {
        if (! ctype_digit((string) $this->option('retention-days')) || (int) $this->option('retention-days') < 1) {
            $this->error('--retention-days must be a positive integer.');

            return self::FAILURE;
        }

        $lock = Cache::lock('property:expire-stale-listings', 3600);
        if (! $lock->get()) {
            $this->warn('A property status reminder run is already in progress.');

            return self::SUCCESS;
        }
        try {
            return $this->runListings($github);
        } finally {
            $lock->release();
        }
    }

    private function runListings(GitHubIssueCreator $github): int
    {
        $stale = StatusUpdateQueue::query((int) $this->option('retention-days'))->with('lister')->get();
        $notices = DB::table('property_status_expiry_notices')->whereIn('property_id', $stale->modelKeys())->get()->keyBy('property_id');
        $needsNotice = $stale->filter(fn (Property $property) => ! $this->matchesNotice($property, $notices->get($property->id)));
        $due = $stale->filter(fn (Property $property) => $this->matchesNotice($property, $notices->get($property->id))
            && Carbon::parse($notices[$property->id]->warned_at)->lt(now()->subDays(GitHubIssueCreator::PROPERTY_STATUS_GRACE_DAYS)));

        if ($this->option('dry-run')) {
            $this->info("[dry-run] would remind {$needsNotice->count()} listings and expire {$due->count()} listings.");

            return self::SUCCESS;
        }

        $issuesFiled = 0;
        if ($needsNotice->isNotEmpty()) {
            $lookup = $github->findPropertyStatusReminders($needsNotice->map($this->marker(...))->all());
            if (! $lookup['ok']) {
                $this->warn('Reminder lookup unavailable; no new reminders or expiry timers started.');
            } else {
                                                                                   
                                                                                  
                $recovered = $needsNotice->groupBy(fn (Property $property) => $lookup['issues'][$this->marker($property)]['url'] ?? '');
                foreach ($recovered as $url => $properties) {
                    if ($url === '') {
                        continue;
                    }
                    $warnedAt = $github->finalizePropertyStatusReminder($url);
                    if ($warnedAt !== null) {
                        foreach ($properties as $property) {
                            $this->recordNotice($property, $url, $warnedAt);
                        }
                    } else {
                        $this->warn('Reminder deadline unavailable; no expiry timer started for '.$url);
                    }
                }
                $unfiled = $needsNotice->filter(fn (Property $property) => ! isset($lookup['issues'][$this->marker($property)]));
                foreach ($unfiled->groupBy(fn (Property $property) => $property->property_lister_id ?? 0) as $properties) {
                    $lister = $properties->first()->lister;
                    $username = GitHubIssueAssignee::resolve($lister?->github_username);
                    try {
                        $url = $github->create(
                            title: $this->issueTitle($lister, $properties),
                            body: $this->issueBody($lister, $properties),
                            labels: ['property-status-reminder'],
                            assignees: $username ? [$username] : [],
                        );
                    } catch (\Throwable $exception) {
                        report($exception);
                        $url = null;
                    }
                    if ($url !== null) {
                        $issuesFiled++;
                        $warnedAt = $github->finalizePropertyStatusReminder($url);
                        if ($warnedAt !== null) {
                                                                                                                         
                            app(PropertyReminderCompletion::class)->register($url, $properties->map(fn (Property $property) => [
                                'property_id' => $property->id,
                                'status_basis_at' => $this->basis($property)->toDateTimeString(),
                                'marker' => $this->marker($property),
                            ])->values()->all(), $warnedAt);
                            foreach ($properties as $property) {
                                $this->recordNotice($property, $url, $warnedAt);
                            }
                        } else {
                            $this->warn('Reminder deadline unavailable; no expiry timer started for '.$url);
                        }
                    }
                }
            }
        }

        $expired = 0;
        foreach ($stale as $property) {
            $expired += DB::transaction(function () use ($property): int {
                $current = Property::query()->lockForUpdate()->find($property->id);
                $notice = DB::table('property_status_expiry_notices')->where('property_id', $property->id)->first();
                if (! $current || $current->status !== 'Published' || ! $this->matchesNotice($current, $notice)
                    || ! Carbon::parse($notice->warned_at)->lt(now()->subDays(GitHubIssueCreator::PROPERTY_STATUS_GRACE_DAYS))) {
                    return 0;
                }
                $current->update(['status' => 'Expired', 'status_updated_at' => now()]);

                return 1;
            });
        }
        $this->info("Filed {$issuesFiled} reminder issues; expired {$expired} listings after the 14-day grace period.");

        return self::SUCCESS;
    }

    private function basis(Property $property): Carbon
    {
        return $property->status_updated_at ?? $property->created_at;
    }

    private function matchesNotice(Property $property, ?object $notice): bool
    {
        return $notice && $notice->issue_url !== ''
            && $this->basis($property)->eq(Carbon::parse($notice->status_basis_at))
            && Carbon::parse($notice->warned_at)->gte($this->reminderAt($property))
            && Carbon::parse($notice->warned_at)->lte(now());
    }

    private function reminderAt(Property $property): Carbon
    {
        return $this->basis($property)->copy()->addDays(
            StatusUpdateQueue::thresholdDays($property->priority) + (int) $this->option('retention-days')
        );
    }

    private function marker(Property $property): string
    {
                                                                           
                                                                               
        $identity = 'overdue-v1|'.$this->basis($property)->toDateTimeString().'|'.$this->reminderAt($property)->toDateTimeString();

        return '<!-- property-status-reminder:'.$property->id.':'.hash('sha256', $identity).' -->';
    }

    private function recordNotice(Property $snapshot, string $url, Carbon $warnedAt): void
    {
        $warnedAt = $warnedAt->copy()->timezone(config('app.timezone'));
        DB::transaction(function () use ($snapshot, $url, $warnedAt): void {
            $current = Property::query()->lockForUpdate()->find($snapshot->id);
                                                                                
            if (! $current || $current->status !== 'Published' || ! $this->basis($current)->eq($this->basis($snapshot))
                || ! $this->reminderAt($current)->eq($this->reminderAt($snapshot))
                || $warnedAt->lt($this->reminderAt($current)) || $warnedAt->gt(now())) {
                return;
            }
            DB::table('property_status_expiry_notices')->updateOrInsert(['property_id' => $current->id], [
                'status_basis_at' => $this->basis($current), 'warned_at' => $warnedAt, 'issue_url' => $url,
            ]);
        });
    }

                                                      
    private function issueTitle(?User $lister, Collection $properties): string
    {
        $username = GitHubIssueAssignee::resolve($lister?->github_username);
        $who = $username ? '@'.$username : ($lister?->name ?? 'tanpa lister');
        $days = (int) $this->option('retention-days');

        return sprintf('Konfirmasi status properti (%d hari terlambat) — %s — %d properti — %s',
            $days, $who, $properties->count(), now()->timezone('Asia/Makassar')->format('Y-m-d'));
    }

                                                      
    private function issueBody(?User $lister, Collection $properties): string
    {
        $username = GitHubIssueAssignee::resolve($lister?->github_username);
        $mention = $username ? '@'.$username : ($lister?->name ?? 'Tim');
        $days = (int) $this->option('retention-days');
        $lines = $properties->map(function (Property $property) {
            $url = route('filament.dashboard.resources.properties.view', ['record' => $property]);

            $threshold = StatusUpdateQueue::thresholdDays($property->priority);
            $lateSince = $this->basis($property)->copy()->addDays($threshold)->timezone('Asia/Makassar')->format('d-m-Y H:i');

            return "- [{$property->title}]({$url}) — batas normal {$threshold} hari; mulai Terlambat {$lateSince} WITA.\n".$this->marker($property);
        })->implode("\n");

        $confirmationUrl = \App\Support\RuntimePolicy::text('texts.setting_0302');

        return <<<BODY
        Halo {$mention},

        Properti berikut sudah **Terlambat minimal {$days} hari** setelah melewati batas pembaruan sesuai prioritas. Hitungan ini dimulai dari awal status **Terlambat**, bukan dari konfirmasi terakhir. Batas normal: High/Paid Endorse 7 hari, Medium 14 hari, Low 30 hari (prioritas lain 7 hari). Status properti tetap **Published** dan masih tampil di situs publik; issue ini belum membuat properti menjadi Expired.

        {$lines}

        Konfirmasi status melalui {$confirmationUrl} dalam **14 hari sejak issue ini dibuat**. Jika masih dijual, unggah bukti terbaru dan konfirmasi ketersediaannya. Jika sudah tidak dijual, perbarui statusnya sesuai kondisi sebenarnya.

        Properti hanya otomatis menjadi **Expired setelah lebih dari 14 hari sejak pengingat yang memenuhi aturan ini dibuat tanpa konfirmasi status**. Konfirmasi di dashboard membatalkan hitung mundur ini: batas normal sesuai prioritas dimulai ulang, lalu tunggu tambahan {$days} hari Terlambat sebelum pengingat berikutnya. Issue otomatis ditutup setelah semua properti di dalamnya dikonfirmasi melalui dashboard. Komentar GitHub, menutup issue, atau mengedit deskripsi/harga saja tidak mengonfirmasi status properti.

        _Issue dibuat otomatis oleh command `property:expire-stale-listings`._
        BODY;
    }
}
