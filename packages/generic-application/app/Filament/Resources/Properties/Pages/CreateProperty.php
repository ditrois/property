<?php

namespace App\Filament\Resources\Properties\Pages;

use App\Filament\Resources\Properties\PropertyResource;
use App\Support\PropertyPrimaryImage;
use Filament\Resources\Pages\CreateRecord;

class CreateProperty extends CreateRecord
{
    protected static string $resource = PropertyResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (auth()->user()?->role === 'Promotor') {
            unset($data['link_gmaps_share']);
        }

        $data = PropertyPrimaryImage::applySelection($data);

                                                                           
                                                     
        if (auth()->user()?->role !== 'Admin') {
            $data['status'] = 'Draft';
            $data['verified_at'] = null;
        }

        return $data;
    }
}
