<?php

namespace App\Filament\Resources\TugasGambarUtama;

use App\Filament\Resources\TugasGambarUtama\Pages\ListTugasGambarUtama;
use App\Filament\Resources\TugasGambarUtama\Tables\TugasGambarUtamaTable;
use App\Models\Property;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

   
                                                                      
  
                                                                              
                                                                           
                                                                              
                                                                             
                                                              
   
class TugasGambarUtamaResource extends Resource
{
    protected static ?string $model = Property::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?string $navigationLabel = 'Tugas Gambar Utama';

    protected static ?string $modelLabel = 'Tugas Gambar Utama';

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationGroup(): ?string
    {
        return 'Tugas Saya';
    }

    public static function getNavigationSort(): ?int
    {
        return 4;
    }

       
                                                                           
      
                                                                               
                                                                                
                                                                   
       
    public static function pendingQuery(): Builder
    {
        return Property::query()
            ->where('status', 'Published')
            ->where(function (Builder $query) {
                $query->whereNull('primary_image')
                    ->orWhere('primary_image', '');
            })
            ->where(function (Builder $query) {
                $query->whereJsonLength('photos', '>', 0)
                    ->orWhereJsonLength('photo_denah', '>', 0);
            })
            ->when(
                auth()->user()?->role === 'Promotor',
                                                                                
                                                                               
                                    
                fn (Builder $query) => $query->where('property_lister_id', auth()->id()),
            );
    }

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Promotor'], true);
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        if (! self::canAccess()) {
            return null;
        }

        $count = self::pendingQuery()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return TugasGambarUtamaTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTugasGambarUtama::route('/'),
        ];
    }
}
