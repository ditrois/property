<?php

namespace App\Filament\Resources\TugasPostings\Pages;

use App\Filament\Resources\TugasPostings\TugasPostingResource;
use App\Models\User;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Pagination\LengthAwarePaginator;

class ListTugasPostings extends ListRecords
{
    protected static string $resource = TugasPostingResource::class;

    protected function getHeaderActions(): array
    {
        return [
                                               
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            \App\Filament\Resources\TugasPostings\Widgets\TugasPostingStats::class,
        ];
    }

    public function getTabs(): array
    {
        $user = auth()->user();

        if ($user->role !== 'Admin') {
            return [];
        }

        $managers = User::where('role', 'Social Media Manager')
            ->orderBy('name')
            ->get(['id', 'name']);

        $tabs = [
            'all' => Tab::make('Semua'),
        ];

        foreach ($managers as $manager) {
            $tabs['user_' . $manager->id] = Tab::make($manager->name)
                ->modifyQueryUsing(function (Builder $query) use ($manager) {
                    $query->withCount(['socialMediaPosts as user_post_count' => function ($q) use ($manager) {
                        $q->where('created_by', $manager->id);
                    }]);
                });
        }

        return $tabs;
    }

    protected function getTableQuery(): Builder
    {
        $query = parent::getTableQuery();
        
        $user = auth()->user();
        
                                                              
        if ($user->role === 'Social Media Manager') {
            return $this->applyUserSorting($query, $user);
        }
        
        return $query;
    }

    protected function paginateTableQuery(Builder $query): Paginator
    {
        $user = auth()->user();
        
                                                                                    
        if ($user->role === 'Social Media Manager' && $user->sorting_logic === 'random') {
            return $this->paginateWithDuplicates($query);
        }
        
        return parent::paginateTableQuery($query);
    }

    protected function paginateWithDuplicates(Builder $query): Paginator
    {
        $user = auth()->user();
        
                                                          
        if (!$user->sorting_randomized_at || $user->sorting_randomized_at->diffInDays(now()) >= 7) {
            $user->update(['sorting_randomized_at' => now()]);
        }
        
                                                  
        $weekNumber = $user->sorting_randomized_at->weekOfYear;
        $year = $user->sorting_randomized_at->year;
        $seed = $user->id . $weekNumber . $year;
        
                                                                                             
        $availableProperties = $query->get();
        
        if ($availableProperties->isEmpty()) {
            return new LengthAwarePaginator([], 0, 10);
        }
        
                                                          
        $propertiesWithZeroPosts = $availableProperties->filter(fn($p) => ($p->user_post_count ?? 0) == 0);
        $propertiesWithPosts = $availableProperties->filter(fn($p) => ($p->user_post_count ?? 0) > 0);
        
                                       
        $zeroPostsArray = $propertiesWithZeroPosts->values()->all();
        $withPostsArray = $propertiesWithPosts->values()->all();
        
        mt_srand(crc32($seed));
        shuffle($zeroPostsArray);
        mt_srand(crc32($seed . '_posts'));
        shuffle($withPostsArray);
        
                  
        $orderedProperties = array_merge($zeroPostsArray, $withPostsArray);
        
                                                    
        $targetCount = 100;
        $finalProperties = [];
        
        if (count($orderedProperties) < $targetCount) {
                                                              
            $index = 0;
            for ($i = 0; $i < $targetCount; $i++) {
                $finalProperties[] = clone $orderedProperties[$index % count($orderedProperties)];
                $index++;
            }
        } else {
                                   
            $finalProperties = array_slice($orderedProperties, 0, $targetCount);
        }
        
                                    
        $perPage = $this->getTableRecordsPerPage();
        $page = request()->query('page', 1);
        
                                 
        $offset = ($page - 1) * $perPage;
        $itemsForPage = array_slice($finalProperties, $offset, $perPage);
        
        return new LengthAwarePaginator(
            $itemsForPage,
            count($finalProperties),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    protected function applyUserSorting(Builder $query, User $manager): Builder
    {
        if ($manager->sorting_logic === 'random') {
                                                                 
                                                                                         
            return $query;
        }
        
                                                                       
                                                                        
                                                                   
                                                                    
                                                    
        return $query->reorder()
                     ->orderByRaw('CASE WHEN user_post_count = 0 THEN 0 ELSE 1 END')
                     ->orderBy('harga_global', 'asc');
    }
}
