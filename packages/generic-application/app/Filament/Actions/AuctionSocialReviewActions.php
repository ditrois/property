<?php

namespace App\Filament\Actions;

use App\Models\Auction;
use App\Services\Lelang\AuctionSocialApproval;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;

class AuctionSocialReviewActions
{
    public static function all(): array
    {
        return array_map(fn ($decision, $label) => Action::make('social_'.$decision)
            ->label($label)->color($decision === 'approved' ? 'success' : ($decision === 'blocked' ? 'danger' : 'gray'))
            ->tooltip(match ($decision) {
                'approved' => 'Izinkan posting jika syarat lainnya terpenuhi.',
                'blocked' => \App\Support\RuntimePolicy::text('texts.setting_0331'),
                default => 'Tahan posting dan minta verifikasi ulang.',
            })
            ->visible(fn () => auth()->user()?->role === 'Admin')
            ->authorize(fn () => auth()->user()?->role === 'Admin')
                                                                                                           
            ->alpineClickHandler(fn (Action $action, Auction $record): string => '$wire.mountAction('.Js::from($action->getName()).', '.Js::from(['fingerprint' => $record->socialApprovalFingerprint()]).', '.Js::from($action->getContext()).')')
            ->action(function (Auction $record, array $arguments, AuctionSocialApproval $approval) use ($decision) {
                try {
                    $approval->decide($record, auth()->user(), $decision, (string) ($arguments['fingerprint'] ?? ''), $decision === 'blocked' ? \App\Support\RuntimePolicy::text('texts.setting_0441') : null);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Keputusan belum disimpan')
                        ->body(collect($exception->errors())->flatten()->first())->send();

                    return;
                }
                $record->refresh();
                Notification::make()->success()->title('Keputusan verifikasi disimpan')
                    ->body($decision === 'approved' ? 'Lot dapat dipilih bila syarat lain terpenuhi.' : 'Posting baru ditahan. Status pembatalan antrean dapat dilihat di detail lot.')->send();
            }), ['approved', 'blocked', 'pending'], ['Izinkan Posting', \App\Support\RuntimePolicy::text('texts.setting_0088'), 'Tahan']);
    }
}
