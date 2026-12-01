<?php

namespace App\Filament\Resources\HostingAccountResource\Pages;

use App\Filament\Resources\HostingAccountResource;
use App\Filament\Resources\HostingAccountResource\Widgets\HostingStatsWidget;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListHostingAccounts extends ListRecords
{
    protected static string $resource = HostingAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('New hosting account')];
    }

    protected function getHeaderWidgets(): array
    {
        return [HostingStatsWidget::class];
    }
}
