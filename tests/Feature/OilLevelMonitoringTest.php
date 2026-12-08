<?php

use App\Models\Machine;
use App\Models\OilLog;
use App\Models\User;
use App\Services\OilLevelAnalyticsService;
use Illuminate\Support\Carbon;

function createWwdMachine(string $number = 'WWD-NDE-01'): Machine
{
    return Machine::create([
        'machine_number' => $number,
        'area' => 'WWD',
        'machine_type' => 'NDE',
        'description' => 'Test WWD Machine',
        'status' => 'ACTIVE',
    ]);
}

test('esp32 api rejects missing or invalid X-API-Key with 401 json', function () {
    createWwdMachine('WWD-NDE-01');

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

test('esp32 api stores oil log json and resolves liter and ultrasonic thresholds', function () {
    $machine = createWwdMachine('WWD-NDE-01');

    // Liter mode: >= 10 NORMAL, 5 - 9.99 WARNING, < 5 CRITICAL
    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'WWD-NDE-01',
            'device_id' => 'ESP32-WWD-01',
            'raw_value' => 42.3,
            'oil_level' => 12.4,
            'unit' => 'L',
        ])
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.machine_number', 'WWD-NDE-01')
        ->assertJsonPath('data.status', OilLog::STATUS_NORMAL);

    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'WWD-NDE-01',
            'device_id' => 'ESP32-WWD-01',
            'raw_value' => 30.0,
            'oil_level' => 7.5,
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', OilLog::STATUS_WARNING)
        ->assertJsonPath('data.unit', 'L');

    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'WWD-NDE-01',
            'device_id' => 'ESP32-WWD-01',
            'raw_value' => 25.0,
            'oil_level' => 4.2,
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', OilLog::STATUS_CRITICAL);

    // Ultrasonic trial mode (unit: cm): 40 NORMAL, 30 WARNING, 25 CRITICAL
    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'WWD-NDE-01',
            'device_id' => 'ESP32-ULTRA-01',
            'raw_value' => 40.0,
            'oil_level' => 40.0,
            'unit' => 'cm',
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', OilLog::STATUS_NORMAL);

    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'WWD-NDE-01',
            'device_id' => 'ESP32-ULTRA-01',
            'raw_value' => 30.0,
            'oil_level' => 30.0,
            'unit' => 'cm',
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', OilLog::STATUS_WARNING);

    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'WWD-NDE-01',
            'device_id' => 'ESP32-ULTRA-01',
            'raw_value' => 25.0,
            'oil_level' => 25.0,
            'unit' => 'cm',
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', OilLog::STATUS_CRITICAL);

    expect($machine->oilLogs()->count())->toBe(6);
    expect($machine->latestOilLog()->first()?->device_id)->toBe('ESP32-ULTRA-01');
});

test('esp32 api rejects non-WWD or unknown machine numbers with 422 json', function () {
    Machine::create([
        'machine_number' => 'BUL-01',
        'area' => 'BUL',
        'machine_type' => 'BFM',
        'status' => 'ACTIVE',
    ]);

    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'BUL-01',
            'oil_level' => 11.0,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['machine_number']);

    $this->withHeader('X-API-Key', 'test-esp32-secret-token')
        ->postJson(route('api.oil-logs.store'), [
            'machine_number' => 'UNKNOWN-99',
            'oil_level' => 11.0,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['machine_number']);
});

test('linear regression computes depletion rate dx/dt and estimated days to critical', function () {
    $machine = createWwdMachine('WWD-REG-01');
    $baseTime = Carbon::parse('2026-12-01 08:00:00');

    // Drops 2.0 L every 24 hours: 15 L -> 13 L -> 11 L.
    // Critical boundary is 5.0 L, so (11 - 5) / 2 = 3.0 days remaining.
    foreach ([0 => 15.0, 24 => 13.0, 48 => 11.0] as $hours => $level) {
        OilLog::create([
            'machine_id' => $machine->id,
            'machine_number' => $machine->machine_number,
            'device_id' => 'ESP32-REG',
            'oil_level' => $level,
            'unit' => 'L',
            'raw_value' => $level * 3,
            'status' => OilLog::resolveStatus($level, 'L'),
            'recorded_at' => $baseTime->copy()->addHours($hours),
        ]);
    }

    $service = app(OilLevelAnalyticsService::class);
    $logs = $machine->oilLogs()->orderBy('recorded_at')->get();
    $regression = $service->computeLinearRegression($logs, 'L');

    expect($regression['has_regression'])->toBeTrue()
        ->and($regression['direction'])->toBe('decreasing')
        ->and($regression['rate_per_day'])->toBe(-2.0)
        ->and($regression['days_to_critical'])->toBe(3.0)
        ->and($regression['is_already_critical'])->toBeFalse();
});

test('oil level monitoring page and sidebar link respect WWD area and role access', function () {
    $machine = createWwdMachine('WWD-UI-01');
    OilLog::create([
        'machine_id' => $machine->id,
        'machine_number' => $machine->machine_number,
        'device_id' => 'ESP32-UI',
        'oil_level' => 14.2,
        'unit' => 'L',
        'raw_value' => 45.0,
        'status' => OilLog::STATUS_NORMAL,
        'recorded_at' => now(),
    ]);

    $admin = User::factory()->admin()->create();
    $wwdKoordinator = User::factory()->koordinator()->forArea('WWD')->create();
    $wwdPic = User::factory()->pic()->forArea('WWD')->create();
    $supervisor = User::factory()->supervisor()->create();
    $bulPic = User::factory()->pic()->forArea('BUL')->create();
    $guest = User::factory()->guest()->create();

    foreach ([$admin, $wwdKoordinator, $wwdPic, $supervisor] as $allowedUser) {
        $response = $this->actingAs($allowedUser)->get(route('oil-level-monitoring.index'));
        $response->assertOk()
            ->assertSee('Oil Level Monitoring')
            ->assertSee('WWD-UI-01');

        $html = $response->getContent();
        $routeUrl = preg_quote(route('oil-level-monitoring.index'), '/');
        expect($html)->toMatch('/href="'.$routeUrl.'"\s+class="[^"]*bg-sidebar-active/');

        $this->actingAs($allowedUser)
            ->getJson(route('oil-level-monitoring.data', ['machine' => 'WWD-UI-01', 'period' => '24h', 'interval' => '5m']))
            ->assertOk()
            ->assertJsonPath('selected_machine_number', 'WWD-UI-01')
            ->assertJsonPath('detail.latest.oil_level', 14.2);
    }

    $this->actingAs($bulPic)->get(route('oil-level-monitoring.index'))->assertForbidden();
    $this->actingAs($guest)->get(route('oil-level-monitoring.index'))->assertForbidden();

    // Non-WWD user should not see the Oil Level Monitoring menu in their sidebar.
    $bulDashboard = $this->actingAs($bulPic)->get(route('dashboard'));
    $bulDashboard->assertOk()->assertDontSee('Oil Level Monitoring');
});

test('oil level monitoring supports period=all including older readings', function () {
    $machine = createWwdMachine('WWD-OLD-01');
    OilLog::create([
        'machine_id' => $machine->id,
        'machine_number' => $machine->machine_number,
        'device_id' => 'ESP32-OLD',
        'oil_level' => 16.0,
        'unit' => 'L',
        'status' => OilLog::STATUS_NORMAL,
        'recorded_at' => now()->subDays(45),
    ]);
    OilLog::create([
        'machine_id' => $machine->id,
        'machine_number' => $machine->machine_number,
        'device_id' => 'ESP32-OLD',
        'oil_level' => 12.0,
        'unit' => 'L',
        'status' => OilLog::STATUS_NORMAL,
        'recorded_at' => now()->subHours(2),
    ]);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson(route('oil-level-monitoring.data', ['machine' => 'WWD-OLD-01', 'period' => '24h']))
        ->assertOk()
        ->assertJsonCount(1, 'detail.series');

    $this->actingAs($admin)
        ->getJson(route('oil-level-monitoring.data', ['machine' => 'WWD-OLD-01', 'period' => 'all']))
        ->assertOk()
        ->assertJsonCount(2, 'detail.series')
        ->assertJsonPath('detail.regression.has_regression', true);
});
