<?php

return [

    /*
    | Day boundaries for daily summaries, and hour boundaries for zones with a
    | half-hour offset. Readings themselves are always stored as UTC unix time.
    */
    'timezone' => env('FRONUS_TIMEZONE', 'Asia/Karachi'),

    /*
    | Raw readings (one every ~10 s) are deleted after this many days. Hourly and
    | daily summaries are kept forever. Summaries are built before deleting.
    */
    'raw_retention_days' => (int) env('FRONUS_RAW_RETENTION_DAYS', 30),

    /*
    | When two readings are further apart than this, the gap is treated as missing
    | data: energy totals only count up to this many seconds after a reading.
    */
    'max_gap_seconds' => (int) env('FRONUS_MAX_GAP_SECONDS', 120),

    /*
    | Upper limit on readings accepted in one POST. The ESP32 sends up to 20.
    */
    'max_batch' => (int) env('FRONUS_MAX_BATCH', 500),

];
