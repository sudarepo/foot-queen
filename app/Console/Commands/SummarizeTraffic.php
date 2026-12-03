<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SummarizeTraffic extends Command
{
    protected $signature = 'traffic:summarize {--history : Process one historical batch instead of new events} {--batch=5000 : Maximum events per source in one run (1–5000)}';

    protected $description = 'Advance the daily traffic summaries in bounded primary-key batches';

    public function handle(): int
    {
        $batch = filter_var($this->option('batch'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
        if ($batch === false) {
            $this->error('Batch must be between 1 and 5000.');

            return self::FAILURE;
        }

        foreach (['page_view_events' => 'pageviews', 'cam_click_events' => 'clicks'] as $source => $metric) {
            $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
            if ($mysql && DB::transactionLevel() === 0) {
                // Don't take next-key locks that would block new visitor inserts.
                DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            }

            DB::transaction(function () use ($source, $metric, $batch, $mysql) {
                $state = DB::table('traffic_summary_cursors')->where('source', $source);
                $cursor = $state->lockForUpdate()->first();
                $history = $this->option('history');
                $events = DB::table($source)
                    ->when($history, fn ($q) => $q->where('id', '<=', $cursor->history_through)->orderByDesc('id'),
                        fn ($q) => $q->where('id', '>', $cursor->last_id)->orderBy('id'))
                    // Read committed rows in key order, waiting for in-flight inserts rather
                    // than advancing the cursor past an uncommitted lower auto-increment ID.
                    ->when($mysql, fn ($q) => $q->sharedLock())
                    ->limit($batch)
                    ->get(['id', 'created_at', 'site_id', 'device', 'country']);
                $groups = [];
                foreach ($events as $event) {
                    if ($event->created_at === null) {
                        continue;
                    }
                    $bucket = ['day' => substr($event->created_at, 0, 10), 'site_id' => $event->site_id ?? 0, 'device' => $event->device ?? '', 'country' => $event->country ?? ''];
                    $key = json_encode($bucket, JSON_THROW_ON_ERROR);
                    $groups[$key] ??= $bucket + [$metric => 0];
                    $groups[$key][$metric]++;
                }
                foreach (array_chunk(array_values($groups), 100) as $chunk) {
                    $incoming = $mysql ? "VALUES($metric)" : "excluded.$metric";
                    DB::table('traffic_daily_summaries')->upsert($chunk, ['day', 'site_id', 'device', 'country'], [$metric => DB::raw("$metric + $incoming")]);
                }
                if ($history) {
                    $state->update(['history_through' => $events->count() < $batch ? 0 : $events->last()->id - 1]);
                } else {
                    $state->update(['last_id' => $events->last()->id ?? $cursor->last_id, 'caught_up' => $events->count() < $batch, 'updated_at' => now()]);
                }
                $this->line("{$source}: ".count($events).' events processed.');
            });
        }

        return self::SUCCESS;
    }
}
