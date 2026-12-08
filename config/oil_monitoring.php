<?php

use App\Models\OilAudit;

return [
    /*
     * Permanent WWD-only module scope (mirrors OilAudit::AREA).
     */
    'area' => OilAudit::AREA,

    /*
     * Shared API key sent by ESP32 devices in the X-API-Key header.
     */
    'esp32_api_token' => env('ESP32_OIL_API_TOKEN'),

    'default_unit' => env('OIL_MONITORING_UNIT', 'L'),

    /*
     * Calibration thresholds by measurement unit.
     * Liter mode ('L'): >= 10 NORMAL, 5 - 9.99 WARNING, < 5 CRITICAL.
     * Ultrasonic distance trial ('cm'): >= 40 NORMAL, 30 - 39.99 WARNING, < 30 CRITICAL.
     */
    'thresholds' => [
        'L' => [
            'normal_min' => (float) env('OIL_MONITORING_NORMAL_MIN', 10.0),
            'warning_min' => (float) env('OIL_MONITORING_WARNING_MIN', 5.0),
            'tank_capacity' => (float) env('OIL_MONITORING_TANK_CAPACITY', 20.0),
        ],
        'cm' => [
            'normal_min' => (float) env('OIL_MONITORING_CM_NORMAL_MIN', 40.0),
            'warning_min' => (float) env('OIL_MONITORING_CM_WARNING_MIN', 30.0),
            'tank_capacity' => (float) env('OIL_MONITORING_CM_TANK_CAPACITY', 60.0),
        ],
    ],

    /*
     * Available dashboard chart/regression windows and sampling buckets.
     */
    'periods' => [
        '1h' => ['label' => '1 Jam Terakhir', 'hours' => 1],
        '6h' => ['label' => '6 Jam Terakhir', 'hours' => 6],
        '24h' => ['label' => '24 Jam Terakhir', 'hours' => 24],
        '7d' => ['label' => '7 Hari Terakhir', 'hours' => 168],
        '30d' => ['label' => '30 Hari Terakhir', 'hours' => 720],
        'all' => ['label' => 'Semua Data', 'hours' => null],
    ],

    'intervals' => [
        'raw' => ['label' => 'Semua Titik (Raw)', 'seconds' => null],
        '1m' => ['label' => 'Per 1 Menit', 'seconds' => 60],
        '5m' => ['label' => 'Per 5 Menit', 'seconds' => 300],
        '15m' => ['label' => 'Per 15 Menit', 'seconds' => 900],
        '1h' => ['label' => 'Per 1 Jam', 'seconds' => 3600],
        '1d' => ['label' => 'Per 1 Hari', 'seconds' => 86400],
    ],

    'refresh_options' => [
        0 => 'Manual (Off)',
        5 => '5 Detik',
        15 => '15 Detik',
        30 => '30 Detik',
        60 => '1 Menit',
        300 => '5 Menit',
    ],
];
