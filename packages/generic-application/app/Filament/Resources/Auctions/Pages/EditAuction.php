<?php

namespace App\Filament\Resources\Auctions\Pages;

use App\Filament\Resources\Auctions\AuctionResource;
use App\Models\Auction;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAuction extends EditRecord
{
    protected static string $resource = AuctionResource::class;

                                                                                     
    protected bool $detachedOnThisSave = false;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

       
                                                                          
                               
      
                                                                              
                                                                              
                                                                                 
                                                                           
              
      
                                                                                
                                                                             
                                                                                
                                                                                
                                                                               
                                                    
      
                                                                              
                                                                            
                                              
       
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->fill($data);

        $upstreamDirty = array_diff(array_keys($record->getDirty()), Auction::LOCAL_COLUMNS);

        if ($record->source === Auction::SOURCE_UPSTREAM && $upstreamDirty !== []) {
            $record->source = Auction::SOURCE_MANUAL;
            $this->detachedOnThisSave = true;
        }

        $record->save();

        return $record;
    }

    protected function afterSave(): void
    {
        if (! $this->detachedOnThisSave) {
            return;
        }

        Notification::make()
            ->title('Lot ini sekarang dikelola manual')
            ->body('Karena Anda mengubahnya, sinkronisasi lelang.go.id tidak akan menimpa lot ini lagi. Perubahan dari upstream juga tidak lagi masuk.')
            ->warning()
            ->persistent()
            ->send();
    }
}
