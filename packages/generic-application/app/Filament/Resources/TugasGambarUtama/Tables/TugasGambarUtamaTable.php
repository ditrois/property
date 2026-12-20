<?php

namespace App\Filament\Resources\TugasGambarUtama\Tables;

use App\Filament\Resources\Properties\PropertyResource;
use App\Models\Property;
use Filament\Actions\Action;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TugasGambarUtamaTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('current_cover')
                    ->label('Sekarang')
                    ->state(fn (Property $record): ?string => $record->coverImagePath()
                        ? property_image_url($record->coverImagePath(), 480, 75, 'contain')
                        : null)
                    ->height(140)
                    ->width(140)
                                                                                
                                                                                  
                    ->extraImgAttributes(['style' => 'object-fit:contain;background:#f3f4f6;border-radius:8px']),

                TextColumn::make('title')
                    ->label('Properti')
                    ->searchable()
                    ->wrap()
                    ->description(fn (Property $record): string => trim(implode(' • ', array_filter([
                        $record->type,
                        $record->location?->full_path,
                    ])))),

                TextColumn::make('lister.name')
                    ->label('Lister')
                    ->toggleable(),

                TextColumn::make('photo_count')
                    ->label('Jumlah Foto')
                    ->state(fn (Property $record): int => count((array) ($record->photos ?? []))
                        + count((array) ($record->photo_denah ?? [])))
                    ->alignCenter()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->since()
                    ->sortable()
                    ->toggleable(),
            ])
            ->recordActions([
                                                                                 
                                                                             
                                           
                Action::make('pickPrimaryImage')
                    ->label('Pilih Gambar Utama')
                    ->icon('heroicon-o-photo')
                    ->button()
                    ->modalHeading(fn (Property $record): string => 'Gambar Utama — '.$record->title)
                    ->modalDescription('Klik salah satu gambar untuk menjadikannya gambar utama. Gambar ditampilkan utuh, tidak dipotong.')
                    ->modalWidth('5xl')
                    ->modalContent(fn (Property $record) => view(
                        'filament.modals.pick-primary-image',
                        ['record' => $record],
                    ))
                                                                                  
                                 
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),

                Action::make('openProperty')
                    ->label('Buka')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(fn (Property $record): string => PropertyResource::canEdit($record)
                        ? PropertyResource::getUrl('edit', ['record' => $record])
                        : PropertyResource::getUrl('view', ['record' => $record]))
                    ->openUrlInNewTab(),
            ])
            ->emptyStateHeading('Semua properti published sudah punya gambar utama')
            ->emptyStateDescription('Properti tanpa foto sama sekali tidak muncul di sini — lengkapi fotonya lewat Tugas Lengkapi Listing dulu.')
            ->emptyStateIcon('heroicon-o-check-circle');
    }
}
