<?php

namespace App\Services\SalesCars;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use RuntimeException;
/** Public read-only HTML/XML adapter. No WordPress credentials or private API. */
class WillyMobilindoSource
{
    public const BASE = 'https://willymobilindo.my.id';
    public const SITEMAP = self::BASE . '/vehica_car-sitemap.xml';
    private ?float $started = null;
    public function fetch(): array
    {
        $this->started = microtime(true);
        try {
            $urls = $this->sitemap($this->get(self::SITEMAP));
            $units = [];
            foreach ($urls as $url) {
                $unit = $this->detail($this->get($url), $url);
                if (isset($units[$unit['source_id']])) {
                    throw new RuntimeException('Duplicate dealer unit IDs; no inventory may be applied.');
                }
                $units[$unit['source_id']] = $unit;
            }
            if ($urls !== $this->sitemap($this->get(self::SITEMAP))) {
                throw new RuntimeException('Dealer catalogue changed while reading; no partial import.');
            }
            return ['units' => array_values($units), 'receipt' => ['adapter' => 'willy-public-sitemap-detail-v1', 'discovery' => self::SITEMAP, 'count' => count($units), 'url_hash' => hash('sha256', json_encode($urls, JSON_THROW_ON_ERROR)), 'coverage' => 'All validated public sitemap details; not a guarantee of dealer stock or unpublished/unindexed units.']];
        } finally {
            $this->started = null;
        }
    }
    public function sitemap(string $xml): array
    {
        if (str_contains(strtoupper($xml), '<!DOCTYPE') || str_contains(strtoupper($xml), '<!ENTITY')) {
            throw new RuntimeException('Unsafe source XML.');
        }
        $doc = new DOMDocument();
        $old = libxml_use_internal_errors(true);
        try {
            $loaded = $doc->loadXML($xml, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($old);
        }
        if (!$loaded || $doc->documentElement?->localName !== 'urlset') {
            throw new RuntimeException('Dealer sitemap is not a complete URL set.');
        }
        $urls = [];
        foreach ((new DOMXPath($doc))->query('/*[local-name()="urlset"]/*[local-name()="url"]/*[local-name()="loc"]') as $node) {
            $url = trim($node->textContent);
            if ($url === self::BASE . '/search/') {
                continue;
            }
            $this->listingUrl($url);
            if (in_array($url, $urls, true)) {
                throw new RuntimeException('Repeated sitemap URL.');
            }
            $urls[] = $url;
        }
        if ($urls === [] || count($urls) > 300) {
            throw new RuntimeException('Empty or oversized dealer sitemap; no inventory changes.');
        }
        sort($urls);
        return $urls;
    }
    public function detail(string $html, string $url): array
    {
        $this->listingUrl($url);
        $doc = new DOMDocument();
        $old = libxml_use_internal_errors(true);
        try {
            $loaded = $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($old);
        }
        if (!$loaded) {
            throw new RuntimeException('Invalid unit HTML.');
        }
        $x = new DOMXPath($doc);
        $canonicals = $x->query('//link[@rel="canonical"]/@href');
        if ($canonicals->length !== 1 || $canonicals->item(0)->nodeValue !== $url) {
            throw new RuntimeException('Unit canonical URL does not match its source identity.');
        }
        $names = $this->texts($x, '//*[contains(concat(" ",normalize-space(@class)," ")," vehica-car-name ")]');
        $prices = $this->texts($x, '//*[contains(concat(" ",normalize-space(@class)," ")," vehica-car-price ")]');
        // The generic headline is deliberately NOT assumed to be a cash price.
        if (count($names) !== 1 || count($prices) !== 1 || mb_strlen($names[0]) > 250) {
            throw new RuntimeException('Missing or conflicting unit title/headline price.');
        }
        $attributes = [];
        foreach ($x->query('//*[contains(concat(" ",normalize-space(@class)," ")," vehica-car-attributes__name ")]') as $node) {
            $label = trim(rtrim(trim($node->textContent), ':'));
            $value = trim(preg_replace('/\s+/u', ' ', $node->nextElementSibling?->textContent ?? ''));
            if ($label === '' || $value === '' || isset($attributes[$label]) && $attributes[$label] !== $value) {
                throw new RuntimeException('Conflicting/missing unit attribute.');
            }
            $attributes[$label] = $value;
        }
        ksort($attributes);
        $ids = [];
        foreach ($x->query('//*[not(self::script or self::style) and not(*)]') as $node) {
            if (preg_match('/\bOffer ID\s*#([1-9][0-9]*)\b/i', $node->textContent, $m)) {
                $ids[$m[1]] = true;
            }
        }
        if (count($ids) !== 1) {
            throw new RuntimeException('Exact public Offer ID is missing or ambiguous.');
        }
        $photos = [];
        $emptySlots = 0;
        foreach ($x->query('//*[contains(concat(" ",normalize-space(@class)," ")," vehica-gallery-main ")]//*[@data-index and @data-src]') as $node) {
            $photo = $node->getAttribute('data-src');
            // Vehica emits explicit zero-dimension empty placeholder slots.
            // Record their absence; never substitute a thumbnail/another car.
            if ($photo === '' && $node->getAttribute('data-width') === '0' && $node->getAttribute('data-height') === '0') {
                $emptySlots++;
                continue;
            }
            if (!preg_match('#^https://willymobilindo\.my\.id/wp-content/uploads/[A-Za-z0-9_./%-]+\.(?:jpe?g|png|webp)$#i', $photo) || str_contains(rawurldecode($photo), '..')) {
                throw new RuntimeException('Unsafe unit photo URL.');
            }
            $photos[] = $photo;
        }
        $photos = array_values(array_unique($photos));
        if ($photos === [] || count($photos) > 100) {
            throw new RuntimeException('Authentic unit gallery is missing or oversized.');
        }
        $videos = [];
        foreach ($x->query('//iframe[@src]') as $node) {
            $video = $node->getAttribute('src');
            if (preg_match('#^https://(?:www\.)?(?:youtube\.com/embed/|player\.vimeo\.com/video/)[A-Za-z0-9_-]+(?:\?[A-Za-z0-9_=&%-]+)?$#', $video)) {
                $videos[] = $video;
            }
        }
        return ['source_id' => (string) array_key_first($ids), 'source_url' => $url, 'title' => $names[0], 'headline_price' => $this->money($prices[0]), 'cash_price' => isset($attributes['Harga Cash']) ? $this->money($attributes['Harga Cash']) : null, 'credit_price' => isset($attributes['Harga Kredit']) ? $this->money($attributes['Harga Kredit']) : null, 'deposit' => isset($attributes['Deposit']) ? $this->money($attributes['Deposit']) : null, 'instalment' => isset($attributes['Angsuran']) ? $this->money($attributes['Angsuran']) : null, 'tenor' => $attributes['Tenor'] ?? null, 'attributes' => $attributes, 'photos' => $photos, 'unavailable_photo_slots' => $emptySlots, 'videos' => array_values(array_unique($videos))];
    }
    private function texts(DOMXPath $x, string $query): array
    {
        $values = [];
        foreach ($x->query($query) as $node) {
            $value = trim(preg_replace('/\s+/u', ' ', $node->textContent));
            if ($value !== '') {
                $values[] = $value;
            }
        }
        return array_values(array_unique($values));
    }
    private function money(string $value): int
    {
        if (!preg_match('/^Rp\s*[1-9][0-9]*(?:[.,][0-9]{3})*$/', $value)) {
            throw new RuntimeException('Ambiguous source price.');
        }
        $amount = (int) preg_replace('/\D/', '', $value);
        if ($amount < 1 || $amount > 1000000000000) {
            throw new RuntimeException('Invalid source amount.');
        }
        return $amount;
    }
    private function listingUrl(string $url): void
    {
        if (!preg_match('#^https://willymobilindo\.my\.id/listing/[a-z0-9-]+/$#', $url)) {
            throw new RuntimeException('Source listing URL is outside the exact public dealer.');
        }
    }
    private function get(string $url): string
    {
        $remaining = 120 - (microtime(true) - ($this->started ?? microtime(true)));
        if ($remaining < 1) {
            throw new RuntimeException('Source read deadline exceeded; no partial import.');
        }
        $response = Http::withHeaders(['User-Agent' => \App\Support\RuntimePolicy::text('extension.texts.T_778c7cff16c824438509e3bb')])->connectTimeout(5)->timeout(min(15, $remaining))->withOptions(['allow_redirects' => false])->get($url);
        $body = $response->body();
        if (!$response->successful() || strlen($body) > 4 * 1024 * 1024) {
            throw new RuntimeException('Dealer source unavailable or oversized; no partial import.');
        }
        return $body;
    }
}
