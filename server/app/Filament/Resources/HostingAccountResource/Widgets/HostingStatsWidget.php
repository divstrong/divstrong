<?php

namespace App\Filament\Resources\HostingAccountResource\Widgets;

use App\Models\HostingAccount;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Hosting book of business, from active accounts only. Kept beside the resource rather than
 * in Filament/Widgets so the panel's widget discovery does not also put it on the dashboard.
 *
 * Revenue comes from each account's term amount (what is actually invoiced per year), not
 * rate × 12, so it matches the hosting sheet's Total even where a term is priced differently.
 */
class HostingStatsWidget extends StatsOverviewWidget
{
    protected int | string | array $columnSpan = 'full';

    protected function getStats(): array
    {
        $active = HostingAccount::active()->get(['monthly_rate', 'term_amount']);

        $annual = (float) $active->sum('term_amount');
        $averageRate = $active->isNotEmpty() ? (float) $active->avg('monthly_rate') : 0.0;

        return [
            Stat::make('Active clients', $active->count())
                ->icon('heroicon-o-server-stack')
                ->color('info'),
            Stat::make('Avg. monthly revenue', '$' . number_format($annual / 12, 2))
                ->description('Annual revenue ÷ 12')
                ->icon('heroicon-o-calendar')
                ->color('success'),
            Stat::make('Annual revenue', '$' . number_format($annual, 2))
                ->description('Sum of active term amounts')
                ->icon('heroicon-o-currency-dollar')
                ->color('success'),
            Stat::make('Avg. monthly rate', '$' . number_format($averageRate, 2))
                ->description('Per client')
                ->icon('heroicon-o-calculator')
                ->color('warning'),
        ];
    }
}
