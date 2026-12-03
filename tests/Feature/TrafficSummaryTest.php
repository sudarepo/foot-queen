<?php

namespace Tests\Feature;

use App\Models\PageViewEvent;
use App\Models\User;
use App\Services\TrafficSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TrafficSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_batches_resume_without_double_counting_and_keep_unknown_dimensions(): void
    {
        foreach (range(1, 3) as $n) {
            PageViewEvent::create(['page' => 'feed', 'created_at' => '2026-11-02 23:59:59']);
        }
        $this->artisan('traffic:summarize --batch=2')->assertSuccessful();
        $this->assertEquals(2, TrafficSummary::query([], null)->sum('pageviews'));
        $this->assertStringContainsString('incomplete', TrafficSummary::freshness());
        $this->artisan('traffic:summarize --batch=2')->assertSuccessful();
        $this->artisan('traffic:summarize --batch=2')->assertSuccessful();
        $this->assertEquals(3, TrafficSummary::query(['until' => '2026-11-02'], null)->sum('pageviews'));
        $this->assertEquals(0, TrafficSummary::query(['from' => '2026-11-03'], null)->sum('pageviews'));
        $this->assertEquals(0, TrafficSummary::query([], [999])->sum('pageviews'));
        $this->assertStringNotContainsString('incomplete', TrafficSummary::freshness());
    }

    public function test_history_is_opt_in_and_never_overlaps_live_counts(): void
    {
        foreach (range(1, 4) as $i) {
            PageViewEvent::create(['page' => 'grid']);
        }
        $pivot = PageViewEvent::min('id') + 2;
        DB::table('traffic_summary_cursors')->where('source', 'page_view_events')
            ->update(['last_id' => $pivot, 'history_through' => $pivot]);
        $this->artisan('traffic:summarize')->assertSuccessful();
        $this->assertEquals(1, TrafficSummary::query([], null)->sum('pageviews'));
        $this->assertStringContainsString('incomplete', TrafficSummary::freshness());
        $this->artisan('traffic:summarize --history --batch=2')->assertSuccessful();
        $this->assertEquals(3, TrafficSummary::query([], null)->sum('pageviews'));
        $this->artisan('traffic:summarize --history --batch=2')->assertSuccessful();
        $this->artisan('traffic:summarize --history --batch=2')->assertSuccessful();
        $this->assertEquals(4, TrafficSummary::query([], null)->sum('pageviews'));
        $this->assertStringNotContainsString('incomplete', TrafficSummary::freshness());
    }

    public function test_empty_and_stale_dashboard_never_query_raw_event_tables(): void
    {
        $user = User::factory()->create();
        foreach ([false, true] as $stale) {
            if ($stale) {
                $this->artisan('traffic:summarize')->assertSuccessful();
                $this->travel(2)->days();
            }
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->actingAs($user)->get('/admin/stats-dashboard')->assertSuccessful()->assertSee($stale ? 'last processed' : 'incomplete');
            $queries = implode("\n", array_column(DB::getQueryLog(), 'query'));
            DB::disableQueryLog();
            $this->assertDoesNotMatchRegularExpression('/from\s+["`]*(page_view_events|cam_click_events)/i', $queries);
        }
    }
}
