<?php

namespace App\Filament\Widgets;

use App\Services\CountryDetector;
use App\Services\TrafficSummary;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Facades\Auth;

class TrafficByCountryWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = null;

    /**
     * Past this many countries the labels stop being readable; the long tail is
     * folded into "Other" so the totals still add up.
     */
    public const TOP_COUNTRIES = 15;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Daily pageviews by country';

    protected ?string $description = 'Each bar is one day of pageviews. Hover over a country to see its count and share of that day.';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
        ({
            scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, title: { display: true, text: 'Pageviews' } } },
            plugins: { tooltip: { callbacks: { label(context) {
                const index = context.dataIndex;
                const total = context.chart.data.datasets.reduce((sum, series) => sum + series.data[index], 0);
                const count = context.parsed.y;
                const share = total ? (100 * count / total).toFixed(2) : '0.00';
                return context.dataset.label + ': ' + count.toLocaleString() + ' pageviews (' + share + '%)';
            } } } }
        })
        JS);
    }

    protected function getData(): array
    {
        return self::dailyChart($this->pageFilters ?? [], Auth::user()?->administeredSiteIds());
    }

    public static function dailyChart(array $filters, ?array $siteIds): array
    {
        // Match the summary table's DATE boundaries even when a picker includes a time.
        $filters['from'] = filled($filters['from'] ?? null) ? Carbon::parse($filters['from'])->toDateString() : now()->subDays(30)->toDateString();
        $filters['until'] = filled($filters['until'] ?? null) ? Carbon::parse($filters['until'])->toDateString() : now()->toDateString();
        $days = [];
        foreach (CarbonPeriod::create($filters['from'], $filters['until']) as $day) {
            $days[] = $day->toDateString();
        }

        $rows = TrafficSummary::query($filters, $siteIds)
            ->selectRaw('day, country, sum(pageviews) as views')
            ->groupBy('day', 'country')->havingRaw('sum(pageviews) > 0')->orderBy('country')->get();

        $ranked = $rows->groupBy('country')->map(fn ($rows) => $rows->sum('views'))->sortDesc();
        $countries = $ranked->take(self::TOP_COUNTRIES)->keys()->all();
        $series = array_fill_keys($countries, array_fill_keys($days, 0));
        if ($ranked->count() > self::TOP_COUNTRIES) {
            $series['other'] = array_fill_keys($days, 0);
        }
        foreach ($rows as $row) {
            $key = in_array($row->country ?? '', $countries, true) ? ($row->country ?? '') : 'other';
            $series[$key][$row->day] += (int) $row->views;
        }

        $datasets = [];
        foreach ($series as $code => $counts) {
            $datasets[] = [
                'label' => $code === 'other' ? 'Other' : CountryDetector::name($code ?: null),
                'data' => array_values($counts),
                'backgroundColor' => $code === 'other' ? '#888888' : sprintf('hsl(%d, 65%%, 48%%)', (count($datasets) * 137) % 360),
            ];
        }

        return ['labels' => $days, 'datasets' => $datasets];
    }
}
