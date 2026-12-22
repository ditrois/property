<?php

namespace App\Services\RecurringIssues;

use App\Models\Auction;
use App\Models\BufferAccount;
use App\Services\BuyerShareLocationBacklog;
use App\Services\OtherProducts\OtherProductContentBuilder;
use App\Services\StatusUpdateQueue;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;
/** Preserves the calendar and account contracts of migrated product tasks. */
class ProductTaskRenderer
{
    public function supports(array $task): bool
    {
        return ($task['handler'] ?? null) === 'product' && ($task['kind'] ?? 'template') !== 'node-planner';
    }
    /** @return array<int, array<string, mixed>> */
    public function render(array $task, CarbonImmutable $due): array
    {
        if (!$this->supports($task)) {
            throw new RuntimeException('Unsupported product recurring task.');
        }
        $date = $due->setTimezone($task['calendar_timezone'] ?? 'Asia/Makassar');
        $previousMonth = $date->startOfMonth()->subMonth();
        $weekStart = $date->startOfWeek(CarbonInterface::MONDAY);
        $previousWeekStart = $weekStart->subWeek();
        $nextMonday = $date->startOfDay()->next(CarbonInterface::MONDAY);
        $renewalDue = $date->addDays(7);
        $renewalPeriodEnd = $renewalDue->addMonthsNoOverflow(3);
        $assignees = $task['assignees'] ?? [];
        $guard = $task['guard'] ?? [];
        if (($task['kind'] ?? null) === 'property-manual-social-post') {
            $expected = $task['paused_buffer_accounts'] ?? [];
            $accounts = BufferAccount::query()->whereKey(array_keys($expected))->get(['id', 'name', 'is_active'])->keyBy('id');
            if (count($expected) !== 2 || $accounts->count() !== count($expected) || $accounts->contains(fn(BufferAccount $account) => $account->is_active || $account->name !== $expected[$account->id])) {
                return [['scope' => strtolower($assignees[0]), 'body' => '', 'skip_reason' => 'Exact Buffer accounts are not verified paused; do not generate a competing manual posting task.']];
            }
        }
        if (($task['kind'] ?? null) === 'products-sharing-session') {
            $presenters = $task['presenters'] ?? [];
            if ($presenters === []) {
                throw new RuntimeException('Sharing-session presenters are required.');
            }
            $anchor = CarbonImmutable::parse($task['rotation_anchor'], $date->timezone)->startOfDay();
            $offset = (int) ($anchor->diffInDays($nextMonday, false) / 7);
            $index = ($offset % count($presenters) + count($presenters)) % count($presenters);
            $assignees = [$presenters[$index]];
        }
        $locale = $task['date_locale'] ?? 'id';
        $tokens = ['{{date}}' => $date->toDateString(), '{{date_long}}' => $date->locale('id')->translatedFormat('l, j F Y'), '{{date_label}}' => $date->format('d F Y'), '{{month}}' => $date->locale($locale)->translatedFormat('F Y'), '{{previous_month}}' => $previousMonth->locale($locale)->translatedFormat('F Y'), '{{previous_month_key}}' => $previousMonth->format('Y-m'), '{{previous_month_start}}' => $previousMonth->toDateString(), '{{previous_month_end}}' => $previousMonth->endOfMonth()->toDateString(), '{{previous_month_days}}' => (string) $previousMonth->daysInMonth, '{{year}}' => $date->format('Y'), '{{week}}' => $weekStart->format('o-\WW'), '{{week_start}}' => $weekStart->toDateString(), '{{period}}' => $weekStart->locale('id')->translatedFormat('j F Y') . '–' . $weekStart->addDays(6)->locale('id')->translatedFormat('j F Y'), '{{assignee}}' => $assignees[0] ?? '', '{{account}}' => $task['account'] ?? '', '{{social_channels}}' => $task['social_channels'] ?? '', '{{previous_week_start}}' => $previousWeekStart->toDateString(), '{{previous_week_end}}' => $previousWeekStart->addDays(6)->toDateString(), '{{next_monday}}' => $nextMonday->toDateString(), '{{next_monday_display}}' => $nextMonday->locale('id')->translatedFormat('l, j F Y'), '{{renewal_due_date}}' => $renewalDue->locale('id')->translatedFormat('j F Y'), '{{renewal_period_start}}' => $renewalDue->toDateString(), '{{renewal_period_end}}' => $renewalPeriodEnd->toDateString(), '{{renewal_period}}' => $renewalDue->locale('id')->translatedFormat('j F Y') . '–' . $renewalPeriodEnd->locale('id')->translatedFormat('j F Y')];
        if (($task['kind'] ?? null) === 'property-auction-social-review') {
            $count = Auction::where('status', 'active')->where('social_review_status', 'pending')->count();
            if ($count === 0) {
                return [];
            }
            $tokens['{{count}}'] = (string) $count;
            $tokens['{{task_url}}'] = route('filament.dashboard.resources.auction-social-reviews.index');
        }
        if (($task['kind'] ?? null) === 'property-buyer-share-location') {
            return $this->buyerShareLocationBacklog($task, $tokens);
        }
        if (($task['kind'] ?? null) === 'property-weekly-promotor-status-review') {
            return $this->weeklyPromotorStatusBacklog($task, $tokens);
        }
        if (($task['kind'] ?? null) === 'products-marketplace-other-products') {
            $accountSections = $this->marketplaceAccountSections($task);
            $tokens['{{account_sections}}'] = $accountSections['sections'];
            $tokens['{{account_count}}'] = (string) $accountSections['count'];
        }
        $template = $this->readFile($task['body_template']);
        $title = $this->substitute($task['title_template'], $tokens);
        $body = $this->substitute($template, $tokens);
        $payload = ['scope' => count($assignees) === 1 ? strtolower($assignees[0]) : 'all', 'title' => $title, 'body' => $body, 'labels' => $task['labels'] ?? [], 'assignees' => $assignees, 'guard' => $guard];
        if (($task['append_occurrence_section'] ?? false) === true) {
            $payload['append_occurrence_section'] = true;
        }
        return [$payload];
    }
    private function weeklyPromotorStatusBacklog(array $task, array $tokens): array
    {
        $properties = StatusUpdateQueue::query()->whereHas('lister', fn(Builder $query) => $query->where('role', 'Promotor'))->with('lister:id,name')->orderBy('property_lister_id')->orderBy('id')->get(['id', 'slug', 'title', 'priority', 'property_lister_id']);
        $sections = [];
        if ($properties->isEmpty()) {
            return [];
        } else {
            $groups = $properties->groupBy(fn($property) => $property->property_lister_id ?? 'unassigned')->sortBy(fn($group) => mb_strtolower((string) ($group->first()->lister?->name ?? '')));
            foreach ($groups as $group) {
                $first = $group->first();
                $lister = $first->lister?->name;
                $heading = $lister === null || trim($lister) === '' ? 'Tanpa Property Lister' : '`' . $this->inlineCode($lister) . '`';
                $sections[] = '### ' . $heading . ' — ' . $group->count() . ' listing';
                foreach ($group as $property) {
                    $priority = $property->priority ?: 'Tidak ditentukan (default 7 hari)';
                    $url = route('filament.dashboard.resources.properties.view', ['record' => $property, 'from' => 'tugas-update-status']);
                    $sections[] = '- [ ] [Listing #' . $property->getKey() . '](' . $url . '): `' . $this->inlineCode((string) $property->title) . '` — prioritas `' . $this->inlineCode($priority) . '`';
                }
            }
        }
        $tokens['{{count}}'] = (string) $properties->count();
        $tokens['{{lister_sections}}'] = implode("\n", $sections);
        $tokens['{{task_url}}'] = route('filament.dashboard.resources.tugas-update-statuses.index');
        return [['scope' => \App\Support\RuntimePolicy::text('extension.texts.T_6172fb8987ca35ed21ea20ea'), 'title' => $this->substitute($task['title_template'], $tokens), 'body' => $this->substitute($this->readFile($task['body_template']), $tokens), 'labels' => $task['labels'] ?? [], 'assignees' => $task['assignees'] ?? [], 'guard' => $task['guard'] ?? []]];
    }
    private function inlineCode(string $value): string
    {
        $value = preg_replace('/[\r\n]+/u', ' ', trim($value)) ?? '';
        return str_replace('`', '′', $value);
    }
    /**
     * Snapshot the published buyer-location backlog for an internal GitHub reminder.
     * The issue links only to the authenticated web queue; property and exact-location
     * data stay in the application.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buyerShareLocationBacklog(array $task, array $tokens): array
    {
        $count = app(BuyerShareLocationBacklog::class)->query()->count();
        if ($count === 0) {
            return [];
        }
        $tokens['{{count}}'] = (string) $count;
        $tokens['{{task_url}}'] = route('filament.dashboard.resources.tugas-lokasi-bagikan.tugas-lokasi-bagikans.index');
        return [['scope' => \App\Support\RuntimePolicy::text('extension.texts.T_6172fb8987ca35ed21ea20ea'), 'title' => $this->substitute($task['title_template'], $tokens), 'body' => $this->substitute($this->readFile($task['body_template']), $tokens), 'labels' => $task['labels'] ?? [], 'assignees' => $task['assignees'] ?? [], 'guard' => $task['guard'] ?? []]];
    }
    private function substitute(string $template, array $tokens): string
    {
        $result = strtr($template, $tokens);
        if (preg_match('/\{\{[^}]+\}\}/', $result)) {
            throw new RuntimeException('Unresolved product recurring-task placeholder.');
        }
        return $result;
    }
    private function readFile(string $path): string
    {
        $content = file_get_contents(base_path($path));
        if ($content === false) {
            throw new RuntimeException('Cannot read product recurring-task resource.');
        }
        return $content;
    }
    /** @return array{sections: string, count: int} */
    private function marketplaceAccountSections(array $task): array
    {
        $config = json_decode($this->readFile($task['accounts']), true, flags: JSON_THROW_ON_ERROR);
        $configuredAccounts = $config['accounts'] ?? null;
        if (!is_array($configuredAccounts)) {
            throw new RuntimeException('Marketplace account configuration is invalid.');
        }
        $accountNames = $task['account_names'] ?? [];
        if (!is_array($accountNames) || $accountNames === []) {
            throw new RuntimeException('A unique non-empty Marketplace account scope is required.');
        }
        foreach ($accountNames as $name) {
            if (!is_string($name) || trim($name) === '') {
                throw new RuntimeException('Marketplace account scope must contain only account names.');
            }
        }
        if (count($accountNames) !== count(array_unique($accountNames))) {
            throw new RuntimeException('Marketplace account scope contains duplicate identities.');
        }
        $accountsByName = [];
        foreach ($configuredAccounts as $account) {
            $name = $account['account'] ?? null;
            if (!is_string($name) || $name === '' || isset($accountsByName[$name])) {
                throw new RuntimeException('Marketplace account configuration contains an invalid or duplicate identity.');
            }
            $accountsByName[$name] = $account;
        }
        $accounts = [];
        foreach ($accountNames as $name) {
            if (!is_string($name) || !isset($accountsByName[$name])) {
                throw new RuntimeException('Marketplace account scope references an unknown identity.');
            }
            $accounts[] = $accountsByName[$name];
        }
        $sections = [];
        foreach ($accounts as $account) {
            foreach (['account', 'chromeProfile', 'facebookName', 'facebookUrl', 'whatsapp'] as $required) {
                if (empty($account[$required])) {
                    throw new RuntimeException('Marketplace account identity is incomplete.');
                }
            }
            $caption = OtherProductContentBuilder::caption(BufferAccount::PRODUCT_PATOK_BPN, $account['whatsapp']);
            $sections[] = '## Akun FB Marketplace: **' . $account['account'] . "**\n\n" . '- Chrome profile: **' . $account['chromeProfile'] . "**\n" . '- Facebook wajib: [' . $account['facebookName'] . '](' . $account['facebookUrl'] . ")\n" . '- WhatsApp caption wajib: **' . $account['whatsapp'] . "**\n" . "- [ ] Verifikasi nama profil Facebook pada seller sebelum mulai; bila identitas atau sesi login tidak cocok, catat blocker dan jangan menebak.\n" . "- [ ] Periksa Tawaran Anda untuk listing yang sama pada tanggal WITA ini. Jika sudah ada, catat URL/status dan anggap akun selesai tanpa membuat ulang.\n" . "- [ ] Salin caption di bawah persis, termasuk WhatsApp akun ini; jangan tambahkan URL, ID, catatan internal, atau nomor lain.\n\n" . '```text' . "\n" . $caption . "\n" . '```' . "\n\n" . "- [ ] Lampirkan tepat IMG_5816.jpg, IMG_5817.jpg, IMG_5818.jpg, dan IMG_5819.jpg dari `public/products/patok`; urutan boleh diacak. Jangan gunakan video atau media lain.\n" . "- [ ] Pilih tujuan Marketplace saja dan pastikan semua grup tidak dicentang; terbitkan hanya payload yang ditentukan di atas.\n" . "- [ ] Jika Facebook secara eksplisit menandai duplikat, cocokkan tawaran lama, catat URL/status, jangan klik “Perbarui foto”, dan anggap akun selesai tanpa mengubah tawaran lama.\n" . "- [ ] Setelah submit atau crash, baca ulang Tawaran Anda sebelum mencoba lagi. Jika listing baru ada, catat URL/status; bila tidak ada dan tidak ada peringatan duplikat, lakukan satu retry aman. Jangan resubmit secara membabi buta.\n" . '- [ ] Catat hasil akhir akun: status posted/under review atau duplicate, URL, tanggal WITA, 4 foto, dan tujuan Marketplace.';
        }
        return ['sections' => implode("\n\n", $sections), 'count' => count($sections)];
    }
}
