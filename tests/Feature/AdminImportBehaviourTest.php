<?php

use App\Factories\ImporterFactory;
use App\Imports\FormResponseImport;
use App\Imports\UCOStudentImport;
use App\Jobs\UploadImageToCloudinaryJob;
use App\Models\Business;
use App\Models\Category;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStartRow;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Events\BeforeImport;
use Maatwebsite\Excel\Events\ImportFailed;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Reader;

// --- Shared setup: logs are spied so nothing reaches storage/logs ---

beforeEach(fn () => Log::spy());

function impFile(string $name, string $content = "Timestamp,Full Name\n2026-01-01,Test\n"): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

function impUcoCsv(): string
{
    return ",\nsource-left.csv,source-right.csv\nNIS,Prodi,Sub Prodi,Name\nX1,Prodi A,Sub A,Made Up\n";
}

function impUcoRow(array $cells): array
{
    return array_replace(array_fill(0, 50, null), $cells);
}

function impStoredSheet(): string
{
    $files = Storage::disk('local')->allFiles('imports');
    expect($files)->toHaveCount(1);

    return $files[0];
}

function impUploadedPath(object $importer): ?string
{
    return (fn () => $this->uploadedPath)->call($importer);
}

function impReader(array $rowsPerSheet): Reader
{
    $reader = Mockery::mock(Reader::class);
    $reader->shouldReceive('getTotalRows')->andReturn($rowsPerSheet);

    return $reader;
}

// --- Who may import ---

test('guests are sent to the home page, where the login lives, by every import address and nothing is stored or queued', function (string $method, string $uri) {
    Storage::fake('local');
    Excel::shouldReceive('queueImport')->never();

    $this->call($method, $uri, [], [], ['file' => impFile('entrepreneur.csv')])->assertRedirect('/');

    expect(Storage::disk('local')->allFiles('imports'))->toBe([]);
})->with([
    'user import' => ['POST', '/admin/users/import'],
    'business import' => ['POST', '/admin/business/import'],
    'import check' => ['GET', '/import-progress/check'],
    'import progress' => ['GET', '/import-progress/some-id'],
    'import clear' => ['POST', '/clear-active-import'],
]);

test('a guest asking for JSON gets 401 from every import address', function (string $method, string $uri) {
    $this->json($method, $uri)->assertStatus(401)->assertExactJson(['message' => 'Unauthenticated.']);
})->with([
    'user import' => ['POST', '/admin/users/import'],
    'business import' => ['POST', '/admin/business/import'],
    'import check' => ['GET', '/import-progress/check'],
    'import progress' => ['GET', '/import-progress/some-id'],
    'import clear' => ['POST', '/clear-active-import'],
]);

test('a signed-in student gets 403 from every import address and nothing is stored or queued', function (string $method, string $uri) {
    Storage::fake('local');
    Excel::shouldReceive('queueImport')->never();

    $this->actingAs(User::factory()->create())->call($method, $uri, [], [], ['file' => impFile('entrepreneur.csv')])->assertForbidden();

    expect(Storage::disk('local')->allFiles('imports'))->toBe([]);
})->with([
    'user import' => ['POST', '/admin/users/import'],
    'business import' => ['POST', '/admin/business/import'],
    'import check' => ['GET', '/import-progress/check'],
    'import progress' => ['GET', '/import-progress/some-id'],
    'import clear' => ['POST', '/clear-active-import'],
]);

// --- User import: validation ---

test('the user import refuses a missing file, a pdf and a sheet over 10 MB with these messages', function () {
    Storage::fake('local');
    Excel::fake();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->from('/admin/users')->post(route('users.import'), [])
        ->assertRedirect('/admin/users')->assertSessionHasErrors(['file' => 'The file field is required.']);
    $this->actingAs($admin)->post(route('users.import'), ['file' => UploadedFile::fake()->create('sheet.pdf', 5, 'application/pdf')])
        ->assertSessionHasErrors(['file' => 'The file field must be a file of type: xlsx, xls, csv, txt.']);
    $this->actingAs($admin)->post(route('users.import'), ['file' => UploadedFile::fake()->create('big.csv', 10241)])
        ->assertSessionHasErrors(['file' => 'The file field must not be greater than 10240 kilobytes.']);

    expect(Storage::disk('local')->allFiles('imports'))->toBe([]);
});

test('the user import answers a JSON validation failure with 422 and the file error', function () {
    $this->actingAs(User::factory()->admin()->create())->postJson(route('users.import'), [])
        ->assertStatus(422)->assertJsonValidationErrors(['file' => 'The file field is required.']);
});

test('the user import accepts a txt sheet and a 10 MB sheet', function (string $name, int $kilobytes) {
    Storage::fake('local');
    Excel::fake();

    $this->actingAs(User::factory()->admin()->create())->postJson(route('users.import'), ['file' => UploadedFile::fake()->create($name, $kilobytes)])
        ->assertOk()->assertJson(['success' => true, 'format' => 'Form Response']);
})->with([
    'txt' => ['sheet.txt', 1],
    'exactly 10240 KB' => ['big.csv', 10240],
]);

// --- User import: queued ---

test('the user import stores the sheet under imports, queues the form importer on the local disk and answers JSON', function () {
    Storage::fake('local');
    Excel::fake();

    $response = $this->actingAs(User::factory()->admin()->create())->postJson(route('users.import'), ['file' => impFile('Copy of Entrepreneur.csv')]);

    $importId = $response->json('importId');
    $path = impStoredSheet();
    expect(Str::isUuid($importId))->toBeTrue()
        ->and($path)->toMatch('/^imports\/[A-Za-z0-9]{40}\.csv$/');
    $response->assertOk()->assertExactJson([
        'success' => true,
        'importId' => $importId,
        'format' => 'Form Response',
        'message' => 'Import started (Form Response)! Format auto-detected.',
    ])->assertSessionHas('active_user_import_id', $importId)->assertSessionMissing('active_import');
    Excel::assertQueued($path, 'local', fn ($import) => $import instanceof FormResponseImport
        && $import->importId === $importId
        && $import->fileName === 'entrepreneur.csv'
        && impUploadedPath($import) === $path);
});

test('the user import reports a UCO student sheet by its format label', function () {
    Storage::fake('local');
    Excel::fake();

    $response = $this->actingAs(User::factory()->admin()->create())->postJson(route('users.import'), ['file' => impFile('people.csv', impUcoCsv())]);

    $importId = $response->json('importId');
    $path = impStoredSheet();
    expect(Str::isUuid($importId))->toBeTrue();
    $response->assertOk()->assertExactJson([
        'success' => true,
        'importId' => $importId,
        'format' => 'UCO Student Profile',
        'message' => 'Import started (UCO Student Profile)! Format auto-detected.',
    ])->assertSessionHas('active_user_import_id', $importId);
    Excel::assertQueued($path, 'local', fn ($import) => $import instanceof UCOStudentImport
        && $import->importId === $importId
        && impUploadedPath($import) === $path);
});

test('the user import without JSON goes back with the import_success flash', function () {
    Storage::fake('local');
    Excel::fake();

    $this->actingAs(User::factory()->admin()->create())->from('/admin/users')->post(route('users.import'), ['file' => impFile('entrepreneur.csv')])
        ->assertRedirect('/admin/users')
        ->assertSessionHas('import_success', 'Import started (Form Response)! Format auto-detected. Please wait.');

    $importId = session('active_user_import_id');
    $path = impStoredSheet();
    expect(Str::isUuid($importId))->toBeTrue();
    Excel::assertQueued($path, 'local', fn ($import) => $import instanceof FormResponseImport
        && $import->importId === $importId
        && $import->fileName === 'entrepreneur.csv'
        && impUploadedPath($import) === $path);
});

test('the user import that cannot be queued answers 500 JSON, logs the message and sets no active import', function () {
    Storage::fake('local');
    Excel::shouldReceive('queueImport')->once()->andThrow(new RuntimeException('queue is down'));

    $this->actingAs(User::factory()->admin()->create())->postJson(route('users.import'), ['file' => impFile('entrepreneur.csv')])
        ->assertStatus(500)
        ->assertExactJson(['success' => false, 'message' => 'Import failed: queue is down'])
        ->assertSessionMissing('active_user_import_id');

    Log::shouldHaveReceived('error')->with('User import exception: queue is down')->once();
    expect(Storage::disk('local')->allFiles('imports'))->toBe([]);
});

test('the user import that cannot be queued without JSON redirects to Manage Users with the error flash', function () {
    Storage::fake('local');
    Excel::shouldReceive('queueImport')->once()->andThrow(new RuntimeException('queue is down'));

    $this->actingAs(User::factory()->admin()->create())->from('/admin/business')->post(route('users.import'), ['file' => impFile('entrepreneur.csv')])
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('error', 'Import failed: queue is down');

    expect(Storage::disk('local')->allFiles('imports'))->toBe([]);
});

test('currently a PHP Error while queueing escapes both import catches as a plain 500 without the success key', function (string $route) {
    Storage::fake('local');
    Excel::shouldReceive('queueImport')->once()->andThrow(new Error('engine failure'));

    $this->actingAs(User::factory()->admin()->create())->postJson(route($route), ['file' => impFile('entrepreneur.csv')])
        ->assertStatus(500)
        ->assertJsonMissingPath('success')
        ->assertSessionMissing('active_user_import_id')
        ->assertSessionMissing('active_import');

    expect(Storage::disk('local')->allFiles('imports'))->toBe([]);
})->with(['users.import', 'businesses.import']);

// --- Business import: validation ---

test('the business import refuses a missing file, a txt sheet and a sheet over 20 MB with these messages', function () {
    Storage::fake('local');
    Excel::fake();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->from('/admin/business')->post(route('businesses.import'), [])
        ->assertRedirect('/admin/business')->assertSessionHasErrors(['file' => 'The file field is required.']);
    $this->actingAs($admin)->post(route('businesses.import'), ['file' => UploadedFile::fake()->create('sheet.txt', 1)])
        ->assertSessionHasErrors(['file' => 'The file field must be a file of type: xlsx, xls, csv.']);
    $this->actingAs($admin)->post(route('businesses.import'), ['file' => UploadedFile::fake()->create('big.csv', 20481)])
        ->assertSessionHasErrors(['file' => 'The file field must not be greater than 20480 kilobytes.']);
    $this->actingAs($admin)->postJson(route('businesses.import'), [])
        ->assertStatus(422)->assertJsonValidationErrors(['file' => 'The file field is required.']);

    expect(Storage::disk('local')->allFiles('imports'))->toBe([]);
});

test('the business import accepts a sheet of 20 MB that the user import would refuse', function () {
    Storage::fake('local');
    Excel::fake();

    $this->actingAs(User::factory()->admin()->create())->postJson(route('businesses.import'), ['file' => UploadedFile::fake()->create('big.csv', 20480)])
        ->assertOk()->assertJson(['success' => true]);
});

// --- Business import: queued ---

test('the business import stores the sheet, queues the importer and answers JSON with active_import in the session', function () {
    Storage::fake('local');
    Excel::fake();

    $response = $this->actingAs(User::factory()->admin()->create())->postJson(route('businesses.import'), ['file' => impFile('Form Intrapreneur.csv')]);

    $importId = $response->json('importId');
    $path = impStoredSheet();
    $response->assertOk()->assertExactJson([
        'success' => true,
        'importId' => $importId,
        'format' => 'Form Response',
        'message' => 'Import queued! Format: Form Response.',
    ])->assertSessionHas('active_import', $importId)->assertSessionMissing('active_user_import_id');
    Excel::assertQueued($path, 'local', fn ($import) => $import instanceof FormResponseImport
        && $import->importId === $importId
        && $import->fileName === 'intrapreneur.csv'
        && impUploadedPath($import) === $path);
});

test('the business import without JSON goes back with the success flash and the import id', function () {
    Storage::fake('local');
    Excel::fake();

    $response = $this->actingAs(User::factory()->admin()->create())->from('/admin/business')->post(route('businesses.import'), ['file' => impFile('people.csv', impUcoCsv())]);

    $response->assertRedirect('/admin/business')
        ->assertSessionHas('success', 'Import queued! Format: UCO Student Profile. Processing ~1500 rows in background...')
        ->assertSessionHas('importId', session('active_import'));
    expect(Str::isUuid(session('active_import')))->toBeTrue();
});

test('the business import that cannot be queued answers 500 JSON or goes back with the bare message', function () {
    Storage::fake('local');
    Excel::shouldReceive('queueImport')->twice()->andThrow(new RuntimeException('queue is down'));
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->postJson(route('businesses.import'), ['file' => impFile('entrepreneur.csv')])
        ->assertStatus(500)
        ->assertExactJson(['success' => false, 'message' => 'Import failed: queue is down'])
        ->assertSessionMissing('active_import');
    $this->actingAs($admin)->from('/admin/business')->post(route('businesses.import'), ['file' => impFile('entrepreneur.csv')])
        ->assertRedirect('/admin/business')
        ->assertSessionHasErrors(['error' => 'queue is down']);

    Log::shouldHaveReceived('error')->with('Import error: queue is down')->twice();
    expect(Storage::disk('local')->allFiles('imports'))->toBe([]);
});

// --- Both imports: raw replies and limits ---

test('the queued JSON of both imports lists success, importId, format and message in that order', function (string $route, string $message) {
    Storage::fake('local');
    Excel::fake();

    $response = $this->actingAs(User::factory()->admin()->create())->postJson(route($route), ['file' => impFile('entrepreneur.csv')]);

    $importId = $response->json('importId');
    expect($response->getContent())->toBe('{"success":true,"importId":"'.$importId.'","format":"Form Response","message":"'.$message.'"}');
})->with([
    'user import' => ['users.import', 'Import started (Form Response)! Format auto-detected.'],
    'business import' => ['businesses.import', 'Import queued! Format: Form Response.'],
]);

test('the failed JSON of both imports lists success before message', function (string $route) {
    Storage::fake('local');
    Excel::shouldReceive('queueImport')->once()->andThrow(new RuntimeException('queue is down'));

    $response = $this->actingAs(User::factory()->admin()->create())->postJson(route($route), ['file' => impFile('entrepreneur.csv')]);

    $response->assertStatus(500);
    expect($response->getContent())->toBe('{"success":false,"message":"Import failed: queue is down"}');
})->with(['users.import', 'businesses.import']);

test('an AJAX import that does not ask for JSON is answered with the redirect', function (string $route, string $flash) {
    Storage::fake('local');
    Excel::fake();

    $this->actingAs(User::factory()->admin()->create())->from('/admin/business')
        ->post(route($route), ['file' => impFile('entrepreneur.csv')], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertRedirect('/admin/business')
        ->assertSessionHas($flash);
})->with([
    'user import' => ['users.import', 'import_success'],
    'business import' => ['businesses.import', 'success'],
]);

test('the user import without JSON flashes no import id', function () {
    Storage::fake('local');
    Excel::fake();

    $this->actingAs(User::factory()->admin()->create())->from('/admin/users')->post(route('users.import'), ['file' => impFile('entrepreneur.csv')])
        ->assertRedirect('/admin/users')
        ->assertSessionMissing('importId')
        ->assertSessionMissing('active_import');
});

test('the user import raises the time limit to 300 seconds and the memory limit to 512M', function () {
    Storage::fake('local');
    Excel::fake();
    $memory = ini_get('memory_limit');
    $seconds = (int) ini_get('max_execution_time');
    ini_set('memory_limit', '1024M');
    set_time_limit(0);

    $this->actingAs(User::factory()->admin()->create())->postJson(route('users.import'), ['file' => impFile('entrepreneur.csv')])->assertOk();

    $after = [ini_get('memory_limit'), ini_get('max_execution_time')];
    ini_set('memory_limit', $memory);
    set_time_limit($seconds);
    expect($after)->toBe(['512M', '300']);
});

// --- Import progress ---

test('progress for an unknown import reads as processing with zero counters', function () {
    $this->actingAs(User::factory()->admin()->create())->getJson('/import-progress/never-started')
        ->assertOk()
        ->assertExactJson(['status' => 'processing', 'errors' => [], 'total' => 0, 'current' => 0, 'success' => 0, 'skipped' => 0]);
});

test('progress returns the cached state with its extra keys and the counters as integers', function () {
    Cache::put('import_abc', ['status' => 'completed', 'errors' => ['Missing Full Name for a@b.test'], 'note' => 'kept'], 60);
    Cache::forever('import_abc_total', '12');
    Cache::forever('import_abc_current', 11);
    Cache::forever('import_abc_success', 9);
    Cache::forever('import_abc_skipped', 2);

    $this->actingAs(User::factory()->admin()->create())->get(route('import.progress', 'abc'))
        ->assertOk()
        ->assertExactJson([
            'status' => 'completed',
            'errors' => ['Missing Full Name for a@b.test'],
            'note' => 'kept',
            'total' => 12,
            'current' => 11,
            'success' => 9,
            'skipped' => 2,
        ]);
});

test('progress for a cached state that is empty reads as processing', function (mixed $state) {
    Cache::put('import_empty-state', $state, 60);

    $this->actingAs(User::factory()->admin()->create())->getJson('/import-progress/empty-state')
        ->assertOk()
        ->assertExactJson(['status' => 'processing', 'errors' => [], 'total' => 0, 'current' => 0, 'success' => 0, 'skipped' => 0]);
})->with([
    'empty list' => [[]],
    'false' => [false],
]);

test('progress turns each counter the cache holds as text into an integer', function (string $counter) {
    Cache::forever("import_text-counter_{$counter}", '5');

    $this->actingAs(User::factory()->admin()->create())->getJson('/import-progress/text-counter')
        ->assertOk()
        ->assertExactJson(['status' => 'processing', 'errors' => [], 'total' => 0, 'current' => 0, 'success' => 0, 'skipped' => 0, $counter => 5]);
})->with(['total', 'current', 'success', 'skipped']);

test('progress writes the cached keys first, then total, current, success and skipped, and the counters replace cached ones in place', function () {
    Cache::put('import_order', ['status' => 'completed', 'errors' => ['x'], 'note' => 'kept'], 60);
    Cache::put('import_stale', ['total' => 99, 'status' => 'processing', 'errors' => [], 'skipped' => 'old'], 60);
    Cache::forever('import_order_total', 12);
    Cache::forever('import_order_current', 11);
    Cache::forever('import_order_success', 9);
    Cache::forever('import_order_skipped', 2);
    Cache::forever('import_stale_total', 3);
    $admin = User::factory()->admin()->create();

    expect($this->actingAs($admin)->get(route('import.progress', 'order'))->getContent())
        ->toBe('{"status":"completed","errors":["x"],"note":"kept","total":12,"current":11,"success":9,"skipped":2}')
        ->and($this->actingAs($admin)->get(route('import.progress', 'stale'))->getContent())
        ->toBe('{"total":3,"status":"processing","errors":[],"skipped":0,"current":0,"success":0}');
});

// --- Active import check and clear ---

test('the import check takes the first filled session key in a fixed order', function (array $session, ?string $expected) {
    $this->actingAs(User::factory()->admin()->create())->withSession($session)->getJson(route('import.check'))
        ->assertOk()->assertExactJson(['importId' => $expected]);
})->with([
    'business before the rest' => [['active_import' => 'a', 'importId' => 'b', 'active_user_import_id' => 'd'], 'a'],
    'flashed import id next' => [['importId' => 'b', 'active_user_import_id' => 'd'], 'b'],
    'user import last' => [['active_user_import_id' => 'd'], 'd'],
    'an empty value is skipped' => [['active_import' => '', 'active_user_import_id' => 'd'], 'd'],
    'an empty business key falls through to the flashed id' => [['active_import' => '', 'importId' => 'b', 'active_user_import_id' => 'd'], 'b'],
]);

test('clearing the active import forgets the three keys, keeps the rest and answers cleared', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->withSession(['active_import' => 'a', 'importId' => 'b', 'active_user_import_id' => 'd', 'unrelated' => 'stays'])
        ->post(route('import.clear'))
        ->assertOk()
        ->assertExactJson(['status' => 'cleared'])
        ->assertSessionMissing(['active_import', 'importId', 'active_user_import_id'])
        ->assertSessionHas('unrelated', 'stays');
});

// --- ImporterFactory: spreadsheets are chosen by their name ---

test('a spreadsheet named after UCO or Student becomes the UCO importer, any case, any extension case', function (string $name) {
    $importer = ImporterFactory::make('/does/not/matter', 'id-1', $name);

    expect($importer)->toBeInstanceOf(UCOStudentImport::class)->and($importer->importId)->toBe('id-1');
    Log::shouldHaveReceived('info')->with('Import: XLSX filename heuristic → UCOStudentImport')->once();
})->with(['UCO Student Profile.xlsx', 'uco.xls', 'Students 2024.XLSX', 'Copy of Intrapreneur UCO.xlsx']);

test('currently a form export spreadsheet whose name mentions Student is read as the positional UCO sheet', function () {
    $importer = ImporterFactory::make('/does/not/matter', 'id-2', 'Student Entrepreneur Form (Responses).xlsx');

    expect($importer)->toBeInstanceOf(UCOStudentImport::class);
});

test('any other spreadsheet becomes the form importer typed by its name', function (string $name, string $type) {
    $importer = ImporterFactory::make('/does/not/matter', 'id-3', $name);

    expect($importer)->toBeInstanceOf(FormResponseImport::class)
        ->and($importer->importId)->toBe('id-3')
        ->and($importer->fileName)->toBe("{$type}.xlsx");
    Log::shouldHaveReceived('info')->with("Import: XLSX default → FormResponseImport ({$type})")->once();
})->with([
    'entrepreneur export' => ['Copy of Entrepreneur.xlsx', 'entrepreneur'],
    'intrapreneur export' => ['Form INTRAPRENEUR.xls', 'intrapreneur'],
    'unnamed sheet' => ['responses.xlsx', 'entrepreneur'],
]);

test('without an original name the path decides the extension and type but never picks the UCO importer', function () {
    $importer = ImporterFactory::make('/tmp/UCO intrapreneur.xlsx', 'id-4');

    expect($importer)->toBeInstanceOf(FormResponseImport::class)
        ->and($importer->fileName)->toBe('intrapreneur.xlsx');
});

// --- ImporterFactory: CSV files are chosen by their content ---

test('a CSV whose first 2 KB name NIS and Sub Prodi becomes the UCO importer whatever its name', function (string $name, string $content) {
    $file = impFile($name, $content);

    $importer = ImporterFactory::make($file->getRealPath(), 'id-5', $name);

    expect($importer)->toBeInstanceOf(UCOStudentImport::class);
    Log::shouldHaveReceived('info')->with('Import: detected UCO Student Profile format via content markers')->once();
})->with([
    'plain name' => ['people.csv', impUcoCsv()],
    'intrapreneur name' => ['Copy of Intrapreneur.csv', impUcoCsv()],
    'lower case markers' => ['people.csv', "nis,sub prodi\n"],
    'markers in a txt file' => ['people.txt', "NIS,Sub Prodi\n"],
    'markers beside a selected intrapreneur row' => ['Copy of Intrapreneur.csv', "NIS,Sub Prodi,Category,Selected\n1,A,Intrapreneur,TRUE\n"],
]);

test('currently a form CSV whose header holds a word ending in nis beside Sub Prodi is read as the UCO sheet', function () {
    $file = impFile('responses.csv', "Nama Bisnis,Sub Prodi\nKopi,A\n");

    expect(ImporterFactory::make($file->getRealPath(), 'id-12', 'responses.csv'))->toBeInstanceOf(UCOStudentImport::class);
});

test('a CSV with the markers only after its first 2 KB, or with one marker, stays a form sheet', function (string $content) {
    $file = impFile('people.csv', $content);

    expect(ImporterFactory::make($file->getRealPath(), 'id-6', 'people.csv'))->toBeInstanceOf(FormResponseImport::class);
})->with([
    'late markers' => ['Timestamp,'.str_repeat('x', 2100)."\nNIS,Sub Prodi\n"],
    'NIS only' => ["NIS,Name\n1,A\n"],
    'Sub Prodi only' => ["Sub Prodi,Name\nA,B\n"],
]);

test('a CSV named UCO or Student without the markers is a form sheet', function () {
    $file = impFile('UCO Student.csv');

    $importer = ImporterFactory::make($file->getRealPath(), 'id-7', 'UCO Student.csv');

    expect($importer)->toBeInstanceOf(FormResponseImport::class)->and($importer->fileName)->toBe('entrepreneur.csv');
    Log::shouldHaveReceived('info')->with('Import: falling back to Form Response format (entrepreneur)')->once();
});

test('a CSV form sheet takes its type from its name', function (string $name, string $fileName) {
    $file = impFile($name);

    expect(ImporterFactory::make($file->getRealPath(), 'id-8', $name)->fileName)->toBe($fileName);
})->with([
    ['Copy of Entrepreneur.csv', 'entrepreneur.csv'],
    ['Copy of Intrapreneur.csv', 'intrapreneur.csv'],
    ['responses.csv', 'entrepreneur.csv'],
    ['responses.txt', 'entrepreneur.csv'],
]);

test('a CSV with a selected intrapreneur row is the intrapreneur sheet whatever its name', function (string $selected) {
    $file = impFile('Copy of Entrepreneur.csv', "Timestamp,Category,Selected ?\n2026-01-01,Entrepreneur,TRUE\n2026-01-02,Intrapreneur ,{$selected}\n");

    expect(ImporterFactory::make($file->getRealPath(), 'id-9', 'Copy of Entrepreneur.csv')->fileName)->toBe('intrapreneur.csv');
})->with(['TRUE', '1', 'yes', 'Selected', 'Y']);

test('a CSV whose intrapreneur rows are not selected, or that lacks the Selected or Category column, keeps the name type', function (string $content) {
    $file = impFile('responses.csv', $content);

    expect(ImporterFactory::make($file->getRealPath(), 'id-10', 'responses.csv')->fileName)->toBe('entrepreneur.csv');
})->with([
    'not selected' => ["Category,Selected\nIntrapreneur,FALSE\nIntrapreneur,no\n"],
    'selected entrepreneur only' => ["Category,Selected\nEntrepreneur,TRUE\n"],
    'no Selected column' => ["Category,Chosen\nIntrapreneur,TRUE\n"],
    'no Category column' => ["Kind,Selected\nIntrapreneur,TRUE\n"],
]);

test('the selected intrapreneur check only reads CSV files, not txt ones', function () {
    $file = impFile('responses.txt', "Category,Selected\nIntrapreneur,TRUE\n");

    expect(ImporterFactory::make($file->getRealPath(), 'id-11', 'responses.txt')->fileName)->toBe('entrepreneur.csv');
});

// --- Progress events of the importers ---

test('before a queued import the counters start at zero and the total leaves out the header rows', function (string $class, int $total, string $line) {
    $importer = new $class('evt');

    ($importer->registerEvents()[BeforeImport::class])(new BeforeImport(impReader(['Sheet1' => 10, 'Sheet2' => 4]), $importer));

    expect(Cache::get('import_evt'))->toBe(['status' => 'processing', 'errors' => []])
        ->and(Cache::get('import_evt_total'))->toBe($total)
        ->and(Cache::get('import_evt_current'))->toBe(0)
        ->and(Cache::get('import_evt_success'))->toBe(0)
        ->and(Cache::get('import_evt_skipped'))->toBe(0);
    Log::shouldHaveReceived('info')->with($line)->once();
})->with([
    'UCO student sheet' => [UCOStudentImport::class, 7, '[UCOStudentImport] Started: ~7 rows'],
    'form sheet' => [FormResponseImport::class, 9, '[FormResponseImport] Started: 9 rows'],
]);

test('a sheet shorter than its header rows starts with a total of zero', function () {
    $importer = new UCOStudentImport('short');

    ($importer->registerEvents()[BeforeImport::class])(new BeforeImport(impReader(['Sheet1' => 2]), $importer));

    expect(Cache::get('import_short_total'))->toBe(0);
});

test('an importer without an id writes no progress', function () {
    $importer = new UCOStudentImport;

    ($importer->registerEvents()[BeforeImport::class])(new BeforeImport(impReader(['Sheet1' => 10]), $importer));
    ($importer->registerEvents()[AfterImport::class])(new AfterImport(app(Reader::class), $importer));

    expect(Cache::get('import_'))->toBeNull()->and(Cache::get('import__total'))->toBeNull();
});

test('after the import the cached state turns completed and keeps its errors', function () {
    Cache::put('import_end', ['status' => 'processing', 'errors' => ['No student name for a@b.test']], 60);
    Cache::forever('import_end_success', 4);
    Cache::forever('import_end_skipped', 1);
    $importer = new UCOStudentImport('end');

    ($importer->registerEvents()[AfterImport::class])(new AfterImport(app(Reader::class), $importer));

    expect(Cache::get('import_end'))->toBe(['status' => 'completed', 'errors' => ['No student name for a@b.test']]);
    Log::shouldHaveReceived('info')->with('[UCOStudentImport] Done: 4 ok, 1 skipped')->once();
});

test('currently a failed import leaves its cached state on processing', function () {
    Cache::put('import_failed', ['status' => 'processing', 'errors' => []], 60);
    $importer = new UCOStudentImport('failed');

    ($importer->registerEvents()[ImportFailed::class])(new ImportFailed(new RuntimeException('boom')));

    expect(Cache::get('import_failed'))->toBe(['status' => 'processing', 'errors' => []]);
});

// --- Import progress: how long the cache keeps it ---

test('the progress state of a started import expires after 60 minutes while its four counters stay', function () {
    $this->travelTo('2026-12-01 10:00:00');
    $importer = new UCOStudentImport('ttl-start');

    ($importer->registerEvents()[BeforeImport::class])(new BeforeImport(impReader(['Sheet1' => 10]), $importer));

    $this->travelTo('2026-12-01 10:59:59');
    expect(Cache::get('import_ttl-start'))->toBe(['status' => 'processing', 'errors' => []]);

    $this->travelTo('2026-12-01 11:00:00');
    expect(Cache::get('import_ttl-start'))->toBeNull();

    $this->travelTo('2027-12-01 11:00:00');
    expect([Cache::get('import_ttl-start_total'), Cache::get('import_ttl-start_current'), Cache::get('import_ttl-start_success'), Cache::get('import_ttl-start_skipped')])->toBe([7, 0, 0, 0]);
    $this->actingAs(User::factory()->admin()->create())->getJson('/import-progress/ttl-start')
        ->assertExactJson(['status' => 'processing', 'errors' => [], 'total' => 7, 'current' => 0, 'success' => 0, 'skipped' => 0]);
});

test('a skipped row keeps the progress state for 60 minutes from the moment it is recorded', function () {
    $this->travelTo('2026-12-01 10:00:00');
    Cache::put('import_ttl-skip', ['status' => 'processing', 'errors' => []], now()->addMinutes(60));

    $this->travelTo('2026-12-01 10:30:00');
    (new UCOStudentImport('ttl-skip'))->array([impUcoRow([3 => 'Made Up Student'])]);

    $this->travelTo('2026-12-01 11:29:59');
    expect(Cache::get('import_ttl-skip'))->toBe(['status' => 'processing', 'errors' => ['Row has no email and no NIS']]);

    $this->travelTo('2026-12-01 11:30:00');
    expect(Cache::get('import_ttl-skip'))->toBeNull();
});

test('the completed state is kept for 60 minutes from the end of the import', function () {
    $this->travelTo('2026-12-01 10:00:00');
    Cache::put('import_ttl-end', ['status' => 'processing', 'errors' => []], now()->addMinutes(60));
    $importer = new UCOStudentImport('ttl-end');

    $this->travelTo('2026-12-01 10:45:00');
    ($importer->registerEvents()[AfterImport::class])(new AfterImport(app(Reader::class), $importer));

    $this->travelTo('2026-12-01 11:44:59');
    expect(Cache::get('import_ttl-end'))->toBe(['status' => 'completed', 'errors' => []]);

    $this->travelTo('2026-12-01 11:45:00');
    expect(Cache::get('import_ttl-end'))->toBeNull();
});

// --- Import progress: odd cached states ---

test('a skipped row starts a fresh processing state or a fresh reason list when the cached one is missing or not a list', function (bool $cached, mixed $state, array $expected) {
    if ($cached) {
        Cache::put('import_odd-skip', $state, 60);
    }

    (new UCOStudentImport('odd-skip'))->array([impUcoRow([3 => 'Made Up Student'])]);

    expect(Cache::get('import_odd-skip'))->toBe($expected);
})->with([
    'nothing cached' => [false, null, ['status' => 'processing', 'errors' => ['Row has no email and no NIS']]],
    'text instead of a state' => [true, 'broken', ['status' => 'processing', 'errors' => ['Row has no email and no NIS']]],
    'a state without errors' => [true, ['status' => 'completed'], ['status' => 'completed', 'errors' => ['Row has no email and no NIS']]],
    'errors as text' => [true, ['status' => 'processing', 'errors' => 'none', 'note' => 'kept'], ['status' => 'processing', 'errors' => ['Row has no email and no NIS'], 'note' => 'kept']],
]);

test('a finished import whose state the cache no longer holds turns completed with no errors', function () {
    $importer = new UCOStudentImport('end-gone');

    ($importer->registerEvents()[AfterImport::class])(new AfterImport(app(Reader::class), $importer));

    expect(Cache::get('import_end-gone'))->toBe(['status' => 'completed', 'errors' => []]);
});

test('an importer without an id records no skipped reason and no counter', function () {
    (new UCOStudentImport)->array([impUcoRow([3 => 'Made Up Student']), impUcoRow([0 => 'N20', 3 => 'Made Up Student'])]);

    expect(Cache::get('import_'))->toBeNull()
        ->and(Cache::get('import__current'))->toBeNull()
        ->and(Cache::get('import__success'))->toBeNull()
        ->and(Cache::get('import__skipped'))->toBeNull();
});

// --- UCOStudentImport: shape ---

test('the UCO importer is queued, reads rows as arrays one at a time from row 4', function () {
    $importer = new UCOStudentImport('shape');

    expect($importer)->toBeInstanceOf(ShouldQueue::class)
        ->toBeInstanceOf(ToArray::class)
        ->toBeInstanceOf(WithChunkReading::class)
        ->toBeInstanceOf(WithEvents::class)
        ->toBeInstanceOf(WithStartRow::class)
        ->and($importer->startRow())->toBe(4)
        ->and($importer->chunkSize())->toBe(1);
});

// --- UCOStudentImport: students ---

test('a UCO row creates a visible verified student with cleaned phones and the official email in lower case', function () {
    $this->travelTo('2026-12-01 10:00:00');

    (new UCOStudentImport('uco-1'))->array([impUcoRow([
        0 => 'NIS-100', 3 => 'Made Up Student', 5 => 'Personal@Mail.test', 6 => '(031) 555-1234', 7 => '123', 8 => '+62 812 0000 1111',
        10 => '2019', 11 => 'Official@Student.Test', 12 => 'Lulus', 16 => 'Bisnis Digital',
    ])]);

    $this->assertDatabaseHas('users', [
        'email' => 'official@student.test',
        'name' => 'Made Up Student',
        'nis' => 'NIS-100',
        'personal_email' => 'Personal@Mail.test',
        'phone_number' => '0315551234',
        'mobile_number' => null,
        'whatsapp' => '+6281200001111',
        'year_of_enrollment' => '2019',
        'major' => 'Bisnis Digital',
        'student_status' => 'alumni',
        'is_visible' => true,
        'email_verified_at' => '2026-12-01 10:00:00',
    ]);
    expect(User::count())->toBe(1)
        ->and(Cache::get('import_uco-1_success'))->toBe(1)
        ->and(Cache::get('import_uco-1_current'))->toBe(1);
});

test('the UCO login email falls back to the personal email, then to the NIS at the student domain', function (array $cells, string $email) {
    (new UCOStudentImport)->array([impUcoRow($cells + [3 => 'Made Up Student'])]);

    $this->assertDatabaseHas('users', ['email' => $email]);
})->with([
    'invalid official email' => [[0 => 'N1', 5 => 'Personal@Mail.test', 11 => 'not-an-email'], 'personal@mail.test'],
    'no emails' => [[0 => 'AB-123', 5 => '-', 11 => ' '], 'ab-123@student.ciputra.ac.id'],
]);

test('the UCO student status is read from the current status column', function (?string $status, string $expected) {
    (new UCOStudentImport)->array([impUcoRow([0 => 'N1', 3 => 'Made Up Student', 12 => $status])]);

    $this->assertDatabaseHas('users', ['email' => 'n1@student.ciputra.ac.id', 'student_status' => $expected]);
})->with([
    ['Alumni', 'alumni'],
    ['Sudah Lulus', 'alumni'],
    ['Drop Out', 'inactive'],
    ['Putus Studi', 'inactive'],
    ['Non-Aktif', 'inactive'],
    ['Cuti', 'inactive'],
    ['Aktif', 'active'],
    [null, 'active'],
]);

test('a UCO row without email and NIS, or without a name, is skipped with its reason on the progress card', function () {
    Cache::put('import_uco-skip', ['status' => 'processing', 'errors' => []], 60);
    $importer = new UCOStudentImport('uco-skip');

    $importer->array([
        impUcoRow([3 => 'Made Up Student']),
        impUcoRow([0 => 'N2', 3 => '-']),
    ]);

    expect(User::count())->toBe(0)
        ->and(Cache::get('import_uco-skip')['errors'])->toBe(['Row has no email and no NIS', 'No student name for n2@student.ciputra.ac.id'])
        ->and(Cache::get('import_uco-skip_skipped'))->toBe(2)
        ->and(Cache::get('import_uco-skip_current'))->toBe(2)
        ->and(Cache::get('import_uco-skip_success'))->toBeNull();
});

test('a UCO row for an existing email fills only empty columns and keeps existing values, visibility and password', function () {
    $user = User::factory()->create(['email' => 'n3@student.ciputra.ac.id', 'name' => 'Old Name', 'major' => 'Old Major', 'nis' => null, 'is_visible' => false]);
    $password = $user->getRawOriginal('password');

    (new UCOStudentImport)->array([impUcoRow([0 => 'N3', 3 => 'New Name'])]);

    expect(User::count())->toBe(1)
        ->and($user->fresh()->getRawOriginal('password'))->toBe($password)
        ->and($user->fresh()->getRawOriginal('name'))->toBe('Old Name')
        ->and($user->fresh()->major)->toBe('Old Major')
        ->and($user->fresh()->nis)->toBe('N3')
        ->and($user->fresh()->is_visible)->toBeFalse();
});

// --- UCOStudentImport: ventures ---

test('a UCO row with a company creates the work profile in capitals with its category', function () {
    (new UCOStudentImport)->array([impUcoRow([
        0 => 'N4', 3 => 'Made Up Student', 22 => 'pt maju jaya<br>pt lain', 23 => 'Staff', 24 => '2022', 25 => 'Mengelola data.', 26 => 'Food & Beverage',
    ])]);

    $user = User::where('email', 'n4@student.ciputra.ac.id')->first();
    $category = Category::where('slug', 'food-beverage')->sole();
    expect($category->name)->toBe('Food & Beverage');
    $this->assertDatabaseHas('companies', [
        'user_id' => $user->id,
        'category_id' => $category->id,
        'name' => 'PT MAJU JAYA',
        'position' => 'Staff',
        'year_started_working' => '2022',
        'job_description' => 'Mengelola data.',
        'is_visible' => true,
        'approval_status' => 'approved',
    ]);
    expect(Business::count())->toBe(0);
});

test('a UCO company without a category in column 26 takes the one in column 27', function () {
    (new UCOStudentImport)->array([impUcoRow([0 => 'N10', 3 => 'Made Up Student', 22 => 'pt cadangan', 27 => 'Retail'])]);

    $this->assertDatabaseHas('companies', [
        'name' => 'PT CADANGAN',
        'category_id' => Category::where('slug', 'retail')->sole()->id,
    ]);
});

test('a UCO row with a venture creates an approved visible business and makes the student a member', function () {
    (new UCOStudentImport)->array([impUcoRow([
        0 => 'N5', 3 => 'Made Up Student', 10 => '2019', 30 => 'Jasa', 32 => '< 100 juta', 34 => 'Kopi Senja<br/>Kopi Pagi', 35 => 'NIB',
        36 => 'PIRT', 37 => '2020', 38 => 'Founder', 39 => 'kopisenja.test', 40 => 'Jl. Contoh 1', 41 => '5', 42 => 'Kopi lokal.',
    ])]);

    $user = User::where('email', 'n5@student.ciputra.ac.id')->first();
    $business = Business::where('user_id', $user->id)->sole();
    $this->assertDatabaseHas('businesses', [
        'id' => $business->id,
        'name' => 'Kopi Senja',
        'category_id' => jasaCategory()->id,
        'position' => 'Founder',
        'description' => 'Kopi lokal.',
        'address' => 'Jl. Contoh 1',
        'website' => 'kopisenja.test',
        'employee_count' => '5',
        'revenue_range' => '< 100 juta',
        'business_legality' => 'NIB',
        'product_legality' => 'PIRT',
        'academic_heritage' => 'Join UC Online 2019',
        'type' => 'entrepreneur',
        'approval_status' => 'approved',
        'is_visible' => true,
    ]);
    expect($business->established_date->format('Y-m-d'))->toBe('2020-01-01');
    $this->assertDatabaseHas('business_user', ['business_id' => $business->id, 'user_id' => $user->id, 'position' => 'Founder']);
});

test('a UCO row without the detailed venture name uses the legacy business name column', function () {
    (new UCOStudentImport)->array([impUcoRow([0 => 'N6', 3 => 'Made Up Student', 13 => 'Legacy Venture'])]);

    $this->assertDatabaseHas('businesses', ['name' => 'Legacy Venture', 'approval_status' => 'approved']);
});

test('a UCO row with a different venture name skips the business, keeps the existing one and reports it on the progress card', function () {
    $user = User::factory()->create(['email' => 'n7@student.ciputra.ac.id']);
    $old = Business::factory()->for($user)->approved()->create(['name' => 'Old Venture', 'type' => 'entrepreneur', 'description' => 'Old text.']);
    Cache::put('import_uco-diff-venture', ['status' => 'processing', 'errors' => []], 60);

    (new UCOStudentImport('uco-diff-venture'))->array([impUcoRow([0 => 'N7', 3 => 'Made Up Student', 34 => 'New Venture', 42 => 'New text.'])]);

    expect(Business::where('user_id', $user->id)->count())->toBe(1)
        ->and(Cache::get('import_uco-diff-venture')['errors'])->toBe([
            'Skipped business "New Venture" for n7@student.ciputra.ac.id: person already owns another business',
        ]);
    $this->assertDatabaseHas('businesses', ['id' => $old->id, 'name' => 'Old Venture', 'description' => 'Old text.']);
});

test('UCO image links that are not on Cloudinary are queued for upload, Cloudinary ones are not', function () {
    Bus::fake();

    (new UCOStudentImport)->array([
        impUcoRow([0 => 'N8', 3 => 'Made Up Student', 34 => 'Linked Venture', 43 => 'https://example.test/logo.png', 49 => 'https://example.test/me.jpg']),
        impUcoRow([0 => 'N9', 3 => 'Other Student', 49 => 'https://res.cloudinary.com/demo/me.jpg']),
    ]);

    $read = fn (UploadImageToCloudinaryJob $job) => (fn () => [$this->column, $this->url, $this->folder, $this->identifier])->call($job);
    Bus::assertDispatchedTimes(UploadImageToCloudinaryJob::class, 2);
    Bus::assertDispatched(UploadImageToCloudinaryJob::class, fn ($job) => $read($job) === ['profile_photo_url', 'https://example.test/me.jpg', 'users', 'N8']);
    Bus::assertDispatched(UploadImageToCloudinaryJob::class, fn ($job) => $read($job) === ['logo_url', 'https://example.test/logo.png', 'businesses', 'Linked Venture']);
    $this->assertDatabaseHas('users', ['email' => 'n9@student.ciputra.ac.id', 'profile_photo_url' => 'https://res.cloudinary.com/demo/me.jpg']);
});
