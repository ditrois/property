<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Promotor\EarningsStatsWidget as PromotorEarningsStatsWidget;
use App\Filament\Widgets\Promotor\MyPropertiesTableWidget as PromotorMyPropertiesTableWidget;
use App\Filament\Widgets\Promotor\TasksStatsWidget as PromotorTasksStatsWidget;
use App\Filament\Widgets\PropertyLister\ActiveAuctionDealsTableWidget as PropertyListerActiveAuctionDealsTableWidget;
use App\Filament\Widgets\PropertyLister\AuctionPipelineStatsWidget as PropertyListerAuctionPipelineStatsWidget;
use App\Filament\Widgets\PropertyLister\InventoryStatsWidget as PropertyListerInventoryStatsWidget;
use App\Filament\Widgets\PropertyStatsWidget;
use App\Filament\Widgets\SocialMediaManager\PipelineStatsWidget as SmmPipelineStatsWidget;
use App\Filament\Widgets\SocialMediaManager\PostingStatsWidget as SmmPostingStatsWidget;
use App\Filament\Widgets\SocialMediaManager\RecentPostsTableWidget as SmmRecentPostsTableWidget;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Widgets\AccountWidget;

class Dashboard extends BaseDashboard
{
    public function getWidgets(): array
    {
                                                                             
                                                                            
        return [AccountWidget::class];
    }

    protected function getHeaderWidgets(): array
    {
        return [
                    
            PropertyStatsWidget::class,

                       
            PromotorEarningsStatsWidget::class,
            PromotorTasksStatsWidget::class,
            PromotorMyPropertiesTableWidget::class,

                                   
            SmmPostingStatsWidget::class,
            SmmPipelineStatsWidget::class,
            SmmRecentPostsTableWidget::class,

                              
            PropertyListerInventoryStatsWidget::class,
            PropertyListerAuctionPipelineStatsWidget::class,
            PropertyListerActiveAuctionDealsTableWidget::class,
        ];
    }

    public function getColumns(): array|int
    {
        return 1;
    }
}
