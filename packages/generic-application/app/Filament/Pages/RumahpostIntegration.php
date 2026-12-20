<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Properties\PropertyResource;
use App\Jobs\SyncPropertiesToRumahpost;
use App\Models\Property;
use App\Models\RumahpostConnection;
use App\Services\Rumahpost\RumahpostConfig;
use App\Services\Rumahpost\RumahpostConnectionManager;
use App\Services\Rumahpost\RumahpostRanking;
use App\Services\Rumahpost\RumahpostSyncSet;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

   
                                           
  
                                                                           
                                        
   
class RumahpostIntegration extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

    protected static ?string $navigationLabel = 'Sinkronisasi RumahPost';

    protected static ?string $title = 'Sinkronisasi RumahPost';

    protected static ?string $slug = 'rumahpost';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.rumahpost-integration';

       
                                                                                 
                                                                   
       
    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Social Media Manager', 'Promotor'], true);
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Properti';
    }

    public function mount(): void
    {
        if (session('success')) {
            Notification::make()->title(session('success'))->success()->send();
        }
        if (session('error')) {
            Notification::make()->title(session('error'))->danger()->send();
        }
    }

    public function getConnectionProperty(): ?RumahpostConnection
    {
        return RumahpostConnection::query()->where('user_id', auth()->id())->first();
    }

    public function getIsConfiguredProperty(): bool
    {
        return RumahpostConfig::enabled();
    }

    public function getConnectUrlProperty(): string
    {
        return route('oauth.rumahpost.redirect');
    }

       
                                                                              
                                                                        
      
                                                                             
                                
      
                                                                                                                                              
       
    public function getSyncSnapshotProperty(): array
    {
        return $this->snapshotCache ??= app(RumahpostSyncSet::class)->full();
    }

       
                                                                                
                                                                             
                       
      
                                     
       
    protected ?array $snapshotCache = null;

       
                                                                             
                                            
      
                                               
       
    public function getRankedRowsProperty(): array
    {
        $quota = $this->getConnectionProperty()?->quota() ?? 0;
        $properties = $this->getSyncSnapshotProperty()['properties'];

                                                                                
                                                              
        $titles = Property::query()
            ->whereIn('id', array_map(static fn (array $row) => (int) $row['sourcePropertyId'], array_slice($properties, 0, 50)))
            ->pluck('title', 'id');

        $rows = [];

        foreach (array_slice($properties, 0, 50) as $index => $row) {
            $rows[] = [
                'rank' => $index + 1,
                'id' => $row['sourcePropertyId'],
                'title' => $titles[(int) $row['sourcePropertyId']] ?? '(tanpa judul)',
                'reason' => RumahpostRanking::reason($row),
                'withinQuota' => $index < $quota,
            ];
        }

        return $rows;
    }

       
                                                                             
      
                                                                               
                                                                                
                                       
      
                                                                               
                                                                                
                                                                            
                                                      
      
                                                                                                         
       
    public function getRejectedRowsProperty(): array
    {
        $connection = $this->getConnectionProperty();

        $rejected = $connection?->last_rejected ?: $this->getSyncSnapshotProperty()['rejected'];

        if ($rejected === []) {
            return [];
        }

        $ids = array_map(static fn (array $row) => (int) ($row['sourcePropertyId'] ?? 0), $rejected);

                                                                                  
                                                                 
        $properties = Property::query()->withTrashed()->whereIn('id', $ids)->get()->keyBy('id');

        $rows = [];

        foreach ($rejected as $row) {
            $id = (string) ($row['sourcePropertyId'] ?? '');
            $property = $properties[(int) $id] ?? null;

            $rows[] = [
                'id' => $id,
                'title' => $property?->title,
                'reason' => (string) ($row['reason'] ?? ''),
                                                                                  
                'url' => $property === null ? null : $this->propertyUrl($property),
                                                                               
                                                                              
                                                                             
                                         
                'trashed' => (bool) $property?->trashed(),
            ];
        }

        return $rows;
    }

    private function propertyUrl(Property $property): ?string
    {
        if (PropertyResource::canEdit($property)) {
            return PropertyResource::getUrl('edit', ['record' => $property]);
        }

        if (PropertyResource::canView($property)) {
            return PropertyResource::getUrl('view', ['record' => $property]);
        }

        return null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('connect')
                ->label('Hubungkan akun RumahPost')
                ->icon('heroicon-o-link')
                ->color('primary')
                ->url(fn (): string => $this->getConnectUrlProperty())
                ->visible(fn (): bool => $this->getIsConfiguredProperty() && $this->getConnectionProperty() === null),

            Action::make('resync')
                ->label('Sinkronkan ulang')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Sinkronkan ulang seluruh properti eligible')
                ->modalDescription('Mengirim ulang seluruh himpunan eligible ke RumahPost. Iklan yang tidak ada di kiriman ini akan diarsipkan di RumahPost — riwayat postingnya tetap utuh.')
                ->modalSubmitActionLabel('Sinkronkan')
                ->visible(fn (): bool => $this->getConnectionProperty() !== null)
                ->action(function (): void {
                    SyncPropertiesToRumahpost::dispatch($this->getConnectionProperty()->id, 'full');

                    Notification::make()
                        ->title('Sinkronisasi diantrekan')
                        ->body('Hasilnya muncul di halaman ini setelah selesai diproses.')
                        ->success()
                        ->send();
                }),

            Action::make('disconnect')
                ->label('Putuskan koneksi')
                ->icon('heroicon-o-x-mark')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Putuskan koneksi RumahPost')
                ->modalDescription('Token dicabut dan seluruh iklan hasil sinkronisasi diarsipkan di RumahPost. Iklan tidak dihapus, jadi riwayat postingnya tetap tersimpan.')
                ->modalSubmitActionLabel('Putuskan')
                ->visible(fn (): bool => $this->getConnectionProperty() !== null)
                ->action(function (RumahpostConnectionManager $manager): void {
                    $manager->disconnect($this->getConnectionProperty());

                    Notification::make()
                        ->title('Koneksi RumahPost diputuskan')
                        ->success()
                        ->send();
                }),
        ];
    }
}
