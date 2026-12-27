<?php

// HIMPRO integration settings.
// 251 = read-only replica, 240 = qflow app database, 254 = HIS main (write-back).
return [
    'adapter' => App\Services\HimproVisitReader::class,
    'himpro_read' => ['connection' => 'his_read', 'host' => '192.168.111.251', 'charset' => 'utf8mb4', 'mode' => 'SELECT', 'enabled' => env('HIMPRO_READ_ENABLED', false)],
    'himpro_write' => ['connection' => 'his_main', 'host' => '192.168.111.254', 'charset' => 'utf8mb4', 'enabled' => env('HIMPRO_WRITE_ENABLED', false)],
    'cloud_api' => ['url' => 'https://hn.pluakdaenghospital.cloud/api/v1/', 'enabled' => false],

    // Release gates for writing to 254. All must be true (with flow.live) before QFlow writes opd.opd / opd.oqueue.
    'flags' => [
        'write' => (bool) env('HIMPRO_WRITE_ENABLED', false),
        'patient_write' => (bool) env('HIMPRO_PATIENT_WRITE_ENABLED', false),
        'visit_write' => (bool) env('HIMPRO_VISIT_WRITE_ENABLED', false),
        'queue_write' => (bool) env('HIMPRO_QUEUE_WRITE_ENABLED', false),
    ],

    // How far ahead a slot may be booked.
    'booking_days' => (int) env('QFLOW_BOOKING_DAYS', 90),

    // opd.oqueue PRIMARY KEY (regdate, queue) in the 251 schema snapshot shows the HIMPRO
    // queue number is unique per service date, not per room. Kept for the allocator.
    'queue_scope' => env('HIMPRO_QUEUE_SCOPE', 'day'),

    // Writing a combined visit (opd.opd + opd.oqueue) to HIMPRO 254.
    // Every item below must be confirmed by the HIMPRO owner before it is filled in;
    // while anything is missing the "รับเข้าคิว" action runs in manual mode (240 only).
    'write' => [
        // '' = no confirmed frequency/queue allocator. 'locked_max_plus_one' is the only
        // built-in implementation and MUST NOT be enabled until HIMPRO confirms its own
        // writers use the same lock. HIMPRO may use a counter/procedure/trigger instead.
        'allocator' => env('HIMPRO_ALLOCATOR', ''),
        // NOT NULL columns whose value is decided by HIMPRO 254 itself, e.g.
        // {"opd":{"encrypted":0,"sendamp":0,"sendpro":0,"secret":0},
        //  "oqueue":{"scrqueue":0,"lab":0,"xray":0,"refer":0,"admit":0,"drug":0,"dent":0,"bill":0,"death":"","invested":0}}
        'defaults' => json_decode((string) env('HIMPRO_WRITE_DEFAULTS', '{}'), true) ?: [],
        // opd.opd2 is intentionally not written until question 4 of workflow_plan.md is answered.
        'opd2' => false,
    ],

    // HIMPRO code values written to opd.opd / opd.oqueue. Must be confirmed with the HIMPRO owner.
    // When any required code is empty, "receive" runs in manual mode (no 254 write).
    'codes' => [
        'status' => env('HIMPRO_CODE_OQUEUE_STATUS', ''),
        'oldnew' => env('HIMPRO_CODE_OLDNEW', ''),
        'comein' => env('HIMPRO_CODE_COMEIN', ''),
        'typevisit' => env('HIMPRO_CODE_TYPEVISIT', ''),
        'period_morning' => env('HIMPRO_CODE_PERIOD_MORNING', ''),
        'period_afternoon' => env('HIMPRO_CODE_PERIOD_AFTERNOON', ''),
        'period_night' => env('HIMPRO_CODE_PERIOD_NIGHT', ''),
    ],
    // Shift boundaries (HH:MM) used to pick regperiod.
    'periods' => [
        'morning' => env('HIMPRO_PERIOD_MORNING_START', '08:00'),
        'afternoon' => env('HIMPRO_PERIOD_AFTERNOON_START', '16:00'),
    ],
];
