<?php

namespace App\Services\SeratusArt;

/**
 * Builds the video overlay text and the post caption for a Seratus Art
 * product. Deliberately tiny compared to BufferCaptionBuilder — Seratus posts
 * are a fixed, brand-driven template rather than a spec sheet:
 *
 *   Video overlay:
 *     <product nama>
 *     WA <nomor>
 *
 *   Caption:
 *     <product nama>
 *
 *     Menerima segala jenis pembuatan patung dan ukiran kayu.
 *
 *     WA <nomor>
 *
 * The "WA" lines are skipped when the account has no WhatsApp number
 * set, so we never render a dangling "WA ".
 */
class SeratusArtContentBuilder
{
    public const TAGLINE = 'Menerima segala jenis pembuatan patung dan ukiran kayu.';

    /**
     * Centre overlay block for the reel: product name then WhatsApp CTA.
     *
     * @return array<int, string>
     */
    public static function overlayLines(SeratusProduct $product, ?string $whatsappNumber = null): array
    {
        $lines = [];

        $nama = trim($product->nama);
        if ($nama !== '') {
            $lines[] = $nama;
        }

        $whatsapp = trim((string) ($whatsappNumber ?? ''));
        if ($whatsapp !== '') {
            $lines[] = 'WA ' . $whatsapp;
        }

        return $lines;
    }

    public static function caption(SeratusProduct $product, ?string $whatsappNumber = null): string
    {
        $sections = [];

        $nama = trim($product->nama);
        if ($nama !== '') {
            $sections[] = $nama;
        }

        $sections[] = self::TAGLINE;

        $whatsapp = trim((string) ($whatsappNumber ?? ''));
        if ($whatsapp !== '') {
            $sections[] = 'WA ' . $whatsapp;
        }

        // Blank line between every content line for readable spacing — see
        // CaptionFormatter. (No-op for Seratus's single-line sections today,
        // but keeps every Buffer caption going through one spacing pass.)
        return \App\Services\CaptionFormatter::spaced(implode("\n", $sections));
    }
}
