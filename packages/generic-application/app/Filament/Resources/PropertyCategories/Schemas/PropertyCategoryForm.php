<?php

namespace App\Filament\Resources\PropertyCategories\Schemas;

use App\Models\PropertyCategory;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class PropertyCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nama Kategori')
                    ->required()
                    ->live(debounce: 2000)
                    ->afterStateUpdated(fn ($state, callable $set) =>
                        $set('slug', Str::slug($state))
                    ),
                TextInput::make('slug')
                    ->label('Slug')
                    ->required()
                    ->unique(ignoreRecord: true),
                FileUpload::make('image')
                    ->disk(media_disk_name())
                    ->directory('property/category')
                    ->image()
                    ->visibility('public')
                    ->maxSize(10240),                      
                Select::make('parent_id')
                    ->label('Parent Category')
                    ->options(function ($record) {
                        $excludeIds = [];
                        
                                                                                 
                        if ($record) {
                            $excludeIds[] = $record->id;
                            
                                                                 
                            $getDescendants = function ($category) use (&$getDescendants, &$excludeIds) {
                                foreach ($category->children as $child) {
                                    $excludeIds[] = $child->id;
                                    $getDescendants($child);
                                }
                            };
                            $getDescendants($record);
                        }
                        
                        return PropertyCategory::whereNotIn('id', $excludeIds)
                            ->get()
                            ->mapWithKeys(function ($category) {
                                $hierarchy = [];
                                $current = $category;
                                
                                                                       
                                while ($current) {
                                    array_unshift($hierarchy, $current->name);
                                    $current = $current->parent;
                                }
                                
                                return [$category->id => implode(' → ', $hierarchy)];
                            });
                    })
                    ->searchable(),
            ]);
    }
}
