<?php

namespace App\Services\OtherProducts;

use Carbon\CarbonImmutable;

/**
 * Pick a random posting time for each enabled "Produk Lain" promo reel so the
 * weekly posts don't all fire at the same instant.
 *
 * Each product is placed on a DISTINCT random day within the run week
 * (today .. today + SPAN_DAYS - 1 — i.e. Mon..Sat for the Monday 08:00 run) at
 * a random time inside the daily posting window [07:00, 22:00] WITA. Distinct
 * days guarantee an overnight gap (>= ~9h) between any two products, well above
 * the required MIN_GAP_HOURS. A defensive final pass enforces the minimum gap
 * for the (currently unreachable) case of more products than candidate days.
 *
 * Times are quantised to 5 minutes to stay consistent with the rest of the
 * Buffer scheduling (BufferSlotGenerator's 5-minute grid).
 */
class OtherProductScheduler
{
    private const WINDOW_START_HOUR = 7;   // 07:00 WITA
    private const WINDOW_END_HOUR = 22;    // posts land by 22:00 WITA
    private const SPAN_DAYS = 6;           // today..today+5 → Mon..Sat for the Monday run
    private const QUANTUM_MINUTES = 5;
    private const MIN_GAP_HOURS = 4;
    /** Keep the current day's earliest slot a little ahead of "now". */
    private const LEAD_MINUTES = 10;

    /**
     * Map each product kind to a scheduled posting time. The returned array is
     * keyed by kind and ordered by time ascending.
     *
     * @param  array<int, string>  $kinds
     * @return array<string, CarbonImmutable>
     */
    public function scheduleFor(array $kinds, CarbonImmutable $now): array
    {
        $kinds = array_values(array_unique($kinds));
        if ($kinds === []) {
            return [];
        }

        $dayOffsets = range(0, self::SPAN_DAYS - 1);
        shuffle($dayOffsets);
        shuffle($kinds);

        $schedule = [];
        foreach ($kinds as $i => $kind) {
            $offset = $dayOffsets[$i % count($dayOffsets)];
            $schedule[$kind] = $this->randomTimeOnDay($now, $offset);
        }

        return $this->enforceMinGap($schedule);
    }

    private function randomTimeOnDay(CarbonImmutable $now, int $offset): CarbonImmutable
    {
        $day = $now->addDays($offset);
        $start = $day->setTime(self::WINDOW_START_HOUR, 0);
        $end = $day->setTime(self::WINDOW_END_HOUR, 0);

        // Never schedule the current day in the past.
        if ($start->lessThan($now)) {
            $start = $now->addMinutes(self::LEAD_MINUTES);
        }
        // Today's window has already closed → fall through to the next day.
        if ($start->greaterThanOrEqualTo($end)) {
            $day = $now->addDays($offset + 1);
            $start = $day->setTime(self::WINDOW_START_HOUR, 0);
            $end = $day->setTime(self::WINDOW_END_HOUR, 0);
        }

        return $this->randomQuantisedBetween($start, $end);
    }

    private function randomQuantisedBetween(CarbonImmutable $start, CarbonImmutable $end): CarbonImmutable
    {
        $quantum = self::QUANTUM_MINUTES * 60;
        $span = max(0, $end->getTimestamp() - $start->getTimestamp());
        $steps = (int) floor($span / $quantum);
        $pick = $steps > 0 ? random_int(0, $steps) : 0;

        return $start->addMinutes($pick * self::QUANTUM_MINUTES);
    }

    /**
     * Defensive: bump any time landing within MIN_GAP_HOURS of the previous
     * one forward. Distinct-day placement already guarantees the gap for the
     * current weekly-product set, so this normally does not fire; it keeps the
     * contract honest if more products are added later.
     *
     * @param  array<string, CarbonImmutable>  $schedule
     * @return array<string, CarbonImmutable>
     */
    private function enforceMinGap(array $schedule): array
    {
        uasort($schedule, fn (CarbonImmutable $a, CarbonImmutable $b) => $a->getTimestamp() <=> $b->getTimestamp());

        $prev = null;
        foreach ($schedule as $kind => $at) {
            if ($prev !== null && $at->lessThan($prev->addHours(self::MIN_GAP_HOURS))) {
                $at = $prev->addHours(self::MIN_GAP_HOURS);
                $schedule[$kind] = $at;
            }
            $prev = $at;
        }

        return $schedule;
    }
}
