<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class TrafficSummary
{
    public static function query(array $filters, ?array $siteIds): Builder
    {
        return DB::table('traffic_daily_summaries')
            ->when($siteIds !== null, fn ($q) => $q->whereIn('site_id', $siteIds))
            ->when($filters['site_id'] ?? null, fn ($q, $v) => $q->where('site_id', $v))
            ->when($filters['device'] ?? null, fn ($q, $v) => $q->where('device', $v))
            ->when($filters['country'] ?? null, fn ($q, $v) => $q->where('country', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('day', '>=', $v))
            ->when($filters['until'] ?? null, fn ($q, $v) => $q->where('day', '<=', $v));
    }

    public static function freshness(): string
    {
        $states = DB::table('traffic_summary_cursors')->get();
        $updated = $states->min('updated_at');
        if ($states->contains(fn ($s) => ! $s->caught_up || $s->history_through > 0)) {
            return 'Traffic counts are incomplete: historical backfill or recent processing is outstanding.'.($updated ? " Last processed: {$updated} UTC." : '');
        }

        return "Traffic summaries last processed: {$updated} UTC.";
    }
}
