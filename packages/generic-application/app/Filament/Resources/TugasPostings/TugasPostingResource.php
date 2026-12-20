<?php

namespace App\Filament\Resources\TugasPostings;

use App\Filament\Resources\TugasPostings\Pages\ListTugasPostings;
use App\Models\Property;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TugasPostingResource extends Resource
{
    protected static ?string $model = Property::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';
    protected static ?string $navigationLabel = 'Tugas Posting';
    protected static ?string $modelLabel = 'Tugas Posting';

    public static function getNavigationGroup(): ?string
    {
        return 'Tugas Saya';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    public static function canAccess(): bool
    {
        return auth()->user() !== null;
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Resources\TugasPostings\Tables\TugasPostingsTable::configure($table);
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();

        if (! $user || $user->role === 'Admin') {
            return null;
        }

        $remaining = static::getEloquentQuery()->count();

        return $remaining > 0 ? (string) $remaining : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->where('status', 'Published');

        $userId = static::getQueueUserId();

        if ($userId !== null) {
            static::applyPriorityQuotaFilter($query, $userId);

            $query->withCount(['socialMediaPosts as user_post_count' => function ($q) use ($userId) {
                $q->where('created_by', $userId);
            }]);

                                                                                
            static::applyPriorityOrder($query);
            $query->orderByRaw('CASE WHEN user_post_count = 0 THEN 0 ELSE 1 END')
                ->orderBy('harga_global', 'asc');
        } else {
                                                                          
                                                                          
                                                                   
            $query->whereDoesntHave('socialMediaPosts', function ($q) {
                $q->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);
            });

            $query->withCount(['socialMediaPosts as post_count']);

            static::applyPriorityOrder($query);
            $query->orderByRaw('CASE WHEN post_count = 0 THEN 0 ELSE 1 END')
                ->orderBy('harga_global', 'asc');
        }

        return $query;
    }

       
                                                                     
                                                                          
                                                                        
                                    
       
    protected static function applyPriorityOrder(Builder $query): void
    {
        $query->orderByRaw(
            'CASE priority WHEN ? THEN 1 WHEN ? THEN 2 WHEN ? THEN 3 WHEN ? THEN 4 ELSE 5 END',
            [
                Property::PRIORITY_HIGH,
                Property::PRIORITY_PAID_ENDORSE,
                Property::PRIORITY_MEDIUM,
                Property::PRIORITY_LOW,
            ],
        );
    }

       
                                  
                                                                        
                                                                           
                      
       
    public static function getQueueUserId(): ?int
    {
        $user = auth()->user();

        if (! $user) {
            return null;
        }

        if ($user->role !== 'Admin') {
            return $user->id;
        }

        $activeTab = request()->query('activeTab');
        if ($activeTab && str_starts_with($activeTab, 'user_')) {
            return (int) str_replace('user_', '', $activeTab);
        }

        return null;
    }

       
                                                                         
                            
                                                     
                                                      
                                     
                                                        
       
    protected static function applyPriorityQuotaFilter(Builder $query, int $userId): void
    {
        $startOfWeek = now()->startOfWeek();
        $endOfWeek = now()->endOfWeek();
        $today = now()->startOfDay();
        $tomorrow = now()->endOfDay();
        $startOfMonth = now()->startOfMonth();
        $endOfMonth = now()->endOfMonth();

        $query->where(function (Builder $outer) use ($userId, $startOfWeek, $endOfWeek, $today, $tomorrow, $startOfMonth, $endOfMonth) {
            $outer->orWhere(function (Builder $q) use ($userId, $startOfWeek, $endOfWeek, $today, $tomorrow) {
                $q->where('priority', Property::PRIORITY_HIGH)
                    ->whereDoesntHave('socialMediaPosts', function ($p) use ($userId, $today, $tomorrow) {
                        $p->whereBetween('created_at', [$today, $tomorrow])
                            ->where('created_by', $userId);
                    })
                    ->whereHas('socialMediaPosts', function ($p) use ($userId, $startOfWeek, $endOfWeek) {
                        $p->whereBetween('created_at', [$startOfWeek, $endOfWeek])
                            ->where('created_by', $userId);
                    }, '<', 3);
            });

            $outer->orWhere(function (Builder $q) use ($userId, $startOfWeek, $endOfWeek) {
                $q->whereIn('priority', [Property::PRIORITY_MEDIUM, Property::PRIORITY_PAID_ENDORSE])
                    ->whereDoesntHave('socialMediaPosts', function ($p) use ($userId, $startOfWeek, $endOfWeek) {
                        $p->whereBetween('created_at', [$startOfWeek, $endOfWeek])
                            ->where('created_by', $userId);
                    });
            });

            $outer->orWhere(function (Builder $q) use ($userId, $startOfMonth, $endOfMonth) {
                $q->where('priority', Property::PRIORITY_LOW)
                    ->whereDoesntHave('socialMediaPosts', function ($p) use ($userId, $startOfMonth, $endOfMonth) {
                        $p->whereBetween('created_at', [$startOfMonth, $endOfMonth])
                            ->where('created_by', $userId);
                    });
            });

            $outer->orWhere(function (Builder $q) use ($userId, $startOfWeek, $endOfWeek) {
                $q->whereNull('priority')
                    ->whereDoesntHave('socialMediaPosts', function ($p) use ($userId, $startOfWeek, $endOfWeek) {
                        $p->whereBetween('created_at', [$startOfWeek, $endOfWeek])
                            ->where('created_by', $userId);
                    });
            });
        });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTugasPostings::route('/'),
        ];
    }
}
