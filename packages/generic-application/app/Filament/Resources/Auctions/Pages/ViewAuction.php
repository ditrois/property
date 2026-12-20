<?php

namespace App\Filament\Resources\Auctions\Pages;

use App\Filament\Actions\AuctionSocialReviewActions;
use App\Filament\Resources\AuctionDeals\AuctionDealResource;
use App\Filament\Resources\Auctions\AuctionResource;
use App\Models\Auction;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewAuction extends ViewRecord
{
    protected static string $resource = AuctionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...AuctionSocialReviewActions::all(),
            EditAction::make()->visible(fn () => auth()->user()?->role === 'Admin'),
            Action::make('openOnLelang')
                ->label('Buka di lelang.go.id')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => $this->record->detail_url, shouldOpenInNewTab: true)
                ->visible(fn () => filled($this->record->detail_url)),
            Action::make('createDeal')
                ->label('Buat Deal')
                ->icon('heroicon-o-document-plus')
                ->color('primary')
                ->visible(fn () => $this->record->status === Auction::STATUS_ACTIVE)
                ->url(fn () => AuctionDealResource::getUrl('create', ['auction_id' => $this->record->id])),
        ];
    }
}
