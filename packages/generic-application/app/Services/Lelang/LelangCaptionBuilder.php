<?php

namespace App\Services\Lelang;

use App\Models\Auction;
use App\Support\AuctionCataloguePresentation;
use App\Services\BufferCaptionBuilder;
use App\Services\CaptionFormatter;
use App\Services\PublicCaptionSanitizer;
use Carbon\CarbonInterface;
/**
 * Caption and video-overlay copy for an auction lot.
 *
 * Deliberately mirrors BufferCaptionBuilder, which is the house style for
 * property reels: emoji-marked sections separated by blank lines, sizes in are,
 * money through formatRupiah, specs as bullets, hashtags last.
 *
 * Built from an explicit allow-list. `nilai_jaminan`, `admin_notes`,
 * `seller_name`, `seller_phone`, `seller_address` and the internal ids never
 * appear — a test asserts their absence. `nilai_jaminan` matters most, being a
 * fixed share of the limit price: publishing both hands anyone the arithmetic.
 *
 * The published price is `harga_limit`. There is no markup to hide.
 */
class LelangCaptionBuilder
{
    /**
     * How far ahead of the real bidding deadline the published one sits. See
     * deadlineLabel().
     */
    public const PUBLISHED_DEADLINE_LEAD_DAYS = AuctionCataloguePresentation::PUBLISHED_DEADLINE_LEAD_DAYS;
    /**
     * Where an overlay line starts wrapping on the frame.
     *
     * Mirrors what PropertyVideoBuilder's bitmap path computes for a 1080px reel:
     * floor((1080 - 36 * 2) / (imagefontwidth(5) * 3)) — a wrapped line pushes
     * everything below it down and off the frame.
     */
    public const OVERLAY_MAX_CHARS = 37;
    /** Facebook's own cap on a Marketplace listing title. */
    public const MARKETPLACE_TITLE_MAX_CHARS = AuctionCataloguePresentation::MARKETPLACE_TITLE_MAX_CHARS;
    /**
     * Video overlay: short, plain lines burned onto the reel.
     *
     *     LELANG TANAH LUAS 1,68 ARE
     *     Batubulan, Sukawati, Gianyar
     *     Rp 116,67 juta/are
     *     Global Rp 196 juta
     *     WA [configured number]
     *
     * The first version carried the raw upstream title, which wraps to two lines
     * and pushes the rest off the frame — upstream titles read "1 bidang tanah
     * dengan total luas 168 m2 di Kab. Gianyar", i.e. the size and location
     * already in the lines below it. A constructed headline says the same thing
     * in a third of the width.
     *
     * Carries no deadline. It is a date a viewer cannot act on from the video
     * itself, and the caption underneath states it.
     *
     * No emoji: the GD overlay font cannot render them (see
     * PropertyVideoBuilder::buildOverlayLines).
     *
     * @return array<int, string>
     */
    public static function overlayLines(Auction $auction, ?string $whatsappNumber = null): array
    {
        $lines = array_values(array_filter([self::headline($auction, upper: true), self::overlayLocationLabel($auction), ...self::overlayPriceLines($auction)]));
        $whatsapp = trim((string) ($whatsappNumber ?? ''));
        if ($whatsapp !== '') {
            $lines[] = 'WA ' . $whatsapp;
        }
        return $lines;
    }
    /**
     * ['Batubulan', 'Sukawati', 'Gianyar'] — most specific level first.
     *
     * Public because the Facebook Marketplace planner needs the levels
     * individually: its location picker is searched one level at a time, falling
     * back desa → kecamatan → kabupaten until Bali returns a valid result.
     *
     * @return array<int, string>
     */
    public static function locationChain(Auction $auction): array
    {
        return AuctionCataloguePresentation::locationChain($auction);
    }
    /**
     * "Batubulan, Sukawati, Gianyar" — the chain with every label stripped.
     *
     * The caption spells the levels out ("Desa Batubulan, Kecamatan Sukawati"),
     * which is far too wide for the frame. Bali is dropped as well: the account
     * posting it is a Bali agency, so on a reel it is the one word that buys
     * nothing.
     *
     * Three long names can still overflow — "Peguyangan Kaja, Denpasar Utara,
     * Denpasar" is 41 characters. The kecamatan goes first when that happens: it
     * keeps the desa, which is the specific part worth reading, next to the
     * kabupaten, which is the part a stranger recognises.
     */
    private static function overlayLocationLabel(Auction $auction): ?string
    {
        $names = self::locationChain($auction);
        if ($names === []) {
            return null;
        }
        // Widest first, then progressively shorter, taking the first that fits.
        $candidates = [$names];
        if (count($names) >= 3) {
            $candidates[] = [$names[0], ...array_slice($names, 2)];
        }
        $candidates[] = [end($names)];
        foreach ($candidates as $candidate) {
            $label = implode(', ', $candidate);
            if (mb_strlen($label) <= self::OVERLAY_MAX_CHARS) {
                return $label;
            }
        }
        return end($names);
    }
    /**
     * The per-are rate first, then the whole-lot price under it.
     *
     * Which figure matters depends on the size. Over one are, the rate is what
     * lets a viewer compare this lot against others, and the lot price is the
     * consequence — so the rate leads and the total is labelled "Global" to say
     * plainly that it is for the whole thing. At an are or under the two figures
     * are within rounding of each other, so printing both would just say the same
     * number twice; the lot price stands alone, unlabelled.
     *
     * @return array<int, string>
     */
    private static function overlayPriceLines(Auction $auction): array
    {
        $limit = (int) $auction->harga_limit;
        if ($limit <= 0) {
            return [];
        }
        $total = BufferCaptionBuilder::formatRupiah($limit);
        $perAre = $auction->harga_limit_per_are;
        // luas is m², so one are is 100 of them.
        if ($perAre === null || (float) ($auction->luas ?? 0) <= 100) {
            return [$total];
        }
        return [BufferCaptionBuilder::formatRupiah((float) $perAre) . '/are', 'Global ' . $total];
    }
    public static function caption(Auction $auction, ?string $whatsappNumber = null): string
    {
        return self::assemble($auction, $whatsappNumber);
    }
    /**
     * The caption for a Facebook Marketplace listing.
     *
     * Identical to the reel caption plus a closing call to action, which is what
     * the property Marketplace captions do (see fb-marketplace-caption.mjs). A
     * Marketplace listing is read by a stranger scrolling search results rather
     * than a follower, so it has to say what to do next. Lelang wording, because
     * "survei lokasi" alone undersells it: bidding runs through a state auction
     * with registration and a deposit, and that is the part a buyer needs help
     * with.
     */
    public static function marketplaceCaption(Auction $auction, ?string $whatsappNumber = null): string
    {
        return self::assemble($auction, $whatsappNumber, 'Hubungi WhatsApp untuk informasi lengkap, pendampingan proses lelang, dan jadwal survei lokasi.');
    }
    private static function assemble(Auction $auction, ?string $whatsappNumber, ?string $callToAction = null): string
    {
        $sections = [];
        $sections[] = self::headline($auction);
        if ($location = self::locationLabel($auction)) {
            $sections[] = '📍 ' . $location;
        }
        if ($price = self::priceLabel($auction)) {
            $sections[] = '💰 Harga limit ' . $price;
        }
        // The bidding deadline, not tanggal_lelang. The open date is usually in
        // the past and lands at 00:00, so it read as "Jadwal lelang 23 Jul 2026
        // 00:00" — a date that has already gone by, at a meaningless time. The
        // deadline is the only date a viewer can act on.
        if ($deadline = self::deadlineLabel($auction)) {
            $sections[] = '⏰ ' . $deadline;
        }
        $whatsapp = trim((string) ($whatsappNumber ?? ''));
        if ($whatsapp !== '') {
            $sections[] = '📱 WA ' . $whatsapp;
        }
        if ($specs = self::specLines($auction)) {
            $sections[] = "Spesifikasi:\n" . implode("\n", $specs);
        }
        if ($description = self::descriptionSection($auction)) {
            $sections[] = $description;
        }
        if ($callToAction !== null) {
            $sections[] = $callToAction;
        }
        $sections[] = self::hashtags($auction);
        return CaptionFormatter::spaced(implode("\n", array_filter($sections)));
    }
    /**
     * "Lelang Rumah luas 3 are di Batubulan, Sukawati, Gianyar".
     *
     * The Marketplace title field, unlike the caption, is what search matches on,
     * so the location goes back in. Capped at Facebook's 100 characters.
     *
     * Keeps the word "Lelang" first and never drops it under truncation: a buyer
     * has to know this is a state auction with a deposit and a deadline, not an
     * ordinary listing.
     */
    public static function marketplaceTitle(Auction $auction): string
    {
        return AuctionCataloguePresentation::marketplaceTitle($auction);
    }
    /**
     * The date published as the bidding deadline — the real one, two days earlier.
     *
     * Exposed so the Marketplace planner records what the operator was told,
     * rather than recomputing the lead time in a second place.
     */
    public static function publishedDeadline(Auction $auction): ?CarbonInterface
    {
        return AuctionCataloguePresentation::publishedDeadline($auction);
    }
    /**
     * "Lelang Rumah luas 3 are".
     *
     * Constructed rather than taken from `title`: upstream titles are a sentence
     * restating the size and location, too long for an overlay and redundant
     * beside the lines under it.
     *
     * Carries no location. The caption prints the full chain on the line directly
     * below, and on the overlay the location is what made the headline wrap.
     */
    private static function headline(Auction $auction, bool $upper = false): string
    {
        return AuctionCataloguePresentation::headline($auction, $upper);
    }
    /**
     * The paperwork wording, said the way a buyer would say it.
     *
     * `jenis_barang` takes exactly three values across all 171 live lots:
     * "Tanah Berikut Bangunan" (119), "Tanah" (50) and "Selain Kendaraan
     * Bermotor" (2). The first is land with a building on it, which reads as
     * "Rumah"; the last is a catch-all that says only "not a vehicle", so it
     * falls back to "Properti" rather than claiming a building either way.
     */
    private static function kindLabel(Auction $auction): string
    {
        return AuctionCataloguePresentation::kindLabel($auction);
    }
    /**
     * "Desa Batubulan, Kecamatan Sukawati, Kabupaten Gianyar, Bali".
     *
     * The administrative chain is dug out of `alamat`, because the dedicated
     * columns are not populated: across all 163 live production lots, `province`
     * and `kecamatan` were empty on every single one and only `kota` was filled.
     * Reading those alone reduced every caption to "Kabupaten X, Bali" and threw
     * the desa away.
     *
     * `alamat` holds the full chain but in whatever shape the seller typed:
     * commas on 131 of 163, ALL CAPS or mixed, "KEC."/"KECAMATAN",
     * "DESA"/"KELURAHAN", and often an estate or street prefix in front. So each
     * level is extracted by its label rather than by splitting on punctuation.
     *
     * Falls back to `kota` when nothing can be extracted — a shorter line beats
     * a wrong one.
     */
    private static function locationLabel(Auction $auction): ?string
    {
        $parts = self::administrativeParts((string) ($auction->alamat ?? ''));
        if ($parts === []) {
            $parts = array_values(array_filter([self::titleCase((string) $auction->kecamatan) ?: null, self::cityLabel($auction)]));
        }
        if ($parts === []) {
            return 'Bali';
        }
        // Anchored with Bali, like the property captions. "Provinsi Bali" reads
        // as filler next to it, so the label is dropped and the name kept.
        if (!collect($parts)->contains(fn(string $part) => str_contains(mb_strtolower($part), 'bali'))) {
            $parts[] = 'Bali';
        }
        return implode(', ', $parts);
    }
    /**
     * Pull Desa / Kecamatan / Kabupaten-or-Kota out of a free-text address.
     *
     * @return array<int, string>
     */
    private static function administrativeParts(string $alamat): array
    {
        return AuctionCataloguePresentation::administrativeParts($alamat);
    }
    /**
     * "KAB. GIANYAR" as upstream sends it is shouty and abbreviated; the rest of
     * the app writes "Kabupaten Gianyar".
     */
    private static function cityLabel(Auction $auction): ?string
    {
        return AuctionCataloguePresentation::cityLabel($auction);
    }
    /**
     * "Rp 196 juta (Rp 116,7 juta/are)".
     *
     * Through BufferCaptionBuilder::formatRupiah so lelang money reads like
     * property money. The old version printed the raw per-are figure, which came
     * out as "Rp 116.666.667 / are" — precision nobody asked for.
     */
    private static function priceLabel(Auction $auction): ?string
    {
        $limit = (int) $auction->harga_limit;
        if ($limit <= 0) {
            return null;
        }
        $label = BufferCaptionBuilder::formatRupiah($limit);
        if ($auction->harga_limit_per_are !== null) {
            $label .= ' (' . BufferCaptionBuilder::formatRupiah((float) $auction->harga_limit_per_are) . '/are)';
        }
        return $label;
    }
    /**
     * The published deadline, two days before the real one.
     *
     * Bidding on lelang.go.id needs registration and a deposit cleared before the
     * lot closes, so advertising the true date invites someone to act on the last
     * day and miss it. The lead time is deliberate, and the selector's own
     * seven-day floor keeps the published date in the future.
     *
     * Date only, no time of day. "10:00 WITA" implied a precision the stored value
     * does not have: upstream sends the close in WIB, and saving discards the
     * offset, so every stored time is an hour off (the DATE is unaffected, since
     * these all close during business hours).
     */
    private static function deadlineLabel(Auction $auction): ?string
    {
        if ($auction->batas_akhir_penawaran === null) {
            return null;
        }
        $deadline = $auction->batas_akhir_penawaran->timezone('Asia/Makassar')->subDays(self::PUBLISHED_DEADLINE_LEAD_DAYS);
        return 'Batas akhir penawaran ' . $deadline->format('d M Y');
    }
    /** Sizes in are, matching the property captions. */
    private static function areaLabel(Auction $auction): ?string
    {
        return AuctionCataloguePresentation::areaLabel($auction);
    }
    /**
     * @return array<int, string>
     */
    private static function specLines(Auction $auction): array
    {
        $lines = [];
        // Are only. "1,68 are · 168 m²" is the same number twice; property
        // captions pair are with LB because those are different measurements.
        if ($area = self::areaLabel($auction)) {
            $lines[] = '• Luas ' . $area;
        }
        // `jenis_objek` is not published: it reads "Tidak Bergerak" on every lot
        // in the live data, so it added a bullet that distinguished nothing.
        if ($certificate = self::certificateLabel($auction)) {
            $lines[] = '• ' . $certificate;
        }
        // Neither `kode_lot` nor `kpknl_name` is published. An internal code like
        // "0CRDNO" means nothing to a viewer, and the office name reads as
        // bureaucracy in a listing — the "#lelang" tags already say what this is.
        return $lines;
    }
    /**
     * Through the sanitizer the property captions use, which strips URLs, phone
     * numbers and internal identifiers before text reaches a public feed.
     */
    private static function descriptionSection(Auction $auction): ?string
    {
        $clean = PublicCaptionSanitizer::clean((string) ($auction->description ?? ''));
        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? '');
        if ($clean === '') {
            return null;
        }
        return mb_strlen($clean) > 300 ? mb_substr($clean, 0, 297) . '…' : $clean;
    }
    private static function hashtags(Auction $auction): string
    {
        $tags = ['#lelang', '#lelangbali', '#lelangproperti'];
        // One tag per administrative level, label stripped — the same shape as
        // BufferCaptionBuilder::hashtags walking a Location's parents, giving
        // #batubulan #sukawati #gianyar. These are what people actually search;
        // the old "#tanahberikutbangunandijual" was a tag nobody would type.
        $places = self::administrativeParts((string) ($auction->alamat ?? ''));
        if ($places === []) {
            $places = array_filter([self::cityLabel($auction)]);
        }
        foreach ($places as $place) {
            $name = preg_replace('/^(?:kabupaten|kota|kecamatan|kelurahan|desa)\s+/iu', '', $place) ?? $place;
            $tag = preg_replace('/[^a-z0-9]/', '', mb_strtolower($name));
            if ((string) $tag !== '' && $tag !== 'bali') {
                $tags[] = '#' . $tag;
            }
        }
        $tags[] = '#bali';
        $tags[] = '#investasibali';
        return implode(' ', array_unique($tags));
    }
    private static function certificateLabel(Auction $auction): ?string
    {
        $raw = trim((string) ($auction->bukti_kepemilikan ?? ''));
        if ($raw === '') {
            return null;
        }
        // Matched against the closed vocabulary of Indonesian title types rather
        // than parsed generically. Generic parsing kept swallowing the words that
        // introduce the number, and the live data uses several: "SHGB Nomor 99",
        // alternatives first, so SHMSRS is not truncated to SHM.
        if (!preg_match('/^\s*(SHMSRS|SHGB|SHM|SHT|SHP|HGB|HM|AJB|GIRIK|PETOK)\b/iu', $raw, $matches)) {
            return null;
        }
        $type = mb_strtoupper($matches[1]);
        // Girik and Petok are words, not initialisms.
        if (mb_strlen($type) > 4) {
            $type = self::titleCase($type);
        }
        // "SHM Elektronik" is a genuinely different thing from "SHM" to a buyer,
        // so the qualifier is kept when upstream states it.
        return str_contains(mb_strtolower($raw), 'elektronik') ? $type . ' Elektronik' : $type;
    }
    /**
     * Trim a captured place name and drop any province tail that rode along.
     *
     * Two real shapes defeat the label-based stop: an address ending
     * "KABUPATEN BADUNG BALI" with no PROVINSI label at all, and one ending
     * "KABUPATEN TABANAN PROVINIS BALI" — a typo. Both otherwise produce
     * "Kabupaten Badung Bali" / "Kabupaten Tabanan Provinis Bali". Stripping a
     * trailing Bali, with or without a mangled PROV word in front, handles both
     * without trying to guess at spellings.
     */
    private static function cleanPlaceName(string $value): string
    {
        return AuctionCataloguePresentation::cleanPlaceName($value);
    }
    private static function titleCase(string $value): string
    {
        return AuctionCataloguePresentation::titleCase($value);
    }
}
