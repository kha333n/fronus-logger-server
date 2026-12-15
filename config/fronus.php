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

    // On grid (line mode) this inverter reports 0 W for any house load under ~150 W: 43% of
    // line-mode readings are exactly 0 and none is below 94 W, while on battery 20-140 W is
    // common. Those zeros are counted as this load instead (on battery, loads under 150 W
    // average 95 W), and reported separately as estimated.
    'unmeasured_load_w' => (int) env('FRONUS_UNMEASURED_LOAD_W', 100),

    /*
    | Upper limit on readings accepted in one POST. The ESP32 sends up to 20.
    */
    'max_batch' => (int) env('FRONUS_MAX_BATCH', 500),

    /*
    | Codes the inverter uses for its priorities (PI30 POP/PCP, as QPIRI reports
    | them). Checked on this inverter: charger code 2 stops grid charging, 1 and
    | 3 charge from the grid, 0 is refused. Change here if the LCD disagrees.
    */
    'inverter_codes' => [
        'output_priority' => ['sbu' => 2, 'solar_first' => 1, 'utility_first' => 0],
        // Checked on the ECO 6200's LCD (15 Dec 2026): 1 = SNU, 2 = OSO, 3 = CSO,
        // which is not the order in Voltronic's protocol document.
        'charger_priority' => [
            'solar_only' => (int) env('FRONUS_CHARGER_SOLAR_ONLY', 2),
            'solar_first' => (int) env('FRONUS_CHARGER_SOLAR_FIRST', 3),
            'solar_and_grid' => (int) env('FRONUS_CHARGER_SOLAR_AND_GRID', 1),
        ],
    ],

    /*
    | Firebase Cloud Messaging, for alert notifications on the phone while the
    | app is closed. FCM_CREDENTIALS is the path to a service-account JSON key
    | (Firebase console > Project settings > Service accounts). Empty: no push.
    */
    'fcm' => [
        'credentials' => env('FCM_CREDENTIALS'),
    ],

];
