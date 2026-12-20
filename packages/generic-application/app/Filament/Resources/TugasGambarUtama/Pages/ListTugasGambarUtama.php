<?php

namespace App\Filament\Resources\TugasGambarUtama\Pages;

use App\Filament\Resources\Properties\PropertyResource;
use App\Filament\Resources\TugasGambarUtama\TugasGambarUtamaResource;
use App\Models\Property;
use App\Support\PropertyPrimaryImage;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListTugasGambarUtama extends ListRecords
{
    protected static string $resource = TugasGambarUtamaResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

       
                                                                              
                                                                  
       
    protected function getTableQuery(): ?Builder
    {
        return TugasGambarUtamaResource::pendingQuery();
    }

       
                                                           
      
                                                                            
                                                                              
                                                                             
                                                                                
                      
       
    public function setPrimaryImage(int $property, string $path): void
    {
        $record = Property::query()->findOrFail($property);

        abort_unless(PropertyResource::canEdit($record), 403);

                                                                                
                                                                               
                                                                
        $allowed = array_column(PropertyPrimaryImage::gridItems($record), 'path');

        if (! in_array($path, $allowed, true)) {
            Notification::make()
                ->title('Gambar itu bukan milik properti ini')
                ->danger()
                ->send();

            return;
        }

        $record->update(['primary_image' => $path]);

        Notification::make()
            ->title('Gambar utama disimpan')
            ->body($record->title)
            ->success()
            ->send();

        $this->dispatch('close-modal', id: "{$this->getId()}-action");
    }
}
