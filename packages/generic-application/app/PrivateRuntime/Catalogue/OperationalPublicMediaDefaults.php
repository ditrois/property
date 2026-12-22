<?php

namespace App\PrivateRuntime\Catalogue;

use App\Contracts\PublicMediaDefaults;

final class OperationalPublicMediaDefaults implements PublicMediaDefaults
{
    public function contractorImages(): array
    {
        return array_map(fn (int $i): string => asset('products/jasa-kontraktor/'.sprintf('%02d.jpg', $i)), range(2, 11));
    }

    public function patokDirectory(): ?string
    {
        return public_path('products/patok');
    }

    public function backgroundMusicPath(): ?string
    {
        return public_path('starostin-real-estate-property-hotel-background-music-261850.mp3');
    }
}
