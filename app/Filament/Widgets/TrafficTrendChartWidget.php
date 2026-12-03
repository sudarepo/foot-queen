<?php

namespace App\Filament\Widgets;

use App\Services\TrafficSummary;
use Carbon\CarbonPeriod;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Facades\Auth;

class TrafficTrendChartWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Pageviews over time';

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $from = $this->pageFilters['from'] ?? now()->subDays(30)->toDateString();
        $until = $this->pageFilters['until'] ?? now()->toDateString();

        $filters = array_merge($this->pageFilters ?? [], ['from' => $from, 'until' => $until]);
        $counts = TrafficSummary::query($filters, Auth::user()?->administeredSiteIds())
            ->selectRaw('day, sum(pageviews) as aggregate')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('aggregate', 'day');

        $period = CarbonPeriod::create($from, $until);
        $labels = [];
        $data = [];

        foreach ($period as $date) {
            $key = $date->toDateString();
            $labels[] = $date->format('M j');
            $data[] = (int) ($counts[$key] ?? 0);
        }

        return [
            'datasets' => [
                [
                    'label' => 'Pageviews',
                    'data' => $data,
                    'borderColor' => '#e85d22',
                    'backgroundColor' => 'rgba(232, 93, 34, 0.1)',
                    'fill' => true,
                ],
            ],
            'labels' => $labels,
        ];
    }
}
