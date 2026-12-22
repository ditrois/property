<?php

namespace App\Services\IssueCompletion;

class CompletionReport
{
    public const MARKER = '<!-- completion-report-required:';

    /** Structure validation only; this does not prove the work was done. */
    public static function valid(string $body): bool
    {
        if (str_contains($body, self::MARKER)) {
            return false;
        }
        $text = preg_replace(['/```[\s\S]*?(?:```|$)/', '/~~~[\s\S]*?(?:~~~|$)/', '/<!--[\s\S]*?-->/', '/^\s*>.*$/m'], '', $body);
        // Keep legacy Bukti sections as boundaries without requiring or validating them.
        $parts = preg_split('/^\s*(?:[-*]\s+)?(?:\*\*)?(Selesai|Bukti|Tindak lanjut)(?:\*\*)?\s*:(?:\*\*)?[ \t]*/im', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (! in_array(count($parts), [5, 7], true)) {
            return false;
        }
        $fields = [];
        for ($i = 1; $i < count($parts); $i += 2) {
            $label = strtolower($parts[$i]);
            if (isset($fields[$label])) {
                return false;
            }
            $fields[$label] = trim($parts[$i + 1]);
        }

        return isset($fields['selesai'], $fields['tindak lanjut'])
            && $fields['selesai'] !== ''
            && $fields['tindak lanjut'] !== '';
    }
}
