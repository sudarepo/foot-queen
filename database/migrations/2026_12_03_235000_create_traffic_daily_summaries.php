<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('traffic_daily_summaries', function (Blueprint $table) {
            $table->date('day');
            $table->unsignedBigInteger('site_id');
            $table->string('device', 16);
            $table->string('country', 2);
            $table->unsignedBigInteger('pageviews')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->primary(['day', 'site_id', 'device', 'country']);
        });

        Schema::create('traffic_summary_cursors', function (Blueprint $table) {
            $table->string('source')->primary();
            $table->unsignedBigInteger('last_id')->default(0);
            $table->unsignedBigInteger('history_through')->default(0);
            $table->boolean('caught_up')->default(false);
            $table->timestamp('updated_at')->nullable();
        });
        foreach (['page_view_events', 'cam_click_events'] as $source) {
            // MAX(primary key) is an index endpoint lookup, not a historical count.
            $cutover = DB::table($source)->max('id') ?? 0;
            DB::table('traffic_summary_cursors')->insert(['source' => $source, 'last_id' => $cutover, 'history_through' => $cutover]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('traffic_summary_cursors');
        Schema::dropIfExists('traffic_daily_summaries');
    }
};
