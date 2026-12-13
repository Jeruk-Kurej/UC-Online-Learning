<?php

use App\Factories\ImporterFactory;
use App\Imports\FormResponseImport;
use App\Imports\UCOStudentImport;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Events\ImportFailed;
use Maatwebsite\Excel\Facades\Excel;
use Monolog\Handler\TestHandler;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// --- Helpers: build real temporary CSV and XLSX files with made-up rows ---

function makeXlsxFile(string $name, array $rows): UploadedFile
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    foreach ($rows as $rowIndex => $row) {
        foreach ($row as $colIndex => $value) {
            $sheet->setCellValue([$colIndex + 1, $rowIndex + 1], $value);
        }
    }

    $tmp = tempnam(sys_get_temp_dir(), 'uco_xlsx_').'.xlsx';
    (new Xlsx($spreadsheet))->save($tmp);
    $spreadsheet->disconnectWorksheets();

    $content = file_get_contents($tmp);
    @unlink($tmp);

    return UploadedFile::fake()->createWithContent($name, $content);
}

function makeCsvFile(string $name, array $rows): UploadedFile
{
    $handle = fopen('php://temp', 'r+');
    foreach ($rows as $row) {
        fputcsv($handle, $row, ',', '"', '');
    }
    rewind($handle);
    $content = stream_get_contents($handle);
    fclose($handle);

    return UploadedFile::fake()->createWithContent($name, $content);
}

function formSampleRows(): array
{
    return [
        ['Timestamp', 'Email Address', 'Full Name', 'Category', 'Business Name'],
        ['2026-05-23 10:00:00', 'madeup@example.test', 'Made Up Person', 'Entrepreneur', 'Made Up Venture'],
    ];
}

function ucoSampleRows(): array
{
    return [
        ['', ''],
        ['source-left.csv', 'source-right.csv'],
        ['NIS', 'Prodi', 'Sub Prodi', 'Name', 'Edu Level', 'Email'],
        ['NIS-101', 'IBM', 'IBM-Online', 'Made Up Student', 'S1', 'student@example.test'],
    ];
}

function campusExportRows(): array
{
    return [
        ['No', 'NISN', 'Prodi', 'Angkatan', 'Name', 'Email'],
        ['1', '0012345678', 'IBM', '2024', 'Campus Student', 'campus@example.test'],
    ];
}

// --- Header detection: Form Response and UCO Student Profile as CSV and XLSX ---

test('each valid layout is chosen from its header row for both CSV and XLSX regardless of misleading file names', function (string $kind, string $name, array $rows, string $expectedClass, ?string $expectedFileName) {
    $file = $kind === 'xlsx' ? makeXlsxFile($name, $rows) : makeCsvFile($name, $rows);
    $importer = ImporterFactory::make($file->getRealPath(), 'hdr-id', $file->getClientOriginalName());

    expect($importer)->toBeInstanceOf($expectedClass);
    if ($expectedFileName !== null) {
        expect($importer->fileName)->toBe($expectedFileName);
    }
})->with([
    'form CSV named UCO Student' => ['csv', 'UCO Student Profile.csv', formSampleRows(), FormResponseImport::class, 'entrepreneur.csv'],
    'form XLSX named UCO Student' => ['xlsx', 'UCO Student Profile.xlsx', formSampleRows(), FormResponseImport::class, 'entrepreneur.xlsx'],
    'form intrapreneur XLSX named Student Intrapreneur' => ['xlsx', 'Student Intrapreneur.xlsx', formSampleRows(), FormResponseImport::class, 'intrapreneur.xlsx'],
    'UCO CSV named Copy of Entrepreneur' => ['csv', 'Copy of Entrepreneur.csv', ucoSampleRows(), UCOStudentImport::class, null],
    'UCO XLSX named Copy of Entrepreneur' => ['xlsx', 'Copy of Entrepreneur.xlsx', ucoSampleRows(), UCOStudentImport::class, null],
]);

// --- Unknown and campus layouts are refused ---

test('unknown layouts and the campus student export are refused with HTTP 422, nothing queued and the uploaded file deleted', function (string $route, string $kind, string $name, array $rows) {
    Storage::fake('local');
    Excel::shouldReceive('queueImport')->never();
    $file = $kind === 'xlsx' ? makeXlsxFile($name, $rows) : makeCsvFile($name, $rows);

    $response = $this->actingAs(User::factory()->admin()->create())
        ->postJson(route($route), ['file' => $file]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['file'])
        ->assertSessionMissing('active_user_import_id')
        ->assertSessionMissing('active_import');

    $message = $response->json('message');
    expect($message)->toContain('Email Address')
        ->toContain('Full Name')
        ->toContain('NIS')
        ->toContain('Sub Prodi')
        ->toContain('Name');
    expect(Storage::disk('local')->allFiles('imports'))->toBe([]);
})->with([
    'users: campus CSV' => ['users.import', 'csv', 'UCO Campus Export.csv', campusExportRows()],
    'users: campus XLSX' => ['users.import', 'xlsx', 'UCO Student Campus.xlsx', campusExportRows()],
    'businesses: campus XLSX' => ['businesses.import', 'xlsx', 'Copy of Entrepreneur.xlsx', campusExportRows()],
    'users: arbitrary CSV' => ['users.import', 'csv', 'random.csv', [['Col A', 'Col B'], ['1', '2']]],
    'businesses: arbitrary XLSX' => ['businesses.import', 'xlsx', 'random.xlsx', [['Col A', 'Col B'], ['1', '2']]],
]);

test('a direct ImporterFactory call refuses an unknown sheet with a ValidationException naming the expected columns', function () {
    $file = makeCsvFile('campus.csv', campusExportRows());

    expect(fn () => ImporterFactory::make($file->getRealPath(), 'bad-id', 'campus.csv'))
        ->toThrow(ValidationException::class, 'Email Address');
});

// --- ImportFailed marks cached progress as failed ---

test('ImportFailed sets cached progress status to failed with a plain message so the progress card stops polling', function () {
    Log::spy();
    Cache::put('import_fail-evt', ['status' => 'processing', 'errors' => []], 60);
    $importer = new UCOStudentImport('fail-evt');

    ($importer->registerEvents()[ImportFailed::class])(new ImportFailed(new RuntimeException('boom')));

    $state = Cache::get('import_fail-evt');
    expect($state['status'])->toBe('failed')
        ->and($state['errors'])->toHaveCount(1)
        ->and($state['errors'][0])->toBeString()->not->toBe('');
});

// --- startImport catches Throwable without leaking personal data or SQL to logs ---

test('a PHP Error while queueing is caught by startImport and returns 500 JSON with success false', function (string $route) {
    Storage::fake('local');
    Log::spy();
    Excel::shouldReceive('queueImport')->once()->andThrow(new Error('engine failure'));

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route($route), ['file' => makeCsvFile('entrepreneur.csv', formSampleRows())])
        ->assertStatus(500)
        ->assertExactJson(['success' => false, 'message' => 'Import failed: engine failure'])
        ->assertSessionMissing('active_user_import_id')
        ->assertSessionMissing('active_import');

    expect(Storage::disk('local')->allFiles('imports'))->toBe([]);
})->with(['users.import', 'businesses.import']);

test('startImport log line does not leak personal data or SQL with bound values on QueryException', function () {
    Storage::fake('local');
    config(['logging.default' => 'privacy', 'logging.channels.privacy' => ['driver' => 'monolog', 'handler' => TestHandler::class, 'level' => 'debug']]);
    Log::forgetChannel('privacy');
    $handler = Log::channel('privacy')->getLogger()->getHandlers()[0];

    $queryException = new QueryException(
        'mysql',
        'insert into `jobs` (`payload`) values (?)',
        ['secret-person@example.test'],
        new Exception("Data too long for column 'payload' at row 1")
    );
    Excel::shouldReceive('queueImport')->once()->andThrow($queryException);

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('users.import'), ['file' => makeCsvFile('entrepreneur.csv', formSampleRows())])
        ->assertStatus(500)
        ->assertJson(['success' => false]);

    $logged = collect($handler->getRecords())->map(fn ($r) => $r->message.' '.json_encode($r->context))->implode("\n");
    expect($logged)->toContain("Data too long for column 'payload' at row 1")
        ->not->toContain('insert into')
        ->not->toContain('secret-person@example.test');
});

// --- Separators and tabs ---

function makeTabbedXlsx(array $tabs): string
{
    $spreadsheet = new Spreadsheet;
    $spreadsheet->removeSheetByIndex(0);
    foreach ($tabs as $title => $rows) {
        $spreadsheet->createSheet()->setTitle($title)->fromArray($rows);
    }

    $path = tempnam(sys_get_temp_dir(), 'uco_tabs_');
    (new Xlsx($spreadsheet))->save($path);
    $spreadsheet->disconnectWorksheets();

    return $path;
}

test('a form CSV separated by semicolons is accepted and imported', function () {
    $content = implode("\n", array_map(fn (array $row) => implode(';', $row), formSampleRows()))."\n";

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('users.import'), ['file' => UploadedFile::fake()->createWithContent('responses.csv', $content)])
        ->assertOk()
        ->assertJson(['success' => true, 'format' => 'Form Response']);

    $this->assertDatabaseHas('users', ['email' => 'madeup@example.test', 'name' => 'Made Up Person']);
});

test('a spreadsheet with several tabs is judged by all of them', function (array $tabs, ?string $expected) {
    $path = makeTabbedXlsx($tabs);

    try {
        $importer = ImporterFactory::make($path, 'id-tabs', 'sheet.xlsx');
    } catch (ValidationException) {
        $importer = null;
    } finally {
        unlink($path);
    }

    expect($importer ? $importer::class : null)->toBe($expected);
})->with([
    'form beside a summary tab' => [['Summary' => [['Total'], [1]], 'Form' => formSampleRows()], FormResponseImport::class],
    'UCO beside an empty tab' => [['Students' => ucoSampleRows(), 'Empty' => []], UCOStudentImport::class],
    'UCO beside a campus tab' => [['Students' => ucoSampleRows(), 'Campus' => [['NIS', 'NISN', 'Prodi', 'Sub Prodi', 'Name'], ['1', '2', 'P', 'S', 'Made Up']]], null],
]);

test('a long form CSV full of links and multi-line answers is recognised', function (string $separator) {
    $header = array_merge(['Timestamp', 'Email Address', 'Full Name', 'Category'], array_map(fn (int $i) => "Question {$i}", range(1, 66)));
    $answer = "Open: 08:00, 12:00; 16:00\nhttps://files.example.test/a?b=c:d;e,f\nSaid: \"fine\"";
    $handle = fopen('php://temp', 'r+');
    foreach ([$header, ...array_fill(0, 45, array_fill(0, 70, $answer))] as $row) {
        fputcsv($handle, $row, $separator, '"', '');
    }
    $file = UploadedFile::fake()->createWithContent('responses.csv', stream_get_contents($handle, offset: 0));

    expect(ImporterFactory::make($file->getRealPath(), 'id-long', 'responses.csv'))->toBeInstanceOf(FormResponseImport::class);
})->with(['comma' => ',', 'semicolon' => ';']);
