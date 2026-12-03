<?php

return [
    // Opt in only after verifying the live summary worker on production.
    'backfill' => env('TRAFFIC_SUMMARY_BACKFILL', false),
];
