<?php

use App\Imports\FormResponseImport;
use App\Imports\UCOStudentImport;
use App\Jobs\UploadImageToCloudinaryJob;
use App\Models\Business;
use App\Models\Certification;
use App\Models\Company;
use App\Models\LegalDocument;
use App\Models\Product;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;

// --- Helpers ---

function keepUcoRow(array $cells): array
{
    return array_replace(array_fill(0, 50, null), $cells);
}

function keepFormRow(array $overrides = []): array
{
    return array_merge([
        'timestamp' => '2026-05-23 22:00:00',
        'email_address' => 'student@example.test',
        'full_name' => 'Sheet Student',
        'category' => 'Entrepreneur',
        'current_status' => 'Alumni',
        'graduate_year' => '2022',
    ], $overrides);
}

function keepLogCapture(): TestHandler
{
    config(['logging.default' => 'privacy', 'logging.channels.privacy' => ['driver' => 'monolog', 'handler' => TestHandler::class, 'level' => 'debug']]);
    Log::forgetChannel('privacy');

    return Log::channel('privacy')->getLogger()->getHandlers()[0];
}

// --- FormResponseImport: existing person ---

test('form import keeps edited values, ignores empty cells, fills empty columns and preserves hidden/featured/password', function () {
    Bus::fake();
    $user = User::factory()->create([
        'email' => 'keep-form@example.test',
        'name' => 'Edited Name',
        'major' => 'Edited Major',
        'phone_number' => '0811111111',
        'whatsapp' => null,
        'linkedin' => '',
        'nis' => null,
        'is_visible' => false,
        'is_featured' => true,
    ]);
    $password = $user->getRawOriginal('password');

    $import = new FormResponseImport('keep-form-1');
    $import->model(keepFormRow([
        'email_address' => 'keep-form@example.test',
        'full_name' => 'Sheet Name',
        'major' => '',
        'personal_phone_number' => '0899999999',
        'personal_whatsapp' => '0822222222',
        'linkedin' => 'https://linkedin.com/in/sheet',
        'nis_student_id' => 'NIS-777',
        'selected' => 'FALSE',
    ]));

    $fresh = $user->fresh();
    expect($fresh->getRawOriginal('name'))->toBe('Edited Name')
        ->and($fresh->major)->toBe('Edited Major')
        ->and($fresh->phone_number)->toBe('0811111111')
        ->and($fresh->whatsapp)->toBe('0822222222')
        ->and($fresh->linkedin)->toBe('https://linkedin.com/in/sheet')
        ->and($fresh->nis)->toBe('NIS-777')
        ->and($fresh->is_visible)->toBeFalse()
        ->and($fresh->is_featured)->toBeTrue()
        ->and($fresh->getRawOriginal('password'))->toBe($password);
});

test('form import preserves admin featured choice for both TRUE and FALSE on existing user and business', function () {
    Bus::fake();
    $featuredUser = User::factory()->create(['email' => 'feat-true@example.test', 'is_featured' => true]);
    $featuredBiz = Business::factory()->for($featuredUser)->approved()->create(['name' => 'Alpha Cafe', 'is_featured' => true]);

    $unfeaturedUser = User::factory()->create(['email' => 'feat-false@example.test', 'is_featured' => false]);
    $unfeaturedBiz = Business::factory()->for($unfeaturedUser)->approved()->create(['name' => 'Beta Cafe', 'is_featured' => false]);

    $import = new FormResponseImport('keep-featured');
    $import->model(keepFormRow([
        'email_address' => 'feat-true@example.test',
        'business_name' => 'Alpha Cafe',
        'selected' => 'FALSE',
    ]));
    $import->model(keepFormRow([
        'email_address' => 'feat-false@example.test',
        'business_name' => 'Beta Cafe',
        'selected' => 'TRUE',
    ]));

    expect($featuredUser->fresh()->is_featured)->toBeTrue()
        ->and($featuredBiz->fresh()->is_featured)->toBeTrue()
        ->and($unfeaturedUser->fresh()->is_featured)->toBeFalse()
        ->and($unfeaturedBiz->fresh()->is_featured)->toBeFalse();
});

test('form import never replaces or approves an existing testimony, and filling an empty testimony does not touch is_visible', function () {
    $withTestimony = User::factory()->create([
        'email' => 'has-testimony@example.test',
        'testimony' => 'My edited testimony.',
        'ai_score' => null,
        'ai_sentiment' => null,
        'is_visible' => false,
    ]);
    $withoutTestimony = User::factory()->create([
        'email' => 'no-testimony@example.test',
        'testimony' => null,
        'ai_score' => null,
        'ai_sentiment' => null,
        'is_visible' => false,
    ]);

    $import = new FormResponseImport('keep-testimony');
    $import->model(keepFormRow([
        'email_address' => 'has-testimony@example.test',
        'testimony' => 'Sheet testimony',
    ]));
    $import->model(keepFormRow([
        'email_address' => 'no-testimony@example.test',
        'testimony' => 'Filled from sheet',
    ]));

    $freshWith = $withTestimony->fresh();
    expect($freshWith->getRawOriginal('testimony'))->toBe('My edited testimony.')
        ->and($freshWith->ai_score)->toBeNull()
        ->and($freshWith->ai_sentiment)->toBeNull()
        ->and($freshWith->is_visible)->toBeFalse();

    $freshWithout = $withoutTestimony->fresh();
    expect($freshWithout->getRawOriginal('testimony'))->toBe('Filled from sheet')
        ->and($freshWithout->ai_score)->toBe(100)
        ->and($freshWithout->ai_sentiment)->toBe('Positive')
        ->and($freshWithout->is_visible)->toBeFalse();
});

// --- FormResponseImport: businesses, products, relations ---

test('form import matches business trimmed and case-insensitively, fills only empty columns, keeps rejected status and existing relations', function () {
    Bus::fake();
    $user = User::factory()->create(['email' => 'biz-match@example.test']);
    $existingSkill = Skill::create(['slug' => 'existing-skill', 'name' => 'Existing Skill']);
    $user->skills()->attach($existingSkill->id);

    $business = Business::factory()->for($user)->create([
        'name' => 'Kopi Nusantara',
        'description' => 'Edited description.',
        'city' => null,
        'province' => '',
        'approval_status' => Business::APPROVAL_REJECTED,
        'is_visible' => false,
        'is_featured' => false,
    ]);
    $business->members()->attach($user->id, ['position' => 'Owner']);
    $ownerProduct = Product::create([
        'business_id' => $business->id,
        'type' => 'product',
        'name' => 'Owner Coffee',
        'description' => 'Added on site',
        'price' => '25000',
        'sort_order' => 1,
    ]);
    $existingDoc = LegalDocument::create(['name' => 'SIUP']);
    $business->legalDocuments()->attach($existingDoc->id);
    $existingCert = Certification::create(['name' => 'Halal']);
    $business->certifications()->attach($existingCert->id);

    $import = new FormResponseImport('biz-match');
    $import->model(keepFormRow([
        'email_address' => 'biz-match@example.test',
        'skills' => 'Sheet Skill',
        'business_name' => '  kopi nusantara  ',
        'entrepreneur_position' => 'CEO',
        'description' => 'Sheet description',
        'city_regency' => 'Surabaya',
        'province' => 'Jawa Timur',
        'selected' => 'TRUE',
        'productservice_name_1' => 'Sheet Product',
        'productservice_description_1' => 'From sheet',
        'legal_documents' => 'NIB',
        'business_certification' => 'BPOM',
    ]));

    $fresh = $business->fresh();
    expect(Business::where('user_id', $user->id)->count())->toBe(1)
        ->and($fresh->getRawOriginal('description'))->toBe('Edited description.')
        ->and($fresh->city)->toBe('Surabaya')
        ->and($fresh->province)->toBe('Jawa Timur')
        ->and($fresh->approval_status)->toBe(Business::APPROVAL_REJECTED)
        ->and($fresh->is_visible)->toBeFalse()
        ->and($fresh->is_featured)->toBeFalse()
        ->and($fresh->members()->where('user_id', $user->id)->first()->pivot->position)->toBe('Owner')
        ->and($fresh->products()->pluck('name')->all())->toBe([$ownerProduct->name])
        ->and($fresh->legalDocuments()->pluck('name')->all())->toBe(['SIUP'])
        ->and($fresh->certifications()->pluck('name')->all())->toBe(['Halal'])
        ->and($user->fresh()->skills()->pluck('name')->all())->toBe(['Existing Skill']);
});

test('form import fills member position, skills, products, legal documents and certifications when none exist', function () {
    Bus::fake();
    $user = User::factory()->create(['email' => 'biz-empty-rel@example.test']);
    $business = Business::factory()->for($user)->approved()->create(['name' => 'Empty Rel Biz']);
    $business->members()->attach($user->id, ['position' => '']);

    $import = new FormResponseImport('biz-empty-rel');
    $import->model(keepFormRow([
        'email_address' => 'biz-empty-rel@example.test',
        'skills' => 'Marketing',
        'business_name' => 'empty rel biz',
        'entrepreneur_position' => 'Founder',
        'productservice_name_1' => 'Starter Pack',
        'legal_documents' => 'NIB',
        'business_certification' => 'ISO',
    ]));

    $fresh = $business->fresh();
    expect($fresh->members()->where('user_id', $user->id)->first()->pivot->position)->toBe('Founder')
        ->and($fresh->products()->pluck('name')->all())->toBe(['Starter Pack'])
        ->and($fresh->legalDocuments()->pluck('name')->all())->toBe(['NIB'])
        ->and($fresh->certifications()->pluck('name')->all())->toBe(['ISO'])
        ->and($user->fresh()->skills()->pluck('name')->all())->toBe(['Marketing']);
});

test('form import skips a different business name and different company name, reports on card without leaking PII to logs, and keeps counters consistent', function () {
    $handler = keepLogCapture();
    $user = User::factory()->create(['email' => 'diff-venture@example.test', 'whatsapp' => null]);
    $existingBiz = Business::factory()->for($user)->approved()->create(['name' => 'Existing Venture', 'description' => 'Keep me.']);
    $existingCo = Company::factory()->for($user)->create(['name' => 'PT EXISTING CORP', 'position' => 'Manager']);

    Cache::put('import_diff-form', ['status' => 'processing', 'errors' => []], 60);
    Cache::forever('import_diff-form_total', 1);
    Cache::forever('import_diff-form_current', 0);
    Cache::forever('import_diff-form_success', 0);
    Cache::forever('import_diff-form_skipped', 0);

    $import = new FormResponseImport('diff-form');
    $import->model(keepFormRow([
        'email_address' => 'diff-venture@example.test',
        'personal_whatsapp' => '08123456789',
        'business_name' => 'Secret New Biz',
        'description' => 'Should not overwrite',
        'company_name_' => 'PT Secret New Corp',
        'intrapreneur_position' => 'Director',
    ]));

    expect($user->fresh()->whatsapp)->toBe('08123456789')
        ->and(Business::where('user_id', $user->id)->count())->toBe(1)
        ->and($existingBiz->fresh()->getRawOriginal('description'))->toBe('Keep me.')
        ->and(Company::where('user_id', $user->id)->count())->toBe(1)
        ->and($existingCo->fresh()->position)->toBe('Manager')
        ->and(Cache::get('import_diff-form_current'))->toBe(1)
        ->and(Cache::get('import_diff-form_success'))->toBe(1)
        ->and(Cache::get('import_diff-form_skipped'))->toBe(0);

    $errors = Cache::get('import_diff-form')['errors'];
    expect($errors)->toHaveCount(2)
        ->and($errors[0])->toContain('diff-venture@example.test')->toContain('Secret New Biz')
        ->and($errors[1])->toContain('diff-venture@example.test')->toContain('PT SECRET NEW CORP');

    $logged = collect($handler->getRecords())->map(fn ($r) => $r->message.' '.json_encode($r->context))->implode("\n");
    expect($logged)->not->toContain('diff-venture@example.test')
        ->and($logged)->not->toContain('Secret New Biz')
        ->and($logged)->not->toContain('PT SECRET NEW CORP');
});

// --- UCOStudentImport: existing person, business, company ---

test('UCO import keeps edited values, preserves hidden status, fills empty columns and skips different business and company names', function () {
    Bus::fake();
    $handler = keepLogCapture();
    $user = User::factory()->create([
        'email' => 'uco-keep@student.ciputra.ac.id',
        'name' => 'Edited Student',
        'major' => 'Edited Major',
        'phone_number' => null,
        'is_visible' => false,
        'is_featured' => true,
    ]);
    $password = $user->getRawOriginal('password');
    $existingBiz = Business::factory()->for($user)->create([
        'name' => 'Original Biz',
        'description' => 'Original desc.',
        'approval_status' => Business::APPROVAL_REJECTED,
        'is_visible' => false,
    ]);
    $existingCo = Company::factory()->for($user)->create([
        'name' => 'PT ORIGINAL',
        'position' => 'Lead',
        'approval_status' => Company::APPROVAL_REJECTED,
        'is_visible' => false,
    ]);

    Cache::put('import_uco-diff', ['status' => 'processing', 'errors' => []], 60);
    Cache::forever('import_uco-diff_total', 1);
    Cache::forever('import_uco-diff_current', 0);
    Cache::forever('import_uco-diff_success', 0);
    Cache::forever('import_uco-diff_skipped', 0);

    (new UCOStudentImport('uco-diff'))->array([keepUcoRow([
        0 => 'UCO-KEEP',
        3 => 'Sheet Student',
        6 => '081234567890',
        11 => 'uco-keep@student.ciputra.ac.id',
        16 => 'Sheet Major',
        22 => 'PT DIFFERENT',
        23 => 'Intern',
        34 => 'Different Biz',
        42 => 'New desc.',
    ])]);

    $freshUser = $user->fresh();
    expect($freshUser->getRawOriginal('name'))->toBe('Edited Student')
        ->and($freshUser->major)->toBe('Edited Major')
        ->and($freshUser->phone_number)->toBe('081234567890')
        ->and($freshUser->is_visible)->toBeFalse()
        ->and($freshUser->is_featured)->toBeTrue()
        ->and($freshUser->getRawOriginal('password'))->toBe($password)
        ->and(Business::where('user_id', $user->id)->count())->toBe(1)
        ->and($existingBiz->fresh()->getRawOriginal('description'))->toBe('Original desc.')
        ->and($existingBiz->fresh()->approval_status)->toBe(Business::APPROVAL_REJECTED)
        ->and(Company::where('user_id', $user->id)->count())->toBe(1)
        ->and($existingCo->fresh()->position)->toBe('Lead')
        ->and($existingCo->fresh()->approval_status)->toBe(Company::APPROVAL_REJECTED)
        ->and(Cache::get('import_uco-diff_current'))->toBe(1)
        ->and(Cache::get('import_uco-diff_success'))->toBe(1)
        ->and(Cache::get('import_uco-diff_skipped'))->toBe(0);

    $errors = Cache::get('import_uco-diff')['errors'];
    expect($errors)->toHaveCount(2)
        ->and($errors[0])->toContain('uco-keep@student.ciputra.ac.id')->toContain('PT DIFFERENT')
        ->and($errors[1])->toContain('uco-keep@student.ciputra.ac.id')->toContain('Different Biz');

    $logged = collect($handler->getRecords())->map(fn ($r) => $r->message.' '.json_encode($r->context))->implode("\n");
    expect($logged)->not->toContain('uco-keep@student.ciputra.ac.id')
        ->and($logged)->not->toContain('PT DIFFERENT')
        ->and($logged)->not->toContain('Different Biz');
});

test('UCO import matches existing business and company case-insensitively and fills only empty columns', function () {
    Bus::fake();
    $user = User::factory()->create(['email' => 'uco-match@student.ciputra.ac.id']);
    $business = Business::factory()->for($user)->create([
        'name' => 'Warung Kopi',
        'description' => 'Edited desc.',
        'address' => null,
        'approval_status' => Business::APPROVAL_REJECTED,
        'is_visible' => false,
    ]);
    $company = Company::factory()->for($user)->create([
        'name' => 'PT MAJU',
        'position' => 'Senior',
        'job_description' => null,
        'approval_status' => Company::APPROVAL_REJECTED,
        'is_visible' => false,
    ]);

    (new UCOStudentImport)->array([keepUcoRow([
        0 => 'UCO-M1',
        3 => 'Student',
        11 => 'uco-match@student.ciputra.ac.id',
        22 => '  pt maju ',
        23 => 'Junior',
        25 => 'Filled job desc.',
        34 => '  warung kopi ',
        38 => 'Co-Founder',
        40 => 'Jl. Baru 10',
        42 => 'Sheet desc.',
    ])]);

    $freshBiz = $business->fresh();
    expect($freshBiz->getRawOriginal('description'))->toBe('Edited desc.')
        ->and($freshBiz->address)->toBe('Jl. Baru 10')
        ->and($freshBiz->approval_status)->toBe(Business::APPROVAL_REJECTED)
        ->and($freshBiz->is_visible)->toBeFalse()
        ->and($freshBiz->members()->where('user_id', $user->id)->first()->pivot->position)->toBe('Co-Founder');

    $freshCo = $company->fresh();
    expect($freshCo->position)->toBe('Senior')
        ->and($freshCo->getRawOriginal('job_description'))->toBe('Filled job desc.')
        ->and($freshCo->approval_status)->toBe(Company::APPROVAL_REJECTED)
        ->and($freshCo->is_visible)->toBeFalse();
});

// --- Images ---

test('images are queued only when just filled or still holding the same raw link, never replacing Cloudinary or storage uploads', function () {
    Bus::fake();

    $cloudinaryUser = User::factory()->create([
        'email' => 'img-cloud@example.test',
        'profile_photo_url' => 'https://res.cloudinary.com/demo/already.jpg',
    ]);
    $storageUser = User::factory()->create([
        'email' => 'img-storage@example.test',
        'profile_photo_url' => '/storage/photos/local.jpg',
    ]);
    $failedUploadUser = User::factory()->create([
        'email' => 'img-retry@example.test',
        'profile_photo_url' => 'https://example.test/retry.jpg',
    ]);
    $emptyPhotoUser = User::factory()->create([
        'email' => 'img-empty@example.test',
        'profile_photo_url' => null,
    ]);

    $import = new FormResponseImport('img-rules');
    $import->model(keepFormRow(['email_address' => 'img-cloud@example.test', 'professional_profile_photo' => 'https://example.test/new1.jpg']));
    $import->model(keepFormRow(['email_address' => 'img-storage@example.test', 'professional_profile_photo' => 'https://example.test/new2.jpg']));
    $import->model(keepFormRow(['email_address' => 'img-retry@example.test', 'professional_profile_photo' => 'https://example.test/retry.jpg']));
    $import->model(keepFormRow(['email_address' => 'img-empty@example.test', 'professional_profile_photo' => 'https://example.test/filled.jpg']));

    expect($cloudinaryUser->fresh()->getRawOriginal('profile_photo_url'))->toBe('https://res.cloudinary.com/demo/already.jpg')
        ->and($storageUser->fresh()->getRawOriginal('profile_photo_url'))->toBe('/storage/photos/local.jpg')
        ->and($failedUploadUser->fresh()->getRawOriginal('profile_photo_url'))->toBe('https://example.test/retry.jpg')
        ->and($emptyPhotoUser->fresh()->getRawOriginal('profile_photo_url'))->toBe('https://example.test/filled.jpg');

    $read = fn (UploadImageToCloudinaryJob $job) => (fn () => [$this->model->email, $this->url])->call($job);
    Bus::assertDispatchedTimes(UploadImageToCloudinaryJob::class, 2);
    Bus::assertDispatched(UploadImageToCloudinaryJob::class, fn ($job) => $read($job) === ['img-retry@example.test', 'https://example.test/retry.jpg']);
    Bus::assertDispatched(UploadImageToCloudinaryJob::class, fn ($job) => $read($job) === ['img-empty@example.test', 'https://example.test/filled.jpg']);
});

// --- Idempotency & new records ---

test('importing the same form sheet twice changes nothing the second time', function () {
    Bus::fake();
    $row = keepFormRow([
        'email_address' => 'idempotent@example.test',
        'full_name' => 'Idempotent User',
        'personal_whatsapp' => '08123456789',
        'skills' => 'Design, Sales',
        'testimony' => 'Great campus experience.',
        'selected' => 'TRUE',
        'business_name' => 'Idempotent Studio',
        'industry_category' => 'Creative',
        'entrepreneur_position' => 'Founder',
        'description' => 'Design studio.',
        'productservice_name_1' => 'Logo Pack',
        'legal_documents' => 'NIB',
        'business_certification' => 'ISO',
        'company_name_' => 'PT Idempotent',
        'intrapreneur_position' => 'Designer',
    ]);

    $this->travelTo('2026-12-01 10:00:00');
    (new FormResponseImport('idem-1'))->model($row);

    $userBefore = User::where('email', 'idempotent@example.test')->first()->getAttributes();
    $bizBefore = Business::where('name', 'Idempotent Studio')->first()->getAttributes();
    $coBefore = Company::where('name', 'PT IDEMPOTENT')->first()->getAttributes();
    $productIdsBefore = Product::pluck('id')->all();

    $this->travelTo('2026-12-02 10:00:00');
    (new FormResponseImport('idem-2'))->model($row);

    expect(User::count())->toBe(1)
        ->and(Business::count())->toBe(1)
        ->and(Company::count())->toBe(1)
        ->and(User::where('email', 'idempotent@example.test')->first()->getAttributes())->toBe($userBefore)
        ->and(Business::where('name', 'Idempotent Studio')->first()->getAttributes())->toBe($bizBefore)
        ->and(Company::where('name', 'PT IDEMPOTENT')->first()->getAttributes())->toBe($coBefore)
        ->and(Product::pluck('id')->all())->toBe($productIdsBefore);
});

test('importing the same UCO sheet twice changes nothing the second time', function () {
    Bus::fake();
    $row = keepUcoRow([
        0 => 'IDEM-UCO',
        3 => 'Idempotent UCO Student',
        6 => '08123456789',
        10 => '2020',
        11 => 'idem-uco@student.ciputra.ac.id',
        12 => 'Lulus',
        16 => 'IBM',
        22 => 'PT UCO',
        23 => 'Analyst',
        25 => 'Data work.',
        30 => 'Retail',
        34 => 'UCO Mart',
        38 => 'Owner',
        42 => 'Retail shop.',
    ]);

    $this->travelTo('2026-12-01 10:00:00');
    (new UCOStudentImport('idem-uco-1'))->array([$row]);

    $userBefore = User::where('email', 'idem-uco@student.ciputra.ac.id')->first()->getAttributes();
    $bizBefore = Business::where('name', 'UCO Mart')->first()->getAttributes();
    $coBefore = Company::where('name', 'PT UCO')->first()->getAttributes();

    $this->travelTo('2026-12-02 10:00:00');
    (new UCOStudentImport('idem-uco-2'))->array([$row]);

    expect(User::count())->toBe(1)
        ->and(Business::count())->toBe(1)
        ->and(Company::count())->toBe(1)
        ->and(User::where('email', 'idem-uco@student.ciputra.ac.id')->first()->getAttributes())->toBe($userBefore)
        ->and(Business::where('name', 'UCO Mart')->first()->getAttributes())->toBe($bizBefore)
        ->and(Company::where('name', 'PT UCO')->first()->getAttributes())->toBe($coBefore);
});

test('stored false and zero values are not treated as empty', function () {
    Bus::fake();
    $user = User::factory()->create([
        'email' => 'zero-false@example.test',
        'is_visible' => false,
        'is_featured' => false,
        'ai_score' => 0,
    ]);
    $business = Business::factory()->for($user)->approved()->create([
        'name' => 'Zero Biz',
        'employee_count' => '0',
        'is_visible' => false,
        'is_featured' => false,
    ]);

    (new FormResponseImport('zero-false'))->model(keepFormRow([
        'email_address' => 'zero-false@example.test',
        'selected' => 'TRUE',
        'business_name' => 'Zero Biz',
        'employee_count' => '25',
    ]));

    expect($user->fresh()->is_visible)->toBeFalse()
        ->and($user->fresh()->is_featured)->toBeFalse()
        ->and($user->fresh()->ai_score)->toBe(0)
        ->and($business->fresh()->employee_count)->toBe('0')
        ->and($business->fresh()->is_visible)->toBeFalse()
        ->and($business->fresh()->is_featured)->toBeFalse();
});

test('a new person with a new business is still created as before with approved visible status and featured from Selected', function () {
    Bus::fake();

    (new FormResponseImport('new-person'))->model(keepFormRow([
        'email_address' => 'brand-new@example.test',
        'full_name' => 'Brand New',
        'testimony' => 'Loved the program.',
        'selected' => 'TRUE',
        'business_name' => 'Brand New Venture',
        'entrepreneur_position' => 'CEO',
        'productservice_name_1' => 'First Product',
    ]));

    $user = User::where('email', 'brand-new@example.test')->first();
    $business = Business::where('user_id', $user->id)->sole();

    expect($user->is_visible)->toBeTrue()
        ->and($user->is_featured)->toBeTrue()
        ->and($user->ai_score)->toBe(100)
        ->and($business->approval_status)->toBe(Business::APPROVAL_APPROVED)
        ->and($business->is_visible)->toBeTrue()
        ->and($business->is_featured)->toBeTrue()
        ->and($business->products()->pluck('name')->all())->toBe(['First Product']);
});
