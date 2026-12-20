<?php

namespace App\Filament\Resources\TugasLengkapiLelang;

use App\Filament\Resources\TugasLengkapiLelang\Pages\ListTugasLengkapiLelang;
use App\Filament\Resources\TugasLengkapiLelang\Tables\TugasLengkapiLelangTable;
use App\Models\Auction;
use App\Services\Lelang\AuctionSelector;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

   
                                                                        
  
                                                                                 
                                                                               
                         
   
class TugasLengkapiLelangResource extends Resource
{
    protected static ?string $model = Auction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Tugas Lengkapi Lot';

    protected static ?string $modelLabel = 'Lot Lelang';

    protected static ?string $pluralModelLabel = 'Tugas Lengkapi Lot';

    protected static ?string $slug = 'tugas-lengkapi-lot-lelang';

    public static function getNavigationGroup(): ?string
    {
        return 'Lelang';
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

                                                                            
    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

       
                                                      
      
                                                                             
                                                                              
                                                                              
                                                                           
       
    public static function incompleteQuery(): Builder
    {
        return (new AuctionSelector)->orderedResearchQuery()->where('detail_incomplete', true);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = self::incompleteQuery()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return TugasLengkapiLelangTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTugasLengkapiLelang::route('/'),
        ];
    }
}
