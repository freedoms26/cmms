<?php

use App\Models\OilAudit;

return [
    /*
     * Default area selected on Overview for multi-area roles (ADMIN & SUPERVISOR).
     */
    'default_area' => OilAudit::AREA,

    /*
     * Shared API key sent by ESP32 devices in the X-API-Key header.
     * Hanya nilai rahasia ini yang dibaca dari .env (file di .gitignore).
     */
    'esp32_api_token' => env('ESP32_OIL_API_TOKEN'),

    /*
     * Satuan default jika ESP32 tidak mengirim field 'unit'.
     * Ubah ke 'cm' saat uji coba ultrasonik, atau 'L' untuk produksi.
     */
    'default_unit' => 'L',

    /*
     * Minutes since last recorded_at before a sensor is marked OFFLINE.
     */
    'offline_timeout_minutes' => 5,

    /*
     * Calibration thresholds by measurement unit.
     * Liter mode ('L'): >= 10 NORMAL, 5 - 9.99 WARNING, < 5 CRITICAL.
     * Ultrasonic distance trial ('cm'): >= 40 NORMAL, 30 - 39.99 WARNING, < 30 CRITICAL.
     */
    'thresholds' => [
        'L' => [
            'normal_min' => 10.0,
            'warning_min' => 5.0,
            'tank_capacity' => 20.0,
        ],
        'cm' => [
            'normal_min' => 40.0,
            'warning_min' => 30.0,
            'tank_capacity' => 60.0,
        ],
    ],

    /*
     * Tilt / extreme spike detection (e.g. tilted oil pan) excluded from dx/dt regression.
     */
    'anomaly' => [
        'extreme_low_max' => 1.0,
        'jump_window_minutes' => 5,
        'max_jump_by_unit' => [
            'L' => 8.0,
            'cm' => 15.0,
        ],
        'default_max_jump' => 15.0,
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

    'default_refresh_seconds' => 10,

    'refresh_options' => [
        10 => '10 Detik',
        30 => '30 Detik',
        60 => '1 Menit',
        0 => 'Mati',
    ],
];
