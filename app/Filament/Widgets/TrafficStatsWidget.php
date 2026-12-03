<?php

namespace App\Filament\Widgets;

use App\Services\TrafficSummary;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

class TrafficStatsWidget extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $counts = TrafficSummary::query($this->pageFilters ?? [], Auth::user()?->administeredSiteIds())
            ->selectRaw("sum(pageviews) as total, sum(clicks) as clicks, sum(case when device = 'mobile' then pageviews else 0 end) as mobile, sum(case when device = 'desktop' then pageviews else 0 end) as desktop")
            ->first();
        $totalViews = (int) $counts->total;
        $totalClicks = (int) $counts->clicks;
        $mobileViews = (int) $counts->mobile;
        $desktopViews = (int) $counts->desktop;

        $ctr = $totalViews > 0 ? round(100 * $totalClicks / $totalViews, 2) : null;

        return [
            Stat::make('Pageviews', number_format($totalViews))
                ->description(number_format($totalViews).' page loads in range'),
            Stat::make('Outbound clicks', number_format($totalClicks))
                ->description('Clicks through to a Chaturbate room'),
            Stat::make('CTR', $ctr !== null ? "{$ctr}%" : '—')
                ->description('Clicks ÷ views'),
            Stat::make('Mobile vs. desktop', $totalViews > 0
                ? number_format($mobileViews).' / '.number_format($desktopViews)
                : '— / —')
                ->description('Pageviews by device'),
        ];
    }
}
