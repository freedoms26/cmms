<?php

use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;

function auditLogMachine(array $overrides = []): Machine
{
    return Machine::create(array_merge([
        'machine_number' => 'MC-'.uniqid(),
        'machine_type' => 'NDE',
        'area' => 'WWD',
        'status' => 'ACTIVE',
    ], $overrides));
}

function auditLogCsv(array $rows): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'audit').'.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row);
    }
    fclose($handle);

    return new UploadedFile($path, 'machines.csv', 'text/csv', null, true);
}

test('a model update records who changed it with old and new values', function () {
    $admin = User::factory()->admin()->create(['name' => 'Rina Admin']);
    $machine = auditLogMachine(['status' => 'ACTIVE']);

    $this->actingAs($admin);
    $machine->update(['status' => 'INACTIVE']);

    $log = AuditLog::query()->where('event', 'updated')->forSubject($machine)->sole();

    expect($log->log_name)->toBe(AuditLog::LOG_DATA)
        ->and($log->causer_id)->toBe($admin->id)
        ->and($log->causer_name)->toBe('Rina Admin')
        ->and($log->causer_role)->toBe(User::ROLE_ADMIN)
        ->and($log->properties['old'])->toBe(['status' => 'ACTIVE'])
        ->and($log->properties['attributes'])->toBe(['status' => 'INACTIVE']);
});

test('an update that only touches timestamps writes nothing', function () {
    $machine = auditLogMachine();
    $before = AuditLog::count();

    $machine->touch();

    expect(AuditLog::count())->toBe($before);
});

test('a password change is recorded without the password or its hash', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->pic()->create();

    $this->actingAs($admin);
    $user->update(['password' => 'new-secret-password']);

    $log = AuditLog::query()->where('event', 'updated')->forSubject($user)->sole();
    $json = json_encode($log->properties);

    expect($log->properties['attributes']['password'])->toBe('[hidden]')
        ->and($json)->not->toContain('new-secret-password')
        ->and($json)->not->toContain($user->fresh()->password);
});

test('sign-in, sign-out and a failed sign-in are recorded', function () {
    $user = User::factory()->admin()->create(['email' => 'rina@example.test']);

    $this->post('/login', ['email' => 'rina@example.test', 'password' => 'wrong-password']);
    $this->post('/login', ['email' => 'rina@example.test', 'password' => 'password']);
    $this->post('/logout');

    $events = AuditLog::query()->where('log_name', AuditLog::LOG_AUTH)->orderBy('id')->pluck('event')->all();
    $failed = AuditLog::query()->where('event', 'login_failed')->sole();

    expect($events)->toBe(['login_failed', 'login', 'logout'])
        ->and($failed->properties['email'])->toBe('rina@example.test')
        ->and(json_encode($failed->properties))->not->toContain('wrong-password')
        ->and(AuditLog::query()->where('event', 'logout')->sole()->causer_id)->toBe($user->id);
});

test('an import is recorded as one entry with totals instead of one per row', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('machines.import'), ['file' => auditLogCsv([
        ['machine_number', 'machine_type', 'area', 'status', 'pm_cycle_value', 'pm_cycle_unit'],
        ['MC-A1', 'NDE', 'WWD', 'ACTIVE', '', ''],
        ['MC-A2', 'NDE', 'WWD', 'ACTIVE', '', ''],
        ['MC-A3', 'NDE', 'WWD', 'ACTIVE', '', ''],
    ])])->assertRedirect();

    $import = AuditLog::query()->where('log_name', AuditLog::LOG_IMPORT)->sole();

    expect(Machine::count())->toBe(3)
        ->and(AuditLog::query()->where('subject_type', Machine::class)->count())->toBe(0)
        ->and($import->properties['files'])->toBe(['machines.csv'])
        ->and($import->properties['counts'][Machine::class]['created'])->toBe(3)
        ->and($import->properties['result']['imported'])->toBe(3)
        ->and($import->causer_id)->toBe($admin->id);
});

test('changing role and area access records named user-management events', function () {
    $admin = User::factory()->admin()->create();
    $area = Area::query()->where('name', 'WWD')->first() ?? Area::factory()->create(['name' => 'WWD']);
    $user = User::factory()->guest()->create();

    $this->actingAs($admin)->put(route('users.update', $user), [
        'name' => $user->name,
        'email' => $user->email,
        'role' => User::ROLE_PIC,
        'area_id' => $area->id,
        'is_active' => 1,
        'password' => 'another-password-1',
        'password_confirmation' => 'another-password-1',
    ])->assertRedirect();

    $events = AuditLog::query()->where('log_name', AuditLog::LOG_USER_MANAGEMENT)->pluck('event')->all();
    $role = AuditLog::query()->where('event', 'role_changed')->sole();
    $area = AuditLog::query()->where('event', 'area_changed')->sole();

    expect($events)->toContain('role_changed', 'area_changed', 'password_reset_by_admin')
        ->and($role->properties['old']['role'])->toBe(User::ROLE_GUEST)
        ->and($role->properties['attributes']['role'])->toBe(User::ROLE_PIC)
        ->and($area->properties['attributes']['area'])->toBe('WWD')
        // One click, one batch.
        ->and(AuditLog::query()->whereNotNull('batch_uuid')->distinct()->count('batch_uuid'))->toBe(1);
});

test('only ADMIN can open the audit log', function (string $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get(route('audit-logs.index'))->assertForbidden();
    $this->actingAs($user)->get(route('audit-logs.export'))->assertForbidden();
})->with([User::ROLE_KOORDINATOR, User::ROLE_SUPERVISOR, User::ROLE_PIC, User::ROLE_GUEST]);

test('the list filters by category and shows the detail with the diff', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $machine = auditLogMachine(['machine_number' => 'MC-FILTER', 'status' => 'ACTIVE']);
    $machine->update(['status' => 'INACTIVE']);
    $updated = AuditLog::query()->where('event', 'updated')->sole();

    $this->get(route('audit-logs.index', ['category' => AuditLog::LOG_DATA]))
        ->assertOk()
        ->assertSee('Machine #'.$machine->id)
        ->assertSee('1 field changed');

    $this->get(route('audit-logs.index', ['category' => AuditLog::LOG_BACKUP]))
        ->assertOk()
        ->assertSee('No activity in this range');

    $this->get(route('audit-logs.show', $updated))
        ->assertOk()
        ->assertSee('What changed')
        ->assertSeeInOrder(['status', 'ACTIVE', 'INACTIVE']);
});

test('the CSV export follows the filters and is itself recorded', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    auditLogMachine(['machine_number' => 'MC-CSV']);

    $response = $this->get(route('audit-logs.export', ['category' => AuditLog::LOG_DATA]));
    $csv = $response->streamedContent();

    $response->assertOk();
    expect($csv)->toContain('Data change')->toContain('created')
        ->and(AuditLog::query()->where('log_name', AuditLog::LOG_EXPORT)->where('route_name', 'audit-logs.export')->exists())->toBeTrue();
});

test('a write that changes no audited model still leaves a request entry', function () {
    $admin = User::factory()->admin()->create(['name' => 'Rina Admin']);

    // Validation passes but nothing audited changes: same values as stored.
    $this->actingAs($admin)->put(route('users.update', $admin), [
        'name' => $admin->name,
        'email' => $admin->email,
        'role' => User::ROLE_ADMIN,
        'is_active' => 1,
    ])->assertRedirect();

    $entry = AuditLog::query()->where('log_name', AuditLog::LOG_REQUEST)->sole();

    expect($entry->route_name)->toBe('users.update')
        ->and($entry->method)->toBe('PUT')
        ->and($entry->properties['parameters']['user'])->toBe($admin->id)
        ->and($entry->properties['input']['email'])->toBe($admin->email)
        ->and($entry->properties['input'])->not->toHaveKey('_token');
});

test('the retention job removes entries older than 365 days', function () {
    $old = AuditLog::query()->create(['log_name' => 'data', 'description' => 'old']);
    $old->forceFill(['created_at' => now()->subDays(400)])->save();
    $recent = AuditLog::query()->create(['log_name' => 'data', 'description' => 'recent']);

    Artisan::call('activitylog:clean', ['--force' => true]);

    expect(AuditLog::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->whereKey($recent->id)->exists())->toBeTrue();
});
