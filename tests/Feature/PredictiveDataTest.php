<?php

use App\Exports\PredictiveDataTemplateExport;
use App\Models\PredictiveData;
use App\Models\PredictiveWorkOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once __DIR__.'/../Support/predictive_helpers.php';

uses(RefreshDatabase::class);

function pdPayload(array $overrides = []): array
{
    return array_merge([
        'machine_number' => 'NDE-001',
        'periode' => '1',
        'year' => '2026',
        'failure_description' => 'High vibration on the motor side',
        'grade' => 'Fault',
        'fault_id' => 'F-001',
        'recommendation' => 'Check the bearing',
        'pic_analyze' => 'Analyst',
        'date_measure' => '2026-11-10',
        'order_number' => '4100012345',
        'category' => 'VIBRATION',
    ], $overrides);
}

/** One CSV line per row; keys follow the import headers, missing ones stay empty. */
function pdImport($test, $user, array $rows, ?array $headers = null)
{
    $headers ??= array_values(PredictiveData::COLUMNS);
    $lines = [implode(',', $headers)];

    foreach ($rows as $row) {
        $values = array_merge([
            'machine_number' => 'NDE-001', 'machine_type' => '', 'periode' => '', 'year' => '', 'failure_description' => '',
            'grade' => '', 'fault_id' => '', 'recommendation' => '', 'pic_analyze' => '', 'date_measure' => '2026-11-10',
            'order_number' => '', 'category' => 'Vibration',
        ], $row);
        $lines[] = implode(',', array_map(fn ($key) => $values[$key], array_keys(PredictiveData::COLUMNS)));
    }

    return $test->actingAs($user)->post(route('predictive.data.import'), [
        'file' => UploadedFile::fake()->createWithContent('data.csv', implode("\n", $lines)),
    ]);
}

beforeEach(fn () => pvMachine());

it('creates one WO in the matching category for a Fault row with an Order Number', function (string $type) {
    $this->actingAs(pvUser('ADMIN'))->post(route('predictive.data.store'), pdPayload(['category' => $type, 'grade' => ' fAuLt ']))
        ->assertSessionHasNoErrors();

    $wo = PredictiveWorkOrder::sole();
    expect($wo->category)->toBe($type)
        ->and($wo->order_number)->toBe('4100012345')
        ->and($wo->wo_date->toDateString())->toBe('2026-11-10')
        ->and($wo->due_date->toDateString())->toBe('2026-11-24')
        ->and($wo->problem_description)->toBe('High vibration on the motor side')
        ->and($wo->status)->toBe('OPEN')
        ->and(PredictiveData::sole()->work_order_id)->toBe($wo->id)
        ->and(PredictiveData::sole()->machine_type)->toBe('NDE');
})->with(['VIBRATION', 'AIR_LEAKED']);

it('creates no WO when the Grade is not Fault, or the Order Number or description is empty', function (array $overrides) {
    $this->actingAs(pvUser('ADMIN'))->post(route('predictive.data.store'), pdPayload($overrides))->assertSessionHasNoErrors();

    expect(PredictiveData::count())->toBe(1)->and(PredictiveWorkOrder::count())->toBe(0);
})->with([
    'other grade' => [['grade' => 'Alert']],
    'no order' => [['order_number' => '']],
    'no description' => [['failure_description' => '']],
]);

it('creates the WO once when the Order Number is filled in later by edit', function () {
    $admin = pvUser('ADMIN');
    $this->actingAs($admin)->post(route('predictive.data.store'), pdPayload(['order_number' => '']));
    $row = PredictiveData::sole();

    $this->actingAs($admin)->put(route('predictive.data.update', $row), pdPayload())->assertSessionHasNoErrors();
    $this->actingAs($admin)->put(route('predictive.data.update', $row), pdPayload(['recommendation' => 'Replace it']))->assertSessionHasNoErrors();

    expect(PredictiveWorkOrder::count())->toBe(1)->and($row->fresh()->recommendation)->toBe('Replace it');
});

it('keeps the WO unchanged and the key fields locked after it is created', function () {
    $admin = pvUser('ADMIN');
    $this->actingAs($admin)->post(route('predictive.data.store'), pdPayload());
    $row = PredictiveData::sole();

    foreach (['order_number' => '999', 'category' => 'AIR_LEAKED', 'date_measure' => '2026-11-11'] as $field => $value) {
        $this->actingAs($admin)->put(route('predictive.data.update', $row), pdPayload([$field => $value]))
            ->assertSessionHasErrors($field);
    }

    $this->actingAs($admin)->put(route('predictive.data.update', $row), pdPayload(['grade' => 'Good', 'failure_description' => 'Changed']))
        ->assertSessionHasNoErrors();

    expect(PredictiveWorkOrder::sole()->problem_description)->toBe('High vibration on the motor side')
        ->and($row->fresh()->grade)->toBe('Good');
});

it('rejects a duplicate key and a duplicate Order Number from the form', function () {
    $admin = pvUser('ADMIN');
    pvMachine('NDE-002');
    $this->actingAs($admin)->post(route('predictive.data.store'), pdPayload());

    $this->actingAs($admin)->post(route('predictive.data.store'), pdPayload(['order_number' => '2']))->assertSessionHasErrors('date_measure');
    $this->actingAs($admin)->post(route('predictive.data.store'), pdPayload(['machine_number' => 'NDE-002']))->assertSessionHasErrors('order_number');

    expect(PredictiveData::count())->toBe(1);
});

it('keeps the row without a WO when the Order Number belongs to another WO', function () {
    pvWo(['order_number' => '4100012345']);

    $this->actingAs(pvUser('ADMIN'))->post(route('predictive.data.store'), pdPayload())->assertSessionHasNoErrors();

    expect(PredictiveData::sole()->work_order_id)->toBeNull()
        ->and(PredictiveData::query()->withOrderUsage()->sole()->woState())->toBe(PredictiveData::WO_ORDER_TAKEN)
        ->and(PredictiveWorkOrder::count())->toBe(1);
});

it('does not recreate a deleted WO, and deleting a row keeps its WO', function () {
    $admin = pvUser('ADMIN');
    $this->actingAs($admin)->post(route('predictive.data.store'), pdPayload());
    PredictiveWorkOrder::sole()->delete();
    $row = PredictiveData::sole();

    pdImport($this, $admin, [['grade' => 'Fault', 'recommendation' => 'Again']]);

    expect(PredictiveWorkOrder::count())->toBe(0)->and($row->fresh()->woState())->toBe(PredictiveData::WO_DELETED);

    $this->actingAs($admin)->post(route('predictive.data.store'), pdPayload(['date_measure' => '2026-12-01', 'order_number' => '2']));
    $second = PredictiveData::where('order_number', '2')->sole();
    $this->actingAs($admin)->delete(route('predictive.data.destroy', $second))->assertRedirect();

    expect(PredictiveWorkOrder::count())->toBe(1);
});

it('imports new rows, keeps saved values for empty cells, and creates the WO on re-import', function () {
    $admin = pvUser('ADMIN');

    pdImport($this, $admin, [['grade' => 'Fault', 'failure_description' => 'Loose base', 'periode' => 'P1', 'year' => '2026', 'machine_type' => 'IGNORED']]);
    expect(PredictiveWorkOrder::count())->toBe(0);

    pdImport($this, $admin, [['order_number' => '4100099999', 'date_measure' => '10-11-2026', 'category' => '']]);
    pdImport($this, $admin, [['order_number' => '4100099999']]);

    $row = PredictiveData::sole();
    expect($row->grade)->toBe('Fault')
        ->and($row->periode)->toBe('P1')
        ->and($row->machine_type)->toBe('NDE')
        ->and(PredictiveWorkOrder::sole()->order_number)->toBe('4100099999')
        ->and(session('predictive_data_import_result'))->toMatchArray(['created' => 0, 'updated' => 0, 'unchanged' => 1, 'failed' => 0, 'workOrders' => 0]);
});

it('ignores a changed Order Number on a locked row but updates the rest', function () {
    $admin = pvUser('ADMIN');
    pdImport($this, $admin, [['grade' => 'Fault', 'failure_description' => 'Loose base', 'order_number' => '1']]);
    pdImport($this, $admin, [['order_number' => '2', 'recommendation' => 'Tighten']]);

    expect(PredictiveData::sole()->order_number)->toBe('1')
        ->and(PredictiveData::sole()->recommendation)->toBe('Tighten')
        ->and(PredictiveWorkOrder::sole()->order_number)->toBe('1')
        ->and(session('predictive_data_import_result')['details'][0]['reason'])->toContain('locked');
});

it('fails bad import rows without stopping the good ones', function () {
    $admin = pvUser('ADMIN');
    pvMachine('NDE-002');
    pdImport($this, $admin, [['recommendation' => 'first']]);

    pdImport($this, $admin, [
        ['category' => 'Air Leaked', 'recommendation' => 'overwrite'],          // same key, other type
        ['machine_number' => 'NDE-002'],                                        // good
        ['machine_number' => 'NDE-002'],                                        // duplicate in file
        ['machine_number' => 'UNKNOWN'],
        ['date_measure' => 'yesterday'],
        ['date_measure' => '2026-11-12', 'category' => ''],                     // new row without type
        ['date_measure' => '2026-11-13', 'category' => 'Noise'],
        ['date_measure' => '2026-11-14', 'category' => 'Air Leak'],             // good
    ]);

    expect(session('predictive_data_import_result'))->toMatchArray(['created' => 2, 'failed' => 6])
        ->and(PredictiveData::count())->toBe(3)
        ->and(PredictiveData::whereDate('date_measure', '2026-11-10')->where('machine_number', 'NDE-001')->sole()->recommendation)->toBe('first');
});

it('rejects an import whose headers are not in the template order', function () {
    $headers = array_values(PredictiveData::COLUMNS);
    [$headers[0], $headers[1]] = [$headers[1], $headers[0]];

    pdImport($this, pvUser('ADMIN'), [[]], $headers);

    expect(session('predictive_data_import_result')['fatal'])->toContain('in this order')
        ->and(PredictiveData::count())->toBe(0);
});

it('offers a template with the 12 headers in order', function () {
    expect((new PredictiveDataTemplateExport)->array()[0])->toBe([
        'Machine Number', 'Machine Type', 'Periode', 'Year', 'Failure Description', 'Grade', 'Fault ID',
        'Recommendation', 'PIC analyze', 'Date measure', 'Order Number', 'Predictive Type',
    ]);

    Excel::fake();
    $this->actingAs(pvUser('ADMIN'))->get(route('import-templates.download', 'predictive-data'))->assertOk();
    Excel::assertDownloaded('predictive_data_import_template.xlsx');
});

it('shows the tab with the columns in order, view only for PIC and Supervisor', function (string $role) {
    $this->actingAs(pvUser('ADMIN'))->post(route('predictive.data.store'), pdPayload());
    $row = PredictiveData::sole();
    $user = $role === 'SUPERVISOR'
        ? User::factory()->create(['role' => User::ROLE_SUPERVISOR])
        : pvUser($role, started: false);

    $this->actingAs($user)->get(route('predictive.index', ['tab' => 'data']))
        ->assertOk()
        ->assertSeeInOrder(array_values(PredictiveData::COLUMNS))
        ->assertSee('4100012345')
        ->assertSee('View WO')
        ->assertDontSee('Import Data')
        ->assertDontSee('DO YOU WANT TO START ACTION PREDICTIVE?');

    $this->actingAs($user)->post(route('predictive.data.store'), pdPayload())->assertForbidden();
    $this->actingAs($user)->put(route('predictive.data.update', $row), pdPayload())->assertForbidden();
    $this->actingAs($user)->delete(route('predictive.data.destroy', $row))->assertForbidden();
    pdImport($this, $user, [[]])->assertForbidden();
})->with(['PIC', 'SUPERVISOR']);

it('keeps a Koordinator inside their own area', function () {
    $koordinator = pvUser('KOORDINATOR');
    $other = $koordinator->area->name === 'WWD' ? 'BWD' : 'WWD';
    pvMachine('OTHER-1', $other);
    $this->actingAs(pvUser('ADMIN'))->post(route('predictive.data.store'), pdPayload(['machine_number' => 'OTHER-1']));
    $foreign = PredictiveData::sole();
    $this->flushSession(); // drops the Admin's "saved" flash, which names the machine

    $this->actingAs($koordinator)->get(route('predictive.index', ['tab' => 'data']))->assertDontSee('OTHER-1');
    $this->actingAs($koordinator)->put(route('predictive.data.update', $foreign), pdPayload())->assertForbidden();
    $this->actingAs($koordinator)->delete(route('predictive.data.destroy', $foreign))->assertForbidden();
    $this->actingAs($koordinator)->post(route('predictive.data.store'), pdPayload(['machine_number' => 'OTHER-1', 'date_measure' => '2026-12-01']))
        ->assertSessionHasErrors('machine_number');

    pdImport($this, $koordinator, [['machine_number' => 'OTHER-1', 'recommendation' => 'x']]);
    expect(session('predictive_data_import_result')['failed'])->toBe(1)->and($foreign->fresh()->recommendation)->toBe('Check the bearing');
});

it('renders the add and edit forms for an Admin and reopens the form after an error', function () {
    $admin = pvUser('ADMIN');

    $this->actingAs($admin)->get(route('predictive.index', ['tab' => 'data']))
        ->assertOk()->assertSee('No predictive data yet.')->assertSee('Add Data')->assertSee('Import Data')
        ->assertDontSee('Import WO');

    $this->actingAs($admin)->from(route('predictive.index', ['tab' => 'data']))->followingRedirects()
        ->post(route('predictive.data.store'), pdPayload(['machine_number' => 'NOPE', '_data_form' => 'new']))
        ->assertSee('Machine Number not found in Machine Master.');

    $this->actingAs($admin)->get(route('predictive.index', ['tab' => 'data', 'grade' => 'Nothing']))
        ->assertSee('No data matches these filters.');
});

it('reads dd-mm-yy as day, month, and 20yy', function (string $cell, string $expected) {
    pdImport($this, pvUser('ADMIN'), [['date_measure' => $cell]]);

    expect(PredictiveData::sole()->date_measure->toDateString())->toBe($expected);
})->with([
    ['24-02-26', '2026-02-24'],
    ['05-03-26', '2026-03-05'],
    ['01-02-03', '2003-02-01'],
    ['31-12-25', '2025-12-31'],
    ['4-2-26', '2026-02-04'],
    ['24/02/26', '2026-02-24'],
    ['24-02-2026', '2026-02-24'],
    ['2026-02-24', '2026-02-24'],
]);

it('fails an impossible or unreadable date instead of saving a wrong one', function (string $cell) {
    pdImport($this, pvUser('ADMIN'), [['date_measure' => $cell]]);

    expect(PredictiveData::count())->toBe(0)
        ->and(session('predictive_data_import_result')['details'][0]['reason'])->toContain('Date measure format not recognised');
})->with(['31-02-26', '24-13-26', '2026-24-02', '24-02-026', '24-02/26', '24-02-0026']);

it('reads a real Excel file whether the date is a date cell, a formula, or dd-mm-yy text', function (string $extension, string $writer) {
    if ($extension === 'xlsx' && ! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('PHP zip extension is not installed, so .xlsx files cannot be read.');
    }

    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet();
    $sheet->fromArray(array_values(PredictiveData::COLUMNS));
    foreach (range(2, 4) as $line) {
        $sheet->setCellValue("A{$line}", 'NDE-001')->setCellValue("L{$line}", 'Vibration');
    }
    // A true date cell, shown as dd-mm-yy in Excel.
    $sheet->setCellValue('J2', ExcelDate::formattedPHPToExcel(2026, 2, 24));
    // The same display typed into a text cell.
    $sheet->setCellValueExplicit('J3', '25-02-26', DataType::TYPE_STRING);
    $sheet->setCellValue('J4', '=DATE(2026,2,26)');
    $sheet->getStyle('J2:J4')->getNumberFormat()->setFormatCode('dd-mm-yy');
    expect($sheet->getCell('J2')->getFormattedValue())->toBe('24-02-26');

    $path = tempnam(sys_get_temp_dir(), 'pd').'.'.$extension;
    (new ($writer)($book))->save($path);

    $this->actingAs(pvUser('ADMIN'))->post(route('predictive.data.import'), [
        'file' => new UploadedFile($path, 'data.'.$extension, null, null, true),
    ]);
    unlink($path);

    expect(session('predictive_data_import_result'))->toMatchArray(['created' => 3, 'failed' => 0])
        ->and(PredictiveData::orderBy('date_measure')->get()->map(fn ($r) => $r->date_measure->toDateString())->all())
        ->toBe(['2026-02-24', '2026-02-25', '2026-02-26']);
})->with([
    'xls' => ['xls', Xls::class],
    'xlsx' => ['xlsx', Xlsx::class],
]);

it('imports every date in the downloadable template', function () {
    pvMachine('WWD-001');
    pvMachine('WWD-002');
    $lines = array_map(fn ($row) => implode(',', $row), (new PredictiveDataTemplateExport)->array());

    $this->actingAs(pvUser('ADMIN'))->post(route('predictive.data.import'), [
        'file' => UploadedFile::fake()->createWithContent('template.csv', implode("\n", $lines)),
    ]);

    expect(session('predictive_data_import_result'))->toMatchArray(['created' => 2, 'failed' => 0])
        ->and(PredictiveData::first()->date_measure->toDateString())->toBe('2026-11-10');
});

// Excel writes CSV differently depending on the regional settings and "Save As" choice.
it('imports the CSV variants Excel produces', function (string $delimiter, string $prefix, ?string $encoding) {
    $row = ['NDE-001', '', 'P1', '2026', 'Suhu 80° pada motor, sisi kiri', 'Fault', 'F-1', 'Cek bearing; ganti', 'Analyst', '24-02-26', '4100012345', 'Vibration'];

    $handle = fopen('php://temp', 'r+');
    fputcsv($handle, array_values(PredictiveData::COLUMNS), $delimiter, '"', '');
    fputcsv($handle, $row, $delimiter, '"', '');
    rewind($handle);
    $body = str_replace("\n", "\r\n", stream_get_contents($handle));
    $body = $prefix.($encoding ? mb_convert_encoding($body, $encoding, 'UTF-8') : $body);

    $this->actingAs(pvUser('ADMIN'))->post(route('predictive.data.import'), [
        'file' => UploadedFile::fake()->createWithContent('data.csv', $body),
    ]);

    $saved = PredictiveData::sole();
    expect($saved->date_measure->toDateString())->toBe('2026-02-24')
        ->and($saved->failure_description)->toBe('Suhu 80° pada motor, sisi kiri')
        ->and($saved->recommendation)->toBe('Cek bearing; ganti')
        ->and(PredictiveWorkOrder::sole()->order_number)->toBe('4100012345');
})->with([
    'comma' => [',', '', null],
    'semicolon' => [';', '', null],
    'tab' => ["\t", '', null],
    'comma, UTF-8 with BOM' => [',', "\xEF\xBB\xBF", null],
    'semicolon, UTF-8 with BOM' => [';', "\xEF\xBB\xBF", null],
    'semicolon, Windows-1252' => [';', '', 'Windows-1252'],
]);
