<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;

// --- Setup ---

const UFL_DRIVE_ID = '1AbCdEfGhIjKlMnOpQrStUvWxYz012345';

function uflWorld(): array
{
    Storage::fake('public');
    Storage::fake('local');
    withSqliteRegexp();

    $admin = User::factory()->admin()->create(['name' => 'Admin Person']);
    $student = User::factory()->create(['name' => 'Budi Santoso', 'email' => 'budi@example.com', 'is_visible' => true]);

    return compact('admin', 'student');
}

function uflPutFiles(array $paths): void
{
    foreach ($paths as $path) {
        Storage::disk('public')->put($path, 'x');
    }
}

function uflSaveProfile(User $user, array $extra = [])
{
    return test()->actingAs($user)->patch(route('profile.update'), ['name' => 'Budi Santoso'] + $extra);
}

function uflAdminPayload(array $overrides = []): array
{
    return $overrides + [
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'password' => null,
        'password_confirmation' => null,
        'role' => 'user',
        'student_status' => 'alumni',
    ];
}

// --- Profile form: profile photo ---

test('removing and uploading in the same save keeps the new photo', function () {
    $w = uflWorld();
    uflPutFiles(['profile-photos/old.png']);
    $w['student']->forceFill(['profile_photo_url' => '/storage/profile-photos/old.png'])->save();

    uflSaveProfile($w['student'], ['delete_profile_photo' => '1', 'profile_photo' => UploadedFile::fake()->image('new.png')])->assertSessionHasNoErrors();

    expect($w['student']->fresh()->getRawOriginal('profile_photo_url'))->toMatch('#^/storage/profile-photos/budi_santoso_\d{10}\.png$#');
    Storage::disk('public')->assertMissing('profile-photos/old.png');
});

// --- Profile form: activity documents ---

test('profile activity uploads are named act_<user id>_<time>_<5 random>.<extension> and appended in upload order', function () {
    $w = uflWorld();
    $w['student']->forceFill(['activities_doc_url' => ['https://drive.google.com/file/d/'.UFL_DRIVE_ID.'/view']])->save();
    $id = $w['student']->id;

    uflSaveProfile($w['student'], ['activities_files' => [
        UploadedFile::fake()->create('first.pdf', 10, 'application/pdf'),
        UploadedFile::fake()->image('second.webp'),
    ]])->assertSessionHasNoErrors();

    $documents = $w['student']->fresh()->activities_doc_url;
    expect($documents)->toHaveCount(3)
        ->and($documents[0])->toBe('https://drive.google.com/file/d/'.UFL_DRIVE_ID.'/view')
        ->and($documents[1])->toMatch('#^/storage/student-activities/act_'.$id.'_\d{10}_[A-Za-z0-9]{5}\.pdf$#')
        ->and($documents[2])->toMatch('#^/storage/student-activities/act_'.$id.'_\d{10}_[A-Za-z0-9]{5}\.webp$#');
    Storage::disk('public')->assertExists(substr($documents[1], strlen('/storage/')));
    Storage::disk('public')->assertExists(substr($documents[2], strlen('/storage/')));
});

test('the profile stores the activity list as JSON with escaped slashes', function () {
    $w = uflWorld();
    $w['student']->forceFill(['activities_doc_url' => '/storage/student-activities/a.png,https://drive.google.com/open?id='.UFL_DRIVE_ID])->save();

    uflSaveProfile($w['student'])->assertSessionHasNoErrors();

    expect($w['student']->fresh()->getRawOriginal('activities_doc_url'))
        ->toBe('["\/storage\/student-activities\/a.png","https:\/\/drive.google.com\/open?id='.UFL_DRIVE_ID.'"]');
});

test('removing a Drive link from the profile only drops it from the list', function () {
    $w = uflWorld();
    uflPutFiles(['student-activities/a.png']);
    $drive = 'https://drive.google.com/file/d/'.UFL_DRIVE_ID.'/view';
    $w['student']->forceFill(['activities_doc_url' => [$drive, '/storage/student-activities/a.png']])->save();

    uflSaveProfile($w['student'], ['delete_activities_files' => [$drive]])->assertSessionHasNoErrors();

    expect($w['student']->fresh()->activities_doc_url)->toBe(['/storage/student-activities/a.png']);
    Storage::disk('public')->assertExists('student-activities/a.png');
});

test('the profile removes every copy of a flagged document, trims the flags and ignores addresses that are not in the list', function () {
    $w = uflWorld();
    uflPutFiles(['student-activities/a.png', 'student-activities/b.pdf', 'student-activities/other.png']);
    $w['student']->forceFill(['activities_doc_url' => ['/storage/student-activities/a.png', '/storage/student-activities/a.png', '/storage/student-activities/b.pdf']])->save();

    uflSaveProfile($w['student'], ['delete_activities_files' => ['/storage/student-activities/a.png', '/storage/student-activities/other.png', ' /storage/student-activities/b.pdf']])
        ->assertSessionHasNoErrors();

    expect($w['student']->fresh()->activities_doc_url)->toBe([])
        ->and($w['student']->fresh()->getRawOriginal('activities_doc_url'))->toBeNull();
    Storage::disk('public')->assertMissing('student-activities/a.png');
    Storage::disk('public')->assertMissing('student-activities/b.pdf');
    Storage::disk('public')->assertExists('student-activities/other.png');
});

test('the profile compares flagged addresses strictly', function () {
    $w = uflWorld();
    $w['student']->forceFill(['activities_doc_url' => ['10', '/storage/student-activities/b.pdf']])->save();

    uflSaveProfile($w['student'], ['delete_activities_files' => ['1e1']])->assertSessionHasNoErrors();

    expect($w['student']->fresh()->activities_doc_url)->toBe(['10', '/storage/student-activities/b.pdf']);
});

test('a user without documents who saves the profile keeps both document columns empty', function () {
    $w = uflWorld();

    uflSaveProfile($w['student'])->assertSessionHasNoErrors();

    $fresh = $w['student']->fresh();
    expect($fresh->getRawOriginal('activities_doc_url'))->toBeNull()
        ->and($fresh->getRawOriginal('expertise_certification_url'))->toBeNull();
});

test('the profile refuses activity files of the wrong type, over the size limit or flags sent as text', function () {
    $w = uflWorld();

    uflSaveProfile($w['student'], ['activities_files' => [UploadedFile::fake()->create('notes.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')]])
        ->assertSessionHasErrors(['activities_files.0' => 'The activities_files.0 field must be a file of type: pdf, jpeg, png, jpg, webp.']);
    uflSaveProfile($w['student'], ['activities_files' => [UploadedFile::fake()->create('big.pdf', 50121, 'application/pdf')]])
        ->assertSessionHasErrors(['activities_files.0' => 'The activities_files.0 field must not be greater than 50120 kilobytes.']);
    uflSaveProfile($w['student'], ['delete_activities_files' => 'x'])->assertSessionHasErrors('delete_activities_files');
    uflSaveProfile($w['student'], ['delete_certification_files' => 'x'])->assertSessionHasErrors('delete_certification_files');

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('the profile accepts an activity file of 50120 KB, the current limit', function () {
    $w = uflWorld();

    uflSaveProfile($w['student'], ['activities_files' => [UploadedFile::fake()->create('big.pdf', 50120, 'application/pdf')]])
        ->assertSessionHasNoErrors();

    expect($w['student']->fresh()->activities_doc_url)->toHaveCount(1);
});

// --- Profile form: certificates ---

test('certificates in the old comma format are rewritten with semicolons on save', function () {
    $w = uflWorld();
    $w['student']->forceFill(['expertise_certification_url' => 'https://example.test/a.pdf, https://example.test/b.png,,'])->save();

    uflSaveProfile($w['student'])->assertSessionHasNoErrors();

    expect($w['student']->fresh()->getRawOriginal('expertise_certification_url'))->toBe('https://example.test/a.pdf;https://example.test/b.png');
});

test('certificate uploads are named cert_<user id>_<time>_<5 random>.<extension> and joined with semicolons', function () {
    $w = uflWorld();
    $w['student']->forceFill(['expertise_certification_url' => 'https://example.test/keep.pdf'])->save();
    $id = $w['student']->id;

    uflSaveProfile($w['student'], ['certification_files' => [UploadedFile::fake()->create('c.pdf', 10, 'application/pdf'), UploadedFile::fake()->image('d.png')]])
        ->assertSessionHasNoErrors();

    $raw = $w['student']->fresh()->getRawOriginal('expertise_certification_url');
    expect($raw)->toMatch('#^https://example\.test/keep\.pdf;/storage/student-certificates/cert_'.$id.'_\d{10}_[A-Za-z0-9]{5}\.pdf;/storage/student-certificates/cert_'.$id.'_\d{10}_[A-Za-z0-9]{5}\.png$#');
});

test('removing every certificate leaves the column null and deletes local files', function () {
    $w = uflWorld();
    uflPutFiles(['student-certificates/a.png']);
    $w['student']->forceFill(['expertise_certification_url' => '/storage/student-certificates/a.png;https://example.test/b.pdf'])->save();

    uflSaveProfile($w['student'], ['delete_certification_files' => ['/storage/student-certificates/a.png', 'https://example.test/b.pdf']])
        ->assertSessionHasNoErrors();

    expect($w['student']->fresh()->getRawOriginal('expertise_certification_url'))->toBeNull();
    Storage::disk('public')->assertMissing('student-certificates/a.png');
});

test('the profile refuses certificates of the wrong type or over 10 MB and accepts one of exactly 10 MB', function () {
    $w = uflWorld();

    uflSaveProfile($w['student'], ['certification_files' => [UploadedFile::fake()->create('c.txt', 1, 'text/plain')]])
        ->assertSessionHasErrors(['certification_files.0' => 'The certification_files.0 field must be a file of type: pdf, jpeg, png, jpg, webp.']);
    uflSaveProfile($w['student'], ['certification_files' => [UploadedFile::fake()->create('c.pdf', 10241, 'application/pdf')]])
        ->assertSessionHasErrors(['certification_files.0' => 'The certification_files.0 field must not be greater than 10240 kilobytes.']);

    expect(Storage::disk('public')->allFiles())->toBe([]);

    uflSaveProfile($w['student'], ['certification_files' => [UploadedFile::fake()->create('c.pdf', 10240, 'application/pdf')]])
        ->assertSessionHasNoErrors();

    expect($w['student']->fresh()->certification_urls)->toHaveCount(1);
    expect(Storage::disk('public')->allFiles())->toHaveCount(1);
});

// --- Admin create form ---

test('admin create stores one activity PDF as a plain path, not as a JSON list', function () {
    $w = uflWorld();

    $this->actingAs($w['admin'])->post(route('users.store'), uflAdminPayload([
        'name' => 'New Person', 'email' => 'new.person@example.com',
        'password' => 'Secret-Password-123', 'password_confirmation' => 'Secret-Password-123',
        'activities_doc_url' => UploadedFile::fake()->create('report.pdf', 10, 'application/pdf'),
    ]))->assertSessionHasNoErrors();

    $user = User::where('email', 'new.person@example.com')->firstOrFail();
    $raw = $user->getRawOriginal('activities_doc_url');
    expect($raw)->toMatch('#^/storage/student-activities/act_new-person_\d{10}\.pdf$#')
        ->and($user->activities_doc_url)->toBe([$raw]);
    Storage::disk('public')->assertExists(substr($raw, strlen('/storage/')));
});

test('admin create accepts only a PDF as activity file and an image up to 5 MB as photo', function () {
    $w = uflWorld();
    $payload = uflAdminPayload(['name' => 'New Person', 'email' => 'new.person@example.com', 'password' => 'Secret-Password-123', 'password_confirmation' => 'Secret-Password-123']);

    $this->actingAs($w['admin'])->post(route('users.store'), $payload + ['activities_doc_url' => UploadedFile::fake()->image('photo.png')])
        ->assertSessionHasErrors(['activities_doc_url' => 'The activities doc url field must be a file of type: pdf.']);
    $this->actingAs($w['admin'])->post(route('users.store'), $payload + ['activities_doc_url' => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')])
        ->assertSessionHasErrors(['activities_doc_url' => 'The activities doc url field must not be greater than 10240 kilobytes.']);
    $this->actingAs($w['admin'])->post(route('users.store'), $payload + ['profile_photo_url' => UploadedFile::fake()->image('big.png')->size(5121)])
        ->assertSessionHasErrors('profile_photo_url');

    expect(User::where('email', 'new.person@example.com')->exists())->toBeFalse()
        ->and(Storage::disk('public')->allFiles())->toBe([]);

    $this->actingAs($w['admin'])->post(route('users.store'), $payload + ['activities_doc_url' => UploadedFile::fake()->create('big.pdf', 10240, 'application/pdf')])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('users.index'));

    $raw = User::where('email', 'new.person@example.com')->firstOrFail()->getRawOriginal('activities_doc_url');
    expect($raw)->toMatch('#^/storage/student-activities/act_new-person_\d{10}\.pdf$#');
    Storage::disk('public')->assertExists(substr($raw, strlen('/storage/')));
});

test('admin create without files leaves the photo and activity columns empty', function () {
    $w = uflWorld();

    $this->actingAs($w['admin'])->post(route('users.store'), uflAdminPayload([
        'name' => 'New Person', 'email' => 'new.person@example.com', 'password' => 'Secret-Password-123', 'password_confirmation' => 'Secret-Password-123',
    ]))->assertSessionHasNoErrors();

    $user = User::where('email', 'new.person@example.com')->firstOrFail();
    expect($user->getRawOriginal('profile_photo_url'))->toBeNull()
        ->and($user->getRawOriginal('activities_doc_url'))->toBeNull();
});

// --- Admin edit form ---

test('admin update names new activity files act_<dash slug of the new name>_<time>_<5 random> and stores JSON', function () {
    $w = uflWorld();
    $w['student']->forceFill(['activities_doc_url' => '/storage/student-activities/keep.pdf;/storage/student-activities/old.pdf'])->save();
    uflPutFiles(['student-activities/keep.pdf', 'student-activities/old.pdf']);

    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload([
        'name' => 'Budi Renamed',
        'delete_activities_files' => ['/storage/student-activities/old.pdf'],
        'activities_docs' => [UploadedFile::fake()->create('new.pdf', 10, 'application/pdf'), UploadedFile::fake()->image('pic.jpg')],
    ]))->assertSessionHasNoErrors()
        ->assertRedirect(route('users.show', $w['student']))
        ->assertSessionHas('success', "Success! The profile for 'Budi Renamed' has been updated.");

    $documents = $w['student']->fresh()->activities_doc_url;
    expect($documents)->toHaveCount(3)
        ->and($documents[0])->toBe('/storage/student-activities/keep.pdf')
        ->and($documents[1])->toMatch('#^/storage/student-activities/act_budi-renamed_\d{10}_[A-Za-z0-9]{5}\.pdf$#')
        ->and($documents[2])->toMatch('#^/storage/student-activities/act_budi-renamed_\d{10}_[A-Za-z0-9]{5}\.jpg$#')
        ->and($w['student']->fresh()->getRawOriginal('activities_doc_url'))->toStartWith('["\/storage\/student-activities\/keep.pdf",');
    Storage::disk('public')->assertMissing('student-activities/old.pdf');
    Storage::disk('public')->assertExists('student-activities/keep.pdf');
});

test('admin update stores an empty activity list as [] instead of null', function () {
    $w = uflWorld();

    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload())->assertSessionHasNoErrors();
    expect($w['student']->fresh()->getRawOriginal('activities_doc_url'))->toBe('[]');

    $w['student']->forceFill(['activities_doc_url' => ['/storage/student-activities/a.pdf']])->save();
    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload(['delete_activities_files' => ['/storage/student-activities/a.pdf']]))
        ->assertSessionHasNoErrors();
    expect($w['student']->fresh()->getRawOriginal('activities_doc_url'))->toBe('[]')
        ->and($w['student']->fresh()->activities_doc_url)->toBe([]);
});

test('admin update removes only the first copy of a flagged document', function () {
    $w = uflWorld();
    $w['student']->forceFill(['activities_doc_url' => ['/storage/student-activities/a.png', '/storage/student-activities/a.png', '/storage/student-activities/b.pdf']])->save();

    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload(['delete_activities_files' => ['/storage/student-activities/a.png']]))
        ->assertSessionHasNoErrors();

    expect($w['student']->fresh()->activities_doc_url)->toBe(['/storage/student-activities/a.png', '/storage/student-activities/b.pdf']);
});

test('repeated admin flags remove one copy each before appending uploads to a keyed activity list', function () {
    $w = uflWorld();
    $w['student']->forceFill(['activities_doc_url' => '{"a":"same.pdf","b":"keep.png","c":"same.pdf","d":"same.pdf"}'])->save();

    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload([
        'delete_activities_files' => ['same.pdf', 'missing.pdf', 'same.pdf'],
        'activities_docs' => [UploadedFile::fake()->image('extra.png')],
    ]))->assertSessionHasNoErrors();

    $urls = $w['student']->fresh()->activities_doc_url;
    expect($urls)->toHaveCount(3)
        ->and(array_slice($urls, 0, 2))->toBe(['keep.png', 'same.pdf'])
        ->and($urls[2])->toStartWith('/storage/student-activities/act_budi-santoso_');
});

test('admin update compares flagged addresses loosely', function () {
    $w = uflWorld();
    $w['student']->forceFill(['activities_doc_url' => ['10', '/storage/student-activities/b.pdf']])->save();

    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload(['delete_activities_files' => ['1e1']]))
        ->assertSessionHasNoErrors();

    expect($w['student']->fresh()->activities_doc_url)->toBe(['/storage/student-activities/b.pdf']);
});

test('admin update replaces or removes the photo and leaves certificates alone', function () {
    $w = uflWorld();
    uflPutFiles(['profile-photos/old.png']);
    $w['student']->forceFill(['profile_photo_url' => '/storage/profile-photos/old.png', 'expertise_certification_url' => 'https://example.test/a.pdf, https://example.test/b.png'])->save();

    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload(['profile_photo_url' => UploadedFile::fake()->image('new.png')]))
        ->assertSessionHasNoErrors();

    $photo = $w['student']->fresh()->getRawOriginal('profile_photo_url');
    expect($photo)->toMatch('#^/storage/profile-photos/budi-santoso_\d{10}\.png$#')
        ->and($w['student']->fresh()->getRawOriginal('expertise_certification_url'))->toBe('https://example.test/a.pdf, https://example.test/b.png');
    Storage::disk('public')->assertMissing('profile-photos/old.png');

    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload())->assertSessionHasNoErrors();
    expect($w['student']->fresh()->getRawOriginal('profile_photo_url'))->toBe($photo);

    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload(['delete_profile_photo_url' => '1']))->assertSessionHasNoErrors();
    expect($w['student']->fresh()->getRawOriginal('profile_photo_url'))->toBeNull();
    Storage::disk('public')->assertMissing(substr($photo, strlen('/storage/')));
});

test('admin update names the new photo after the name sent in the form, not the stored name', function () {
    $w = uflWorld();

    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload(['name' => 'Renamed Person', 'profile_photo_url' => UploadedFile::fake()->image('new.png')]))
        ->assertSessionHasNoErrors();

    expect($w['student']->fresh()->getRawOriginal('profile_photo_url'))->toMatch('#^/storage/profile-photos/renamed-person_\d{10}\.png$#');
});

test('admin update refuses activity files of the wrong type or over 10 MB and photos over 5 MB', function () {
    $w = uflWorld();

    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload(['activities_docs' => [UploadedFile::fake()->create('a.txt', 1, 'text/plain')]]))
        ->assertSessionHasErrors(['activities_docs.0' => 'The activities_docs.0 field must be a file of type: pdf, jpeg, png, jpg, webp.']);
    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload(['activities_docs' => [UploadedFile::fake()->create('a.pdf', 10241, 'application/pdf')]]))
        ->assertSessionHasErrors(['activities_docs.0' => 'The activities_docs.0 field must not be greater than 10240 kilobytes.']);
    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload(['profile_photo_url' => UploadedFile::fake()->image('big.png')->size(5121)]))
        ->assertSessionHasErrors('profile_photo_url');
    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload(['delete_activities_files' => 'x']))
        ->assertSessionHasErrors('delete_activities_files');

    expect($w['student']->fresh()->getRawOriginal('activities_doc_url'))->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);

    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload(['activities_docs' => [UploadedFile::fake()->create('a.pdf', 10240, 'application/pdf')]]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('users.show', $w['student']));

    $documents = $w['student']->fresh()->activities_doc_url;
    expect($documents)->toHaveCount(1)
        ->and($documents[0])->toMatch('#^/storage/student-activities/act_budi-santoso_\d{10}_[A-Za-z0-9]{5}\.pdf$#');
    Storage::disk('public')->assertExists(substr($documents[0], strlen('/storage/')));
});

test('admin update with the delete flag and a new photo in the same save keeps the new photo', function () {
    $w = uflWorld();
    uflPutFiles(['profile-photos/old.png']);
    $w['student']->forceFill(['profile_photo_url' => '/storage/profile-photos/old.png'])->save();

    $this->actingAs($w['admin'])->put(route('users.update', $w['student']), uflAdminPayload([
        'delete_profile_photo_url' => '1',
        'profile_photo_url' => UploadedFile::fake()->image('new.png'),
    ]))->assertSessionHasNoErrors()->assertRedirect(route('users.show', $w['student']));

    $photo = $w['student']->fresh()->getRawOriginal('profile_photo_url');
    expect($photo)->toMatch('#^/storage/profile-photos/budi-santoso_\d{10}\.png$#');
    Storage::disk('public')->assertExists(substr($photo, strlen('/storage/')));
    Storage::disk('public')->assertMissing('profile-photos/old.png');
});

test('only admins reach the admin file fields', function () {
    $w = uflWorld();
    $other = User::factory()->create();

    $this->put(route('users.update', $w['student']), uflAdminPayload())->assertRedirect('/');
    $this->actingAs($other)->put(route('users.update', $w['student']), uflAdminPayload(['activities_docs' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]]))
        ->assertForbidden();

    expect($w['student']->fresh()->getRawOriginal('activities_doc_url'))->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

// --- Model: activity documents ---

test('the activity getter reads JSON lists, both old separators and empty values', function () {
    $user = User::factory()->create();
    $read = fn ($raw) => $user->forceFill(['activities_doc_url' => $raw])->activities_doc_url;

    expect($read(null))->toBe([])
        ->and($read(''))->toBe([])
        ->and($read('["a.png","b.pdf"]'))->toBe(['a.png', 'b.pdf'])
        ->and($read('{"x":"a.png"}'))->toBe(['x' => 'a.png'])
        ->and($read('"a.png"'))->toBe(['"a.png"'])
        ->and($read('a.png; ;b.pdf,c.jpg'))->toBe([0 => 'a.png', 2 => 'b.pdf', 3 => 'c.jpg'])
        ->and($read('a.png;;b.pdf'))->toBe(['a.png', 'b.pdf'])
        ->and($read(' only.pdf '))->toBe(['only.pdf']);
});

test('the activity setter re-indexes arrays into JSON and keeps text as it is', function () {
    $user = User::factory()->create();

    $user->activities_doc_url = ['x' => '/a.png', 'y' => '/b.pdf'];
    expect($user->getAttributes()['activities_doc_url'])->toBe('["\/a.png","\/b.pdf"]');

    $user->activities_doc_url = [];
    expect($user->getAttributes()['activities_doc_url'])->toBe('[]');

    $user->activities_doc_url = 'a.png;b.pdf';
    expect($user->getAttributes()['activities_doc_url'])->toBe('a.png;b.pdf');

    $user->activities_doc_url = null;
    expect($user->getAttributes()['activities_doc_url'])->toBeNull();
});

test('activity files describe Drive, image and other links for the upload lists', function () {
    $user = User::factory()->create(['activities_doc_url' => [
        'https://drive.google.com/open?id='.UFL_DRIVE_ID,
        'https://drive.google.com/file/d/short/view',
        'https://example.com/path/photo.JPEG?x=1',
        '/storage/student-activities/logo.svg',
        '/storage/student-activities/pic.webp',
        'https://example.com',
    ]]);

    expect($user->activity_files)->toBe([
        ['url' => 'https://drive.google.com/open?id='.UFL_DRIVE_ID, 'previewUrl' => 'https://drive.google.com/thumbnail?id='.UFL_DRIVE_ID.'&sz=w400', 'name' => 'open'],
        ['url' => 'https://drive.google.com/file/d/short/view', 'previewUrl' => null, 'name' => 'view'],
        ['url' => 'https://example.com/path/photo.JPEG?x=1', 'previewUrl' => 'https://example.com/path/photo.JPEG?x=1', 'name' => 'photo.JPEG'],
        ['url' => '/storage/student-activities/logo.svg', 'previewUrl' => null, 'name' => 'logo.svg'],
        ['url' => '/storage/student-activities/pic.webp', 'previewUrl' => '/storage/student-activities/pic.webp', 'name' => 'pic.webp'],
        ['url' => 'https://example.com', 'previewUrl' => null, 'name' => 'example.com'],
    ]);
});

test('activity files and gallery are re-indexed when the old format leaves gaps', function () {
    $user = User::factory()->create(['activities_doc_url' => 'a.png; ;b.pdf']);

    expect($user->activity_files)->toBe([
        ['url' => 'a.png', 'previewUrl' => 'a.png', 'name' => 'a.png'],
        ['url' => 'b.pdf', 'previewUrl' => null, 'name' => 'b.pdf'],
    ])
        ->and($user->activity_gallery_urls)->toBe(['a.png', 'b.pdf']);
});

test('the activity gallery turns Drive links with a long id into view links and keeps the rest', function () {
    $user = User::factory()->create(['activities_doc_url' => [
        'https://docs.google.com/file/d/'.UFL_DRIVE_ID.'/edit',
        'https://drive.google.com/open?id='.UFL_DRIVE_ID,
        'https://drive.google.com/file/d/short/view',
        'https://res.cloudinary.com/demo/image/upload/a.png',
    ]]);

    expect($user->activity_gallery_urls)->toBe([
        'https://drive.google.com/uc?export=view&id='.UFL_DRIVE_ID,
        'https://drive.google.com/uc?export=view&id='.UFL_DRIVE_ID,
        'https://drive.google.com/file/d/short/view',
        'https://res.cloudinary.com/demo/image/upload/a.png',
    ]);
});

// --- Model: certificates ---

test('certificate addresses split on semicolons and commas and drop blanks', function () {
    $user = User::factory()->create();
    $read = fn ($raw) => $user->forceFill(['expertise_certification_url' => $raw])->certification_urls;

    expect($read(null))->toBe([])
        ->and($read(''))->toBe([])
        ->and($read(' , ;'))->toBe([])
        ->and($read('a.pdf , b.png;;c.jpg'))->toBe(['a.pdf', 'b.png', 'c.jpg'])
        ->and($read('["a.pdf","b.png"]'))->toBe(['["a.pdf"', '"b.png"]']);
});

test('editable certificate files use the same description as the activity upload list', function () {
    $user = User::factory()->create(['expertise_certification_url' => 'https://drive.google.com/file/d/'.UFL_DRIVE_ID.'/view;/storage/student-certificates/c.png, /storage/student-certificates/d.pdf']);

    expect($user->editable_certification_files)->toBe([
        ['url' => 'https://drive.google.com/file/d/'.UFL_DRIVE_ID.'/view', 'previewUrl' => 'https://drive.google.com/thumbnail?id='.UFL_DRIVE_ID.'&sz=w400', 'name' => 'view'],
        ['url' => '/storage/student-certificates/c.png', 'previewUrl' => '/storage/student-certificates/c.png', 'name' => 'c.png'],
        ['url' => '/storage/student-certificates/d.pdf', 'previewUrl' => null, 'name' => 'd.pdf'],
    ]);
});

test('certificate files describe each link with every key the profile page reads', function () {
    $user = User::factory()->create(['expertise_certification_url' => implode(';', [
        'https://drive.google.com/file/d/'.UFL_DRIVE_ID.'/view',
        'https://drive.google.com/file/d/short/view',
        '/storage/student-certificates/badge.svg',
        'https://example.com/get?file=cert.pdf',
        'https://res.cloudinary.com/demo/image/upload/v1/cert.PDF',
        'https://res.cloudinary.com/demo/raw/upload/get?f=a.pdf',
        '/storage/student-certificates/scan.pdf',
    ])]);

    expect($user->certification_files)->toBe([
        ['originalUrl' => 'https://drive.google.com/file/d/'.UFL_DRIVE_ID.'/view', 'previewUrl' => 'https://drive.google.com/file/d/'.UFL_DRIVE_ID.'/preview', 'isPdf' => true, 'isImage' => false, 'isGoogleDrive' => true, 'driveId' => UFL_DRIVE_ID],
        ['originalUrl' => 'https://drive.google.com/file/d/short/view', 'previewUrl' => 'https://drive.google.com/file/d/short/view', 'isPdf' => true, 'isImage' => false, 'isGoogleDrive' => true, 'driveId' => null],
        ['originalUrl' => '/storage/student-certificates/badge.svg', 'previewUrl' => '/storage/student-certificates/badge.svg', 'isPdf' => false, 'isImage' => true, 'isGoogleDrive' => false, 'driveId' => null],
        ['originalUrl' => 'https://example.com/get?file=cert.pdf', 'previewUrl' => 'https://example.com/get?file=cert.pdf', 'isPdf' => true, 'isImage' => false, 'isGoogleDrive' => false, 'driveId' => null],
        ['originalUrl' => 'https://res.cloudinary.com/demo/image/upload/v1/cert.PDF', 'previewUrl' => 'https://res.cloudinary.com/demo/image/upload/v1/cert.jpg', 'isPdf' => false, 'isImage' => true, 'isGoogleDrive' => false, 'driveId' => null],
        ['originalUrl' => 'https://res.cloudinary.com/demo/raw/upload/get?f=a.pdf', 'previewUrl' => 'https://res.cloudinary.com/demo/raw/upload/get?f=a.jpg', 'isPdf' => false, 'isImage' => true, 'isGoogleDrive' => false, 'driveId' => null],
        ['originalUrl' => '/storage/student-certificates/scan.pdf', 'previewUrl' => '/storage/student-certificates/scan.pdf', 'isPdf' => true, 'isImage' => false, 'isGoogleDrive' => false, 'driveId' => null],
    ]);
});

// --- Model: profile photo ---

test('the profile photo accessor resolves Drive links, local paths and stray markup', function () {
    Storage::fake('public');
    uflPutFiles(['profile-photos/a.png']);
    $photo = fn ($raw) => User::factory()->make(['name' => 'Budi', 'profile_photo_url' => $raw]);

    expect($photo('https://drive.google.com/file/d/'.UFL_DRIVE_ID.'/view')->profile_photo_url)->toBe('https://drive.google.com/thumbnail?id='.UFL_DRIVE_ID.'&sz=w1000')
        ->and($photo('https://drive.google.com/file/d/short/view')->profile_photo_url)->toBe('https://drive.google.com/file/d/short/view')
        ->and($photo('https://example.com/p.png<br>')->profile_photo_url)->toBe('https://example.com/p.png')
        ->and($photo('/storage/profile-photos/a.png')->profile_photo_url)->toBe(Storage::disk('public')->url('profile-photos/a.png'))
        ->and($photo('profile-photos/a.png')->profile_photo_url)->toBe(Storage::disk('public')->url('profile-photos/a.png'))
        ->and($photo('/storage/profile-photos/missing.png')->profile_photo_url)->toStartWith('data:image/svg+xml,')
        ->and($photo('/storage/profile-photos/missing.png')->has_profile_photo)->toBeFalse()
        ->and($photo('/storage/profile-photos/a.png')->has_profile_photo)->toBeTrue();
});

test('the photo thumb and mini addresses return a complete address unchanged', function () {
    $user = User::factory()->make(['profile_photo_url' => 'https://example.com/p.png']);

    expect($user->profile_photo_thumb_url)->toBe('https://example.com/p.png')
        ->and($user->profile_photo_mini_url)->toBe('https://example.com/p.png');
});

// --- Pages ---

test('the public profile shows activity photos, the caption and certificates by kind', function () {
    $w = uflWorld();
    $w['student']->forceFill([
        'activities_doc_url' => 'https://drive.google.com/file/d/'.UFL_DRIVE_ID.'/view;/storage/student-activities/a.png',
        'activities_caption' => 'Speaker at UC Startup Day',
        'expertise_certification_url' => 'https://example.test/scan.pdf, https://example.test/badge.png',
        'profile_photo_url' => 'https://drive.google.com/open?id='.UFL_DRIVE_ID,
    ])->save();

    $response = $this->get('/'.$w['student']->slug)->assertOk();

    $response->assertSee('<h2 class="card-title">Activities</h2>', false)
        ->assertSee('<img src="https://drive.google.com/uc?export=view&amp;id='.UFL_DRIVE_ID.'"', false)
        ->assertSee('<img src="/storage/student-activities/a.png"', false)
        ->assertSee('open('.Js::from('https://drive.google.com/uc?export=view&id='.UFL_DRIVE_ID)->toHtml().')', false)
        ->assertSee('Speaker at UC Startup Day')
        ->assertSee('<h2 class="card-title">Certificates</h2>', false)
        ->assertSee('<a href="https://example.test/scan.pdf" target="_blank" rel="noopener"', false)
        ->assertSee('Open PDF')
        ->assertSee('<img src="https://example.test/badge.png"', false)
        ->assertSee('src="https://drive.google.com/thumbnail?id='.UFL_DRIVE_ID.'&amp;sz=w1000"', false);
});

test('the public profile reads a JSON activity list, links Drive certificates as PDFs and shows Cloudinary PDF certificates as jpg images', function () {
    $w = uflWorld();
    $driveCertificate = 'https://drive.google.com/file/d/'.UFL_DRIVE_ID.'/view';
    $w['student']->forceFill([
        'activities_doc_url' => ['https://drive.google.com/open?id='.UFL_DRIVE_ID, '/storage/student-activities/b.webp'],
        'expertise_certification_url' => $driveCertificate.';https://res.cloudinary.com/demo/image/upload/v1/cert.pdf',
    ])->save();

    $response = $this->get('/'.$w['student']->slug)->assertOk();

    $response->assertSee('<h2 class="card-title">Activities</h2>', false)
        ->assertSee('<img src="https://drive.google.com/uc?export=view&amp;id='.UFL_DRIVE_ID.'"', false)
        ->assertSee('<img src="/storage/student-activities/b.webp"', false)
        ->assertSee('<a href="'.$driveCertificate.'" target="_blank" rel="noopener"', false)
        ->assertDontSee('https://drive.google.com/file/d/'.UFL_DRIVE_ID.'/preview', false)
        ->assertSee('<img src="https://res.cloudinary.com/demo/image/upload/v1/cert.jpg"', false)
        ->assertSee('open('.Js::from('https://res.cloudinary.com/demo/image/upload/v1/cert.jpg')->toHtml().')', false)
        ->assertDontSee('href="https://res.cloudinary.com/demo/image/upload/v1/cert.pdf"', false);
});

test('the public profile leaves out both sections when there are no files, even with a caption', function () {
    $w = uflWorld();
    $w['student']->forceFill(['activities_caption' => 'Caption without photos', 'expertise_certification_url' => ' , ;'])->save();

    $this->get('/'.$w['student']->slug)->assertOk()
        ->assertDontSee('<h2 class="card-title">Activities</h2>', false)
        ->assertDontSee('<h2 class="card-title">Certificates</h2>', false)
        ->assertDontSee('Caption without photos');
});

test('the profile form hands the stored files to the upload lists under their input names', function () {
    $w = uflWorld();
    $w['student']->forceFill([
        'activities_doc_url' => '/storage/student-activities/a.png;/storage/student-activities/b.pdf',
        'expertise_certification_url' => 'https://example.test/c.pdf',
        'profile_photo_url' => 'https://example.com/p.png',
    ])->save();
    $user = $w['student']->fresh();

    $html = $this->actingAs($user)->get(route('profile.edit'))->assertOk()->getContent();

    expect($html)->toContain(
        'activityFiles('.Js::from($user->activity_files)->toHtml().')',
        'activityFiles('.Js::from($user->editable_certification_files)->toHtml().')',
        'removablePhoto('.Js::from('https://example.com/p.png')->toHtml().', '.Js::from(null)->toHtml().')',
        'name="profile_photo"',
        'name="delete_profile_photo"',
        'name="activities_files[]"',
        'name="delete_activities_files[]"',
        'name="certification_files[]"',
        'name="delete_certification_files[]"',
    );
});

test('the admin forms use their own input names: one PDF on create, a file list on edit', function () {
    $w = uflWorld();
    $w['student']->forceFill(['activities_doc_url' => ['/storage/student-activities/a.png']])->save();
    $user = $w['student']->fresh();

    $create = $this->actingAs($w['admin'])->get(route('users.create'))->assertOk()->getContent();
    expect($create)->toContain('name="activities_doc_url"', 'accept=".pdf"', 'name="profile_photo_url"')
        ->not->toContain('name="activities_docs[]"')
        ->not->toContain('name="delete_profile_photo_url"');

    $edit = $this->actingAs($w['admin'])->get(route('users.edit', $user))->assertOk()->getContent();
    expect($edit)->toContain(
        'activityFiles('.Js::from($user->activity_files)->toHtml().')',
        'name="activities_docs[]"',
        'name="delete_activities_files[]"',
        'name="profile_photo_url"',
        'name="delete_profile_photo_url"',
    )->not->toContain('name="activities_doc_url"')
        ->not->toContain('name="certification_files[]"');
});
