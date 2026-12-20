<?php

namespace App\Filament\Resources\TugasLengkapiLelang\Pages;

use App\Filament\Resources\TugasLengkapiLelang\TugasLengkapiLelangResource;
use Filament\Resources\Pages\ListRecords;

class ListTugasLengkapiLelang extends ListRecords
{
    protected static string $resource = TugasLengkapiLelangResource::class;

                                                                 
    protected function getHeaderActions(): array
    {
        return [];
    }
}
