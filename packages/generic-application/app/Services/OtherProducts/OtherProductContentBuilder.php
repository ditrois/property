<?php

namespace App\Services\OtherProducts;

use App\Models\BufferAccount;
use App\Services\CaptionFormatter;

/**
 * Video overlay text + post caption for the "Produk Lain" promo sub-businesses
 * (issues #358 / #359):
 *
 *   - jasa_pengukuran → "Jasa Pengukuran Ulang Tanah"
 *   - patok_bpn       → "Jual Patok Tanah"
 *   - jasa_kontraktor → "Jasa Kontraktor"
 *   - jasa_drone      → "Jasa Foto & Video Drone"
 *
 * Same shape as SeratusArtContentBuilder: a small fixed template per product.
 * The "WA <nomor>" line is skipped when the account has no WhatsApp number
 * set, so we never render a dangling "WA ".
 */
class OtherProductContentBuilder
{
    /** Service-area line, rendered on the video and in the caption for both products. */
    public const SERVICE_AREA = 'Area Gianyar, Bali dan sekitarnya';

    /**
     * Human-readable label per kind (used in buttons, notifications, status).
     */
    public static function label(string $kind): string
    {
        return match ($kind) {
            BufferAccount::PRODUCT_JASA_PENGUKURAN => 'Jasa Pengukuran Ulang Tanah',
            BufferAccount::PRODUCT_PATOK_BPN => 'Jual Patok Tanah',
            BufferAccount::PRODUCT_JASA_KONTRAKTOR => 'Jasa Kontraktor',
            BufferAccount::PRODUCT_SOSMED_KOS => 'Sosmed Kos',
            BufferAccount::PRODUCT_JASA_DRONE => 'Jasa Drone',
            BufferAccount::PRODUCT_MASTER_CPNS => 'Master CPNS',
            BufferAccount::PRODUCT_LELANG => 'Lelang',
            BufferAccount::PRODUCT_LOKER_GIANYAR => 'Loker Gianyar',
            default => $kind,
        };
    }

    /**
     * Centre overlay block for a Sosmed Kos reel. Unlike the other products the
     * copy is per-kos (the kos name comes from the pasted JSON), so it has its
     * own builder instead of a fixed entry in overlayLines().
     *
     * @return array<int, string>
     */
    public static function kosOverlayLines(string $kosName, ?string $whatsappNumber = null): array
    {
        $lines = [
            trim($kosName) ?: 'Kost',
            'Disewakan Kamar Kost',
            self::SERVICE_AREA,
        ];

        $whatsapp = trim((string) ($whatsappNumber ?? ''));
        if ($whatsapp !== '') {
            $lines[] = 'WA '.$whatsapp;
        }

        return $lines;
    }

    /**
     * Post caption for a Sosmed Kos reel — written to convert, naming the kos
     * pulled from the pasted JSON.
     */
    public static function kosCaption(string $kosName, ?string $whatsappNumber = null): string
    {
        $kosName = trim($kosName) ?: 'Kost';
        $whatsapp = trim((string) ($whatsappNumber ?? ''));

        $sections = [
            '🏠 '.$kosName,
            'Cari kost nyaman & strategis di Gianyar? '.$kosName.' siap huni — cocok untuk kerja, kuliah, atau keluarga kecil.',
            "✅ Kamar bersih & terawat\n✅ Lokasi strategis\n✅ Harga bersahabat",
            '📍 '.self::SERVICE_AREA,
            'Kamar terbatas — tanya ketersediaan sekarang.',
        ];

        if ($whatsapp !== '') {
            $sections[] = 'WA '.$whatsapp;
        }

        // Blank line between every content line for readable spacing — see
        // CaptionFormatter.
        return CaptionFormatter::spaced(implode("\n", $sections));
    }

    /**
     * Centre overlay block for the reel, in render order.
     *
     * @return array<int, string>
     */
    public static function overlayLines(string $kind, ?string $whatsappNumber = null): array
    {
        $lines = match ($kind) {
            BufferAccount::PRODUCT_JASA_PENGUKURAN => [
                'Jasa Pengukuran Ulang Tanah',
                'Pastikan ukuran tanah yang mau anda beli sesuai dengan yg tertera di sertifikat sebelum transaksi',
                'Mulai dari 3 Juta',
                self::SERVICE_AREA,
            ],
            BufferAccount::PRODUCT_PATOK_BPN => [
                'Jual Patok Tanah',
                'Harga 30rb per patok',
                self::SERVICE_AREA,
            ],
            BufferAccount::PRODUCT_JASA_KONTRAKTOR => [
                'Jasa Kontraktor Bali',
                'Bangun & Renovasi Rumah, Villa, Kos, Ruko',
                'Konsultasi dan Estimasi Biaya',
                self::SERVICE_AREA,
            ],
            BufferAccount::PRODUCT_JASA_DRONE => [
                'Jasa Foto & Video Drone Properti',
                'Tanah, Rumah, Villa, Hotel, Kos, Ruko & Kavling',
                'Gianyar & Seluruh Bali',
            ],
            default => [],
        };

        $whatsapp = trim((string) ($whatsappNumber ?? ''));
        if ($whatsapp !== '') {
            $lines[] = 'WA '.$whatsapp;
        }

        return $lines;
    }

    /**
     * Post caption — written to convert, not just to describe the product.
     */
    public static function caption(string $kind, ?string $whatsappNumber = null): string
    {
        $whatsapp = trim((string) ($whatsappNumber ?? ''));

        $sections = match ($kind) {
            BufferAccount::PRODUCT_JASA_PENGUKURAN => [
                'Jasa Pengukuran Ulang Tanah 📐',
                'Mau beli tanah? Pastikan dulu luas & batasnya benar-benar sesuai sertifikat SEBELUM transaksi. Salah ukur = rugi puluhan juta.',
                "✅ Hasil akurat, batas jelas, anti sengketa\n✅ Mulai dari Rp3 Juta",
                '📍 '.self::SERVICE_AREA,
                'Lebih tenang sebelum bayar. Konsultasi dulu, gratis.',
            ],
            BufferAccount::PRODUCT_PATOK_BPN => [
                'Jual Patok Tanah 🪧',
                'Patok batas tanah — kuat, tahan lama, dan menandai batas lahan Anda dengan jelas. Cocok untuk kavling, kebun, dan tanah pribadi.',
                "✅ Harga hanya Rp30.000 per patok\n✅ Bisa pesan banyak untuk patok keliling lahan",
                '📍 '.self::SERVICE_AREA,
                'Pesan sekarang sebelum batas tanah Anda jadi masalah.',
            ],
            BufferAccount::PRODUCT_JASA_KONTRAKTOR => [
                'Jasa Kontraktor Bali 🏗️',
                'Mau membangun atau merenovasi rumah, villa, kos, maupun ruko? Kami siap membantu dari perencanaan sampai pengerjaan.',
                "✅ Bangun baru & renovasi\n✅ Pengerjaan rapi dan transparan\n✅ Konsultasi serta estimasi biaya",
                '📍 '.self::SERVICE_AREA,
                'Konsultasikan kebutuhan proyek Anda sekarang.',
            ],
            BufferAccount::PRODUCT_JASA_DRONE => [
                'Jasa Foto & Video Drone Properti Gianyar Bali 🚁',
                'Butuh foto drone dan video drone untuk menjual atau menyewakan tanah, rumah, villa, hotel, kos, ruko, kavling, atau lahan di Bali?',
                'Kami membantu membuat visual udara properti yang menarik dan profesional agar listing lebih menonjol serta lebih mudah menarik calon pembeli atau penyewa.',
                "✅ Foto udara untuk listing properti\n✅ Video drone vertikal untuk Instagram, TikTok & Reels\n✅ Cocok untuk jual atau sewa tanah, rumah, villa, hotel, kos, ruko & kavling\n✅ Melayani Gianyar, Ubud dan seluruh Bali",
                'Konsultasikan lokasi dan kebutuhan foto atau video drone properti Anda sekarang.',
                '#JasaDroneBali #JasaDroneGianyar #FotoDroneProperti #VideoDroneProperti #PropertiBali #JualTanahBali #JualRumahBali #VillaBali',
            ],
            BufferAccount::PRODUCT_MASTER_CPNS => [
                'Ada yang bisa bantu jawab soal SKD CPNS ini? mastercpns.com',
                '#MasterCPNS #CPNS #SKDCPNS #TesCPNS #BelajarCPNS',
            ],
            default => [],
        };

        if ($whatsapp !== '') {
            $sections[] = 'WA '.$whatsapp;
        }

        // Blank line between every content line for readable spacing — see
        // CaptionFormatter.
        return CaptionFormatter::spaced(implode("\n", $sections));
    }
}
