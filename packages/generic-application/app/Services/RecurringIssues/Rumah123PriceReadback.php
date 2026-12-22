<?php

namespace App\Services\RecurringIssues;

use App\Models\Property;
use RuntimeException;

/** Conservative comparison of actual displayed amounts, never an ad writer. */
class Rumah123PriceReadback
{
    public const VERSION = 'rumah123-comparable-price-readback-v1';

    public function verify(string $text, Property $property): array
    {
        $text = mb_strtolower(trim(str_replace(["\u{00a0}", '²'], [' ', '2'], $text)));
        // Fail closed on ranges, multiple amounts, negotiability and unrecognised
        // units. Do not find one convenient number inside a contradictory caption.
        if (! preg_match('/^(?:rp\.?|idr)\s*([0-9]+(?:[.,][0-9]+)*)\s*(juta|jt|million|miliar|milyar|billion|ribu|rb)?\s*((?:(?:\/|per\s+)\s*(?:are|m2|tahun|year|bulan|month|hari|day)\s*)*)(total|global)?$/u', $text, $match)) {
            throw new RuntimeException('Price readback cannot be compared safely; record the exact amount, unit and rental period, not a range or caption.');
        }
        $scale = match ($match[2] ?? '') {
            'juta', 'jt', 'million' => 1_000_000,
            'miliar', 'milyar', 'billion' => 1_000_000_000,
            'ribu', 'rb' => 1000,
            default => 1,
        };
        $number = $match[1];
        // Full Rupiah amounts allow Indonesian or English thousands separators.
        // Abbreviated amounts use a single decimal comma/dot, never ambiguous groups.
        if ($scale === 1 && preg_match('/^\d{1,3}([.,])\d{3}(?:\1\d{3})*$/', $number)) {
            $number = str_replace([',', '.'], '', $number);
        } elseif ($scale === 1 && preg_match('/^\d{1,3}(\.\d{3})+,\d{1,2}$/', $number)) {
            $number = str_replace(',', '.', str_replace('.', '', $number));
        } elseif ($scale === 1 && preg_match('/^\d{1,3}(,\d{3})+\.\d{1,2}$/', $number)) {
            $number = str_replace(',', '', $number);
        } elseif (preg_match('/^\d+(?:[.,]\d{1,2})?$/', $number)) {
            $number = str_replace(',', '.', $number);
        } else {
            throw new RuntimeException('Ambiguous price precision; use an unambiguous Rupiah amount.');
        }
        $amount = (float) $number * $scale;
        $suffix = $match[3] ?? '';
        preg_match_all('/(?:\/|per\s+)\s*(are|m2|tahun|year|bulan|month|hari|day)/', $suffix, $units);
        $basis = 'total';
        $period = null;
        foreach ($units[1] as $unit) {
            if (in_array($unit, ['are', 'm2'], true)) {
                if ($basis !== 'total') {
                    throw new RuntimeException('Price contains repeated/contradictory area units.');
                }
                $basis = $unit;
            } else {
                if ($period !== null) {
                    throw new RuntimeException('Price contains repeated/contradictory rental periods.');
                }
                $period = match ($unit) {
                    'tahun', 'year' => 'year', 'bulan', 'month' => 'month', default => 'day',
                };
            }
        }
        if ($basis !== 'total' && ! empty($match[4])) {
            throw new RuntimeException('Price cannot be both per-area and total.');
        }
        if (($property->type === 'Disewakan') !== ($period !== null)) {
            throw new RuntimeException('Rental readback requires its explicit actual period; sale prices must not carry a rental period.');
        }
        if ($period !== null) {
            preg_match_all('/(?:\/|\bper\s+)\s*(tahun|year|bulan|month|hari|day)\b/iu',
                $property->title.' '.($property->detail_lainnya ?? ''), $terms);
            $sourcePeriods = array_unique(array_map(fn ($unit) => match (mb_strtolower($unit)) {
                'tahun', 'year' => 'year', 'bulan', 'month' => 'month', default => 'day',
            }, $terms[1]));
            if ($sourcePeriods !== [] && $sourcePeriods !== [$period]) {
                throw new RuntimeException('Rental period disagrees with or is ambiguous in the explicit source terms.');
            }
        }
        $expected = (float) $property->harga_jual;
        if ($property->harga_per === Property::HARGAPER_ARE) {
            if ($basis === 'm2') {
                $expected /= 100;
            } elseif ($basis === 'total') {
                $expected = (float) $property->harga_global;
                if (! is_numeric($property->luas_tanah) || $property->luas_tanah <= 0) {
                    throw new RuntimeException('Cannot compare a total price without a verified land area.');
                }
            }
        } elseif ($basis !== 'total') {
            throw new RuntimeException('Global source price cannot be acknowledged as a per-area amount.');
        }
        if (! is_finite($amount) || $amount <= 0 || $expected <= 0 || abs($amount - $expected) > 0.5) {
            throw new RuntimeException('Displayed price disagrees with the current source amount/unit; baseline was not advanced.');
        }

        return ['amount' => $amount, 'basis' => $basis, 'period' => $period];
    }
}
