<?php

use App\Models\Area;
use App\Models\Machine;
use App\Models\OilLog;
use App\Models\User;
use App\Services\OilLevelAnalyticsService;
use Illuminate\Support\Carbon;

function createOilMachine(string $number = 'WWD-NDE-01', string $area = 'WWD', string $type = 'NDE'): Machine
{
    Area::firstOrCreate(['name' => $area], ['slug' => strtolower($area), 'is_active' => true]);

    return Machine::create([
        'machine_number' => $number,
        'area' => $area,
        'machine_type' => $type,
        'description' => "Test {$area} Machine",
        'status' => 'ACTIVE',
    ]);
}

test('esp32 api rejects missing or invalid X-API-Key with 401 json', function () {
    createOilMachine('WWD-NDE-01');

    $this->postJson(route('api.oil-logs.store'), [
        'machine_number' => 'WWD-NDE-01',
        'oil_level' => 12.5,
    ])->assertUnauthorized();

    $this->withHeader('X-API-Key', 'wrong-key')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'WWD-NDE-01',
            'oil_level' => 12.5,
        ])->assertUnauthorized();
});

test('esp32 api stores logs across any registered area and detects tilt anomalies', function () {
    $wwd = createOilMachine('WWD-NDE-01', 'WWD');
    $bul = createOilMachine('BUL-01', 'BUL', 'BFM');

    // Registered non-WWD machine is accepted now that scope follows AreaAuthorizationScope.
    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'BUL-01',
            'device_id' => 'ESP32-BUL-01',
            'oil_level' => 14.0,
            'unit' => 'L',
        ])
        ->assertCreated()
        ->assertJsonPath('data.machine_number', 'BUL-01')
        ->assertJsonPath('data.is_anomaly', false);

    // Unknown machine is rejected.
    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'UNKNOWN-99',
            'oil_level' => 11.0,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['machine_number']);

    // Baseline valid reading on WWD-NDE-01 (ultrasonic cm mode: 45 cm NORMAL).
    $t0 = now()->subMinutes(2);
    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'WWD-NDE-01',
            'device_id' => 'ESP32-WWD-01',
            'raw_value' => 15.0,
            'oil_level' => 45.0,
            'unit' => 'cm',
            'recorded_at' => $t0->toIso8601String(),
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', OilLog::STATUS_NORMAL)
        ->assertJsonPath('data.is_anomaly', false);

    // Extreme low reading <= 1.0 (e.g. tilted/inverted oil pan) is flagged as anomaly.
    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'WWD-NDE-01',
            'device_id' => 'ESP32-WWD-01',
            'raw_value' => 59.5,
            'oil_level' => 0.5,
            'unit' => 'cm',
            'recorded_at' => $t0->copy()->addSeconds(30)->toIso8601String(),
        ])
        ->assertCreated()
        ->assertJsonPath('data.is_anomaly', true);

    // Extreme rapid jump >= 15 cm within 5 minutes is also flagged as anomaly.
    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'WWD-NDE-01',
            'device_id' => 'ESP32-WWD-01',
            'raw_value' => 40.0,
            'oil_level' => 20.0,
            'unit' => 'cm',
            'recorded_at' => $t0->copy()->addMinutes(2)->toIso8601String(),
        ])
        ->assertCreated()
        ->assertJsonPath('data.is_anomaly', true);

    expect($bul->oilLogs()->count())->toBe(1)
        ->and($wwd->oilLogs()->where('is_anomaly', true)->count())->toBe(2);
});

test('linear regression excludes tilt anomalies when computing dx/dt and days to critical', function () {
    $machine = createOilMachine('WWD-REG-01');
    $baseTime = Carbon::parse('2026-12-01 08:00:00');

    // Valid drops: 15 L -> 13 L -> 11 L (-2 L/day, critical at 5 L => 3.0 days remaining).
    foreach ([0 => 15.0, 24 => 13.0, 48 => 11.0] as $hours => $level) {
        OilLog::create([
            'machine_id' => $machine->id,
            'machine_number' => $machine->machine_number,
            'device_id' => 'ESP32-REG',
            'oil_level' => $level,
            'unit' => 'L',
            'status' => OilLog::resolveStatus($level, 'L'),
            'is_anomaly' => false,
            'recorded_at' => $baseTime->copy()->addHours($hours),
        ]);
    }

    // Inject an extreme tilt anomaly spike that would ruin OLS if not excluded.
    OilLog::create([
        'machine_id' => $machine->id,
        'machine_number' => $machine->machine_number,
        'device_id' => 'ESP32-REG',
        'oil_level' => 0.2,
        'unit' => 'L',
        'status' => OilLog::STATUS_CRITICAL,
        'is_anomaly' => true,
        'anomaly_reason' => 'Bak miring',
        'recorded_at' => $baseTime->copy()->addHours(36),
    ]);

    $service = app(OilLevelAnalyticsService::class);
    $logs = $machine->oilLogs()->orderBy('recorded_at')->get();
    $regression = $service->computeLinearRegression($logs, 'L');

    expect($regression['has_regression'])->toBeTrue()
        ->and($regression['sample_count'])->toBe(3)
        ->and($regression['direction'])->toBe('decreasing')
        ->and($regression['rate_per_day'])->toBe(-2.0)
        ->and($regression['days_to_critical'])->toBe(3.0)
        ->and($regression['is_already_critical'])->toBeFalse();
});

test('overview paginates 16 cards per page, sorts naturally, filters range, and detects offline and anomaly', function () {
    oilAuditMachineType('NDE');
    oilAuditMachineType('NDB');

    // Non-oil-change machine without logs must be excluded from Oil Level Monitoring Overview.
    createOilMachine('ADP-01', 'WWD', 'ADP');

    // Create 20 WWD machines: 1..20 plus a non-numbered machine to test trailing sort.
    for ($i = 1; $i <= 20; $i++) {
        $machine = createOilMachine(sprintf('WWD-NDE-%02d', $i), 'WWD', $i % 2 === 0 ? 'NDB' : 'NDE');
        $recordedAt = $i === 2 ? now()->subMinutes(15) : now()->subMinute(); // #2 is OFFLINE (> 5m)
        $isAnomaly = $i === 3; // #3 latest is ANOMALY

        if ($isAnomaly) {
            OilLog::create([
                'machine_id' => $machine->id,
                'machine_number' => $machine->machine_number,
                'oil_level' => 44.0,
                'unit' => 'cm',
                'status' => OilLog::STATUS_NORMAL,
                'is_anomaly' => false,
                'recorded_at' => now()->subMinutes(3),
            ]);
        }

        OilLog::create([
            'machine_id' => $machine->id,
            'machine_number' => $machine->machine_number,
            'oil_level' => $isAnomaly ? 0.5 : 45.0,
            'unit' => 'cm',
            'status' => $isAnomaly ? OilLog::STATUS_CRITICAL : OilLog::STATUS_NORMAL,
            'is_anomaly' => $isAnomaly,
            'anomaly_reason' => $isAnomaly ? 'Pembacaan ekstrem rendah (<= 1 cm)' : null,
            'recorded_at' => $recordedAt,
        ]);
    }
    createOilMachine('WWD-MISC', 'WWD', 'NDE');

    $admin = User::factory()->admin()->create();

    // Page 1 shows 16 machines and Next link.
    $page1 = $this->actingAs($admin)->get(route('oil-level-monitoring.index'));
    $page1->assertOk()
        ->assertSee('WWD-NDE-01')
        ->assertSee('WWD-NDE-16')
        ->assertDontSee('WWD-NDE-17')
        ->assertDontSee('ADP-01')
        ->assertSee('OFFLINE')
        ->assertSee('ANOMALI')
        ->assertSee('Level valid terakhir: 44 cm')
        ->assertSee('Next');

    // Page 2 shows 17..20 plus WWD-MISC at the end.
    $page2 = $this->actingAs($admin)->get(route('oil-level-monitoring.index', ['page' => 2]));
    $page2->assertOk()
        ->assertSee('WWD-NDE-17')
        ->assertSee('WWD-NDE-20')
        ->assertSee('WWD-MISC')
        ->assertDontSee('WWD-NDE-01');

    // Range filter 5..10 excludes 1..4, 11..20, and non-numbered WWD-MISC.
    $range = $this->actingAs($admin)->get(route('oil-level-monitoring.index', [
        'range_from' => 5,
        'range_to' => 10,
    ]));
    $range->assertOk()
        ->assertSee('WWD-NDE-05')
        ->assertSee('WWD-NDE-10')
        ->assertDontSee('WWD-NDE-04')
        ->assertDontSee('WWD-NDE-11')
        ->assertDontSee('WWD-MISC');

    // Status filter OFFLINE shows only WWD-NDE-02.
    $offline = $this->actingAs($admin)->get(route('oil-level-monitoring.index', ['status' => 'OFFLINE']));
    $offline->assertOk()
        ->assertSee('WWD-NDE-02')
        ->assertDontSee('WWD-NDE-01');
});

test('area authorization and detail page access work across roles', function () {
    oilAuditMachineType('NDE');
    oilAuditMachineType('BFM');

    $wwdMachine = createOilMachine('WWD-NDE-01', 'WWD');
    $bulMachine = createOilMachine('BUL-BFM-01', 'BUL', 'BFM');

    OilLog::create([
        'machine_id' => $wwdMachine->id,
        'machine_number' => $wwdMachine->machine_number,
        'oil_level' => 42.0,
        'unit' => 'cm',
        'status' => OilLog::STATUS_NORMAL,
        'recorded_at' => now()->subDays(10),
    ]);
    OilLog::create([
        'machine_id' => $wwdMachine->id,
        'machine_number' => $wwdMachine->machine_number,
        'oil_level' => 38.0,
        'unit' => 'cm',
        'status' => OilLog::STATUS_WARNING,
        'recorded_at' => now()->subMinute(),
    ]);

    $admin = User::factory()->admin()->create();
    $supervisor = User::factory()->supervisor()->create();
    $wwdPic = User::factory()->pic()->forArea('WWD')->create();
    $bulPic = User::factory()->pic()->forArea('BUL')->create();
    $guest = User::factory()->guest()->create();

    foreach ([$admin, $supervisor, $wwdPic] as $user) {
        $indexRes = $this->actingAs($user)->get(route('oil-level-monitoring.index'));
        $indexRes->assertOk()->assertSee('Oil Level Monitoring')->assertSee('WWD-NDE-01');

        $html = $indexRes->getContent();
        $routeUrl = preg_quote(route('oil-level-monitoring.index'), '/');
        expect($html)->toMatch('/href="'.$routeUrl.'"\s+class="[^"]*bg-sidebar-active/');

        $showRes = $this->actingAs($user)->get(route('oil-level-monitoring.show', ['machine' => 'WWD-NDE-01']));
        $showRes->assertOk()->assertSee('Detail Oil Level: WWD-NDE-01')->assertSee('Kembali ke Overview');

        $this->actingAs($user)
            ->getJson(route('oil-level-monitoring.data', ['machine' => 'WWD-NDE-01', 'period' => 'all', 'interval' => 'raw']))
            ->assertOk()
            ->assertJsonCount(2, 'series')
            ->assertJsonPath('regression.has_regression', true);
    }

    // ADMIN can switch area filter to BUL or ALL.
    $this->actingAs($admin)->get(route('oil-level-monitoring.index', ['area' => 'BUL']))
        ->assertOk()
        ->assertSee('BUL-BFM-01')
        ->assertDontSee('WWD-NDE-01');

    // BUL PIC sees BUL machines in their own Overview, but is blocked from WWD machine detail.
    $this->actingAs($bulPic)->get(route('oil-level-monitoring.index'))
        ->assertOk()
        ->assertSee('BUL-BFM-01')
        ->assertDontSee('WWD-NDE-01');

    $this->actingAs($bulPic)->get(route('oil-level-monitoring.show', ['machine' => 'WWD-NDE-01']))->assertForbidden();
    $this->actingAs($bulPic)->getJson(route('oil-level-monitoring.data', ['machine' => 'WWD-NDE-01']))->assertForbidden();
    $this->actingAs($guest)->get(route('oil-level-monitoring.index'))->assertForbidden();
});

test('overview auto-refresh dropdown defaults to 10s and overview-data endpoint respects filters and pagination', function () {
    oilAuditMachineType('NDE');
    oilAuditMachineType('NDB');
    oilAuditMachineType('BFM');

    for ($i = 1; $i <= 18; $i++) {
        $machine = createOilMachine(sprintf('WWD-NDE-%02d', $i), 'WWD', $i <= 10 ? 'NDE' : 'NDB');
        OilLog::create([
            'machine_id' => $machine->id,
            'machine_number' => $machine->machine_number,
            'oil_level' => $i === 1 ? 35.0 : 45.0,
            'unit' => 'cm',
            'status' => $i === 1 ? OilLog::STATUS_WARNING : OilLog::STATUS_NORMAL,
            'recorded_at' => now()->subMinutes(2),
        ]);
    }
    createOilMachine('BUL-BFM-01', 'BUL', 'BFM');

    $admin = User::factory()->admin()->create();
    $supervisor = User::factory()->supervisor()->create();
    $bulPic = User::factory()->pic()->forArea('BUL')->create();
    $guest = User::factory()->guest()->create();

    // Overview & Detail both default to 10 Detik and render matching refresh options.
    $this->actingAs($admin)->get(route('oil-level-monitoring.index'))
        ->assertOk()
        ->assertSee('id="overviewRefreshSelect"', false)
        ->assertSee('<option value="10" selected>', false)
        ->assertSee('10 Detik')
        ->assertSee('30 Detik')
        ->assertSee('1 Menit')
        ->assertSee('Mati');

    $this->actingAs($admin)->get(route('oil-level-monitoring.show', ['machine' => 'WWD-NDE-01']))
        ->assertOk()
        ->assertSee('<option value="10" selected>', false);

    // Overview JSON endpoint respects pagination and active filters.
    $this->actingAs($admin)
        ->getJson(route('oil-level-monitoring.overview-data', ['area' => 'WWD', 'page' => 1]))
        ->assertOk()
        ->assertJsonCount(16, 'items')
        ->assertJsonPath('pagination.total', 18)
        ->assertJsonPath('pagination.current_page', 1)
        ->assertJsonPath('summary.normal_count', 17)
        ->assertJsonPath('summary.warning_count', 1);

    $this->actingAs($admin)
        ->getJson(route('oil-level-monitoring.overview-data', ['area' => 'WWD', 'page' => 2]))
        ->assertOk()
        ->assertJsonCount(2, 'items')
        ->assertJsonPath('items.0.machine_number', 'WWD-NDE-17')
        ->assertJsonPath('items.1.machine_number', 'WWD-NDE-18');

    $this->actingAs($supervisor)
        ->getJson(route('oil-level-monitoring.overview-data', [
            'area' => 'WWD',
            'machine_type' => 'NDB',
            'range_from' => 11,
            'range_to' => 15,
        ]))
        ->assertOk()
        ->assertJsonCount(5, 'items')
        ->assertJsonPath('summary.total_machines', 5);

    // New ESP32 POST immediately reflects on the next overview-data poll.
    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'WWD-NDE-01',
            'oil_level' => 24.0,
            'unit' => 'cm',
        ])->assertCreated();

    $this->actingAs($admin)
        ->getJson(route('oil-level-monitoring.overview-data', ['area' => 'WWD', 'page' => 1]))
        ->assertOk()
        ->assertJsonPath('items.0.oil_level', 24)
        ->assertJsonPath('items.0.effective_status', OilLog::STATUS_CRITICAL)
        ->assertJsonPath('summary.critical_count', 1);

    // Area scoping on overview-data.
    $this->actingAs($bulPic)
        ->getJson(route('oil-level-monitoring.overview-data', ['area' => 'WWD']))
        ->assertOk()
        ->assertJsonPath('selected_area', 'BUL')
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.machine_number', 'BUL-BFM-01');

    $this->actingAs($guest)
        ->getJson(route('oil-level-monitoring.overview-data'))
        ->assertForbidden();
});
