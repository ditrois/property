<?php

namespace App\Filament\Resources\Properties\Components;

use App\Models\People;
use Filament\Schemas\Components\Section as InfolistSection;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;

class RelatedPeople
{
    public static function make(): array
    {
        return [
            InfolistSection::make('Orang Terkait')
                ->schema([
                    ViewEntry::make('people')
                        ->view('filament.infolists.components.related-people')
                        ->hiddenLabel(),
                ])
                ->columnSpanFull(),
        ];
    }
}
