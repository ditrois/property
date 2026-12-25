<?php

declare(strict_types=1);

use App\Services\SeratusArt\SeratusProductRepository;

function base_path(string $path): string
{
    return $GLOBALS['catalogueState'].'/'.$path;
}

function public_path(string $path): string
{
    return base_path('public/'.$path);
}

$catalogueState = realpath($argv[1] ?? '');
if (PHP_SAPI !== 'cli' || $catalogueState === false || scandir($catalogueState) !== ['.', '..']) {
    throw new RuntimeException('Empty isolated catalogue fixture directory required');
}

require __DIR__.'/../app/Services/SeratusArt/SeratusProduct.php';
require __DIR__.'/../app/Services/SeratusArt/SeratusProductRepository.php';

$catalogue = new SeratusProductRepository;
$codes = static fn (SeratusProductRepository $repository): array => array_map(static fn ($item) => $item->kode, $repository->all());
$check = static function (array $actual, array $expected): void {
    if ($actual !== $expected) {
        throw new RuntimeException('Catalogue did not return the expected synthetic records');
    }
};
$fixture = static fn (string $code): string => json_encode([['kode' => $code, 'nama' => 'Synthetic product', 'gambar' => ['https://example.invalid/photo.jpg']]], JSON_THROW_ON_ERROR);
$check($codes($catalogue), []);
mkdir(public_path(''), 0700);
file_put_contents(public_path('seratus_products.json'), $fixture('LEGACY'));
$check($codes($catalogue), ['LEGACY']);
mkdir(base_path('.github/data'), 0700, true);
$private = base_path('.github/data/seratus_products.json');
file_put_contents($private, $fixture('PRIVATE'));
$check($codes($catalogue), ['PRIVATE']);
$check($codes(new SeratusProductRepository(public_path('seratus_products.json'))), ['LEGACY']);
file_put_contents($private, 'invalid');
$check($codes($catalogue), []);
unlink($private);
symlink(public_path('seratus_products.json'), $private);
$check($codes($catalogue), []);

echo "6 synthetic catalogue checks passed; no publication or network access\n";
