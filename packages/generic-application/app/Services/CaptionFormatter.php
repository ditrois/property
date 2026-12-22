<?php

namespace App\Services;

/**
 * Shared spacing pass for every Buffer post caption (property reels, Seratus
 * Art, and "Produk Lain"). Inserts a blank line between every content line so
 * captions breathe and read well on Instagram / TikTok / Threads instead of
 * arriving as a dense wall of text.
 *
 * It collapses any existing run of blank lines down to a single blank line and
 * trims leading/trailing whitespace lines, so callers can keep building their
 * captions however they like and let this be the single source of truth for
 * vertical rhythm.
 */
class CaptionFormatter
{
    public static function spaced(string $caption): string
    {
        $lines = preg_split('/\r\n|\r|\n/', $caption) ?: [];

        $content = [];
        foreach ($lines as $line) {
            $line = rtrim($line);
            if ($line === '') {
                continue; // drop blank lines; we re-insert exactly one below
            }
            $content[] = $line;
        }

        return implode("\n\n", $content);
    }
}
