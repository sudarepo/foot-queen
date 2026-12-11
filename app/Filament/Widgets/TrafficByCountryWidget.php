<?php

namespace App\Filament\Widgets;

use App\Services\CountryDetector;
use App\Services\TrafficSummary;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Facades\Auth;

class TrafficByCountryWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = null;

    /**
     * Past this many bars the labels stop being readable; the long tail is
     * folded into "Other" so the totals still add up.
     */
    public const TOP_COUNTRIES = 15;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Pageview share by country';

    protected ?string $description = 'Each country’s percentage of all pageviews matching the current filters.';

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return ['indexAxis' => 'y'];
    }

    /**
     * @return array{datasets: array<int, array<string, mixed>>, labels: array<int, string>}
     */
    protected function getData(): array
    {
        $rows = self::breakdown($this->pageFilters ?? [], Auth::user()?->administeredSiteIds());

        return [
            'datasets' => [
                [
                    'label' => 'Share of pageviews (%)',
                    'data' => array_column($rows, 'share'),
                    'backgroundColor' => '#e85d22',
                ],
            ],
            'labels' => array_map(
                fn (array $row): string => $row['label']." · {$row['share']}%",
                $rows,
            ),
        ];
    }

    /**
     * Pageviews and percentage of filtered pageviews per country, busiest first, with anything
     * past the top TOP_COUNTRIES folded into one "Other" row.
     *
     * @param  array<string, mixed>  $filters  the page's filters (site_id, device, country, from, until)
     * @param  array<int, int>|null  $siteIds  sites the viewer may see; null for an admin
     * @return array<int, array{country: ?string, label: string, pageviews: int, share: float}>
     */
    public static function breakdown(array $filters, ?array $siteIds): array
    {
        $rows = TrafficSummary::query($filters, $siteIds)
            ->selectRaw('country, sum(pageviews) as pageviews')
            ->groupBy('country')->havingRaw('sum(pageviews) > 0')->get()
            ->map(fn ($row): array => [
                'country' => $row->country ?: null,
                'pageviews' => (int) $row->pageviews,
            ])
            ->sortByDesc('pageviews')
            ->values();

        $total = $rows->sum('pageviews');
        $top = $rows->take(self::TOP_COUNTRIES);
        $rest = $rows->slice(self::TOP_COUNTRIES);

        if ($rest->isNotEmpty()) {
            $top->push([
                'country' => 'other',
                'pageviews' => $rest->sum('pageviews'),
            ]);
        }

        return $top->map(fn (array $row): array => [
            ...$row,
            'label' => $row['country'] === 'other' ? 'Other' : CountryDetector::name($row['country']),
            'share' => round(100 * $row['pageviews'] / $total, 2),
        ])->all();
    }
}
