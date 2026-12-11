<?php

use App\Models\Business;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\UploadStorage;
use CloudinaryLabs\CloudinaryLaravel\Facades\Cloudinary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// --- World ---

function uplWorld(): array
{
    Storage::fake('public');

    $category = jasaCategory();
    $admin = User::factory()->admin()->create(['name' => 'Admin Person']);
    $owner = User::factory()->create(['name' => 'Upload Owner']);
    $stranger = User::factory()->create(['name' => 'Upload Stranger']);
    $business = Business::factory()->for($owner)->approved()->create([
        'name' => 'Kedai Upload',
        'description' => 'Kedai kopi kecil.',
        'category_id' => $category->id,
        'offering_type' => 'both',
    ]);

    return compact('category', 'admin', 'owner', 'stranger', 'business');
}

function uplBusinessPayload(Business $business, array $overrides = []): array
{
    return $overrides + [
        'name' => $business->name,
        'description' => 'Kedai kopi kecil.',
        'category_id' => $business->category_id,
        'business_mode' => 'both',
    ];
}

function uplCompanyPayload(array $overrides = []): array
{
    return $overrides + [
        'name' => 'PT Maju Jaya',
        'category_id' => jasaCategory()->id,
        'position' => 'Staff',
        'job_description' => 'Mengelola data penjualan harian.',
    ];
}

function uplUserPayload(array $overrides = []): array
{
    return $overrides + [
        'name' => 'Siti Nur Aisyah',
        'email' => 'siti@example.com',
        'password' => 'Secret-Password-123',
        'password_confirmation' => 'Secret-Password-123',
        'role' => 'user',
        'student_status' => 'alumni',
    ];
}

function uplOfferingPayload(array $overrides = []): array
{
    return $overrides + ['name' => 'Kopi Susu', 'description' => 'Kopi susu gula aren', 'price_type' => 'fixed', 'price' => 15000];
}

function uplPutFile(string $path): string
{
    Storage::disk('public')->put($path, 'old image');

    return '/storage/'.$path;
}

function uplExpectStamped(?string $stored, string $before, string $after, int $from): void
{
    expect($stored)->toMatch('/^'.preg_quote($before, '/').'\d{10}'.preg_quote($after, '/').'$/');

    $stamp = (int) Str::of($stored)->after($before)->beforeLast($after)->toString();
    expect($stamp)->toBeGreaterThanOrEqual($from)->toBeLessThanOrEqual(time());
}

function uplFakeCloudinary(): object
{
    $fake = new class
    {
        public array $uploads = [];

        public array $destroyed = [];

        public function uploadApi(): static
        {
            return $this;
        }

        public function upload($file, array $options): array
        {
            $this->uploads[] = $options;

            return ['secure_url' => 'https://res.cloudinary.com/demo/image/upload/v1/'.$options['public_id'].'.png'];
        }

        public function destroy(string $publicId): array
        {
            $this->destroyed[] = $publicId;

            return ['result' => 'ok'];
        }
    };
    Cloudinary::swap($fake);
    config(['filesystems.uploads_disk' => 'cloudinary']);

    return $fake;
}

// --- Business logo ---

test('a business logo is stored under logos with the hashed name Laravel gives the file', function () {
    $w = uplWorld();
    $logo = UploadedFile::fake()->image('Logo.JPG');
    $expected = '/storage/logos/'.$logo->hashName();

    $this->actingAs($w['owner'])->post(route('businesses.store'), uplBusinessPayload($w['business'], ['name' => 'Kedai Baru', 'logo' => $logo]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('businesses.my'));

    $stored = Business::where('name', 'Kedai Baru')->firstOrFail()->getRawOriginal('logo_url');
    expect($stored)->toBe($expected)
        ->and($stored)->toMatch('/^\/storage\/logos\/[A-Za-z0-9]{40}\.jpg$/');
    Storage::disk('public')->assertExists(Str::after($stored, '/storage/'));
    expect(Storage::disk('public')->allFiles())->toBe([Str::after($stored, '/storage/')]);
});

test('a business registered without a logo stores no logo and no file', function () {
    $w = uplWorld();

    $this->actingAs($w['owner'])->post(route('businesses.store'), uplBusinessPayload($w['business'], ['name' => 'Kedai Tanpa Logo']))
        ->assertSessionHasNoErrors();

    expect(Business::where('name', 'Kedai Tanpa Logo')->firstOrFail()->getRawOriginal('logo_url'))->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('a new business logo deletes the old file and stores the new one', function () {
    $w = uplWorld();
    $w['business']->update(['logo_url' => uplPutFile('logos/old.png')]);
    $logo = UploadedFile::fake()->image('new.png');

    $this->actingAs($w['owner'])->put(route('businesses.update', $w['business']), uplBusinessPayload($w['business'], ['logo' => $logo]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('businesses.show', $w['business']));

    expect($w['business']->fresh()->getRawOriginal('logo_url'))->toBe('/storage/logos/'.$logo->hashName());
    Storage::disk('public')->assertMissing('logos/old.png');
    Storage::disk('public')->assertExists('logos/'.$logo->hashName());
});

test('the business delete flag removes the logo file and empties the column', function () {
    $w = uplWorld();
    $w['business']->update(['logo_url' => uplPutFile('logos/old.png')]);

    $this->actingAs($w['owner'])->put(route('businesses.update', $w['business']), uplBusinessPayload($w['business'], ['delete_logo' => 1]))
        ->assertSessionHasNoErrors();

    expect($w['business']->fresh()->getRawOriginal('logo_url'))->toBeNull();
    Storage::disk('public')->assertMissing('logos/old.png');
});

test('the business delete flag together with a new logo keeps the new logo', function () {
    $w = uplWorld();
    $w['business']->update(['logo_url' => uplPutFile('logos/old.png')]);
    $logo = UploadedFile::fake()->image('new.png');

    $this->actingAs($w['owner'])->put(route('businesses.update', $w['business']), uplBusinessPayload($w['business'], ['delete_logo' => 1, 'logo' => $logo]))
        ->assertSessionHasNoErrors();

    expect($w['business']->fresh()->getRawOriginal('logo_url'))->toBe('/storage/logos/'.$logo->hashName());
    Storage::disk('public')->assertMissing('logos/old.png');
});

test('a business update without a logo keeps the stored logo and its file', function () {
    $w = uplWorld();
    $w['business']->update(['logo_url' => uplPutFile('logos/old.png')]);

    $this->actingAs($w['owner'])->put(route('businesses.update', $w['business']), uplBusinessPayload($w['business'], ['description' => 'Deskripsi baru.']))
        ->assertSessionHasNoErrors();

    expect($w['business']->fresh()->getRawOriginal('logo_url'))->toBe('/storage/logos/old.png');
    Storage::disk('public')->assertExists('logos/old.png');
});

test('a business logo may be 10 MB when registering and 20 MB when editing', function () {
    $w = uplWorld();

    $this->actingAs($w['owner'])->post(route('businesses.store'), uplBusinessPayload($w['business'], ['name' => 'Kedai Besar', 'logo' => UploadedFile::fake()->image('a.png')->size(10241)]))
        ->assertSessionHasErrors(['logo' => 'The logo field must not be greater than 10240 kilobytes.']);
    $this->actingAs($w['owner'])->post(route('businesses.store'), uplBusinessPayload($w['business'], ['name' => 'Kedai Pas', 'logo' => UploadedFile::fake()->image('a.png')->size(10240)]))
        ->assertSessionHasNoErrors();

    $this->actingAs($w['owner'])->put(route('businesses.update', $w['business']), uplBusinessPayload($w['business'], ['logo' => UploadedFile::fake()->image('b.png')->size(20481)]))
        ->assertSessionHasErrors(['logo' => 'The logo field must not be greater than 20480 kilobytes.']);
    $this->actingAs($w['owner'])->put(route('businesses.update', $w['business']), uplBusinessPayload($w['business'], ['logo' => UploadedFile::fake()->image('b.png')->size(20480)]))
        ->assertSessionHasNoErrors();
});

test('a business logo refuses svg, bmp and pdf files even though svg is in its mimes list', function (UploadedFile $file) {
    $w = uplWorld();

    $this->actingAs($w['owner'])->post(route('businesses.store'), uplBusinessPayload($w['business'], ['name' => 'Kedai Salah', 'logo' => $file]))
        ->assertSessionHasErrors('logo');

    expect(Business::where('name', 'Kedai Salah')->exists())->toBeFalse()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'svg' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
    'bmp' => fn () => UploadedFile::fake()->image('logo.bmp'),
    'pdf' => fn () => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'),
]);

test('a business logo error comes back as JSON for a JSON request', function () {
    $w = uplWorld();

    $this->actingAs($w['owner'])->putJson(route('businesses.update', $w['business']), uplBusinessPayload($w['business'], ['logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['logo' => 'The logo field must be an image.']);
});

test('only people who run the business can change its logo', function () {
    $w = uplWorld();
    $w['business']->update(['logo_url' => uplPutFile('logos/old.png')]);

    $this->actingAs($w['stranger'])->put(route('businesses.update', $w['business']), uplBusinessPayload($w['business'], ['logo' => UploadedFile::fake()->image('new.png')]))
        ->assertForbidden();
    auth()->logout();
    $this->put(route('businesses.update', $w['business']), uplBusinessPayload($w['business'], ['logo' => UploadedFile::fake()->image('new.png')]))
        ->assertRedirect('/');

    expect($w['business']->fresh()->getRawOriginal('logo_url'))->toBe('/storage/logos/old.png')
        ->and(Storage::disk('public')->allFiles())->toBe(['logos/old.png']);
});

test('an admin replacing a business logo stores it the same way', function () {
    $w = uplWorld();
    $w['business']->update(['logo_url' => uplPutFile('logos/old.png')]);
    $logo = UploadedFile::fake()->image('admin.png');

    $this->actingAs($w['admin'])->put(route('businesses.update', $w['business']), uplBusinessPayload($w['business'], ['user_id' => $w['owner']->id, 'logo' => $logo]))
        ->assertSessionHasNoErrors();

    expect($w['business']->fresh()->getRawOriginal('logo_url'))->toBe('/storage/logos/'.$logo->hashName());
    Storage::disk('public')->assertMissing('logos/old.png');
});

test('with cloudinary a business logo is uploaded as uco/logos/<hash> and the old cloudinary logo is destroyed', function () {
    $w = uplWorld();
    $fake = uplFakeCloudinary();
    $w['business']->update(['logo_url' => 'https://res.cloudinary.com/demo/image/upload/v123/uco/logos/oldlogo.png']);
    $logo = UploadedFile::fake()->image('new.png');
    $publicId = 'uco/logos/'.pathinfo($logo->hashName(), PATHINFO_FILENAME);

    $this->actingAs($w['owner'])->put(route('businesses.update', $w['business']), uplBusinessPayload($w['business'], ['logo' => $logo]))
        ->assertSessionHasNoErrors();

    expect($fake->destroyed)->toBe(['uco/logos/oldlogo'])
        ->and($fake->uploads)->toBe([['public_id' => $publicId, 'resource_type' => 'auto']])
        ->and($w['business']->fresh()->getRawOriginal('logo_url'))->toBe('https://res.cloudinary.com/demo/image/upload/v1/'.$publicId.'.png')
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('deleting a business leaves its local logo and product photo files on the disk', function () {
    $w = uplWorld();
    $w['business']->update(['logo_url' => uplPutFile('logos/old.png')]);
    Product::create(['business_id' => $w['business']->id, 'type' => 'product', 'name' => 'Kopi', 'description' => 'Kopi', 'photo_url' => uplPutFile('products/kopi.png')]);

    $this->actingAs($w['owner'])->delete(route('businesses.destroy', $w['business']))->assertRedirect();

    expect(Business::find($w['business']->id))->toBeNull();
    Storage::disk('public')->assertExists('logos/old.png');
    Storage::disk('public')->assertExists('products/kopi.png');
});

// --- Work profile logo ---

test('a work profile logo is stored as company-logos/<slug of the name>_<time>.<extension as sent>', function () {
    $w = uplWorld();
    $from = time();

    $this->actingAs($w['owner'])->post(route('intrapreneurs.store'), uplCompanyPayload(['logo_url' => UploadedFile::fake()->image('Logo.JPG')]))
        ->assertSessionHasNoErrors();

    $stored = Company::where('user_id', $w['owner']->id)->firstOrFail()->getRawOriginal('logo_url');
    uplExpectStamped($stored, '/storage/company-logos/pt-maju-jaya_', '.JPG', $from);
    Storage::disk('public')->assertExists(Str::after($stored, '/storage/'));
});

test('a work profile registered without a logo stores no logo and no file', function () {
    $w = uplWorld();

    $this->actingAs($w['owner'])->post(route('intrapreneurs.store'), uplCompanyPayload())->assertSessionHasNoErrors();

    expect(Company::where('user_id', $w['owner']->id)->firstOrFail()->getRawOriginal('logo_url'))->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('a new work profile logo deletes the old file and is named after the name sent with it', function () {
    $w = uplWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Lama', 'category_id' => $w['category']->id, 'logo_url' => uplPutFile('company-logos/old.png')]);
    $from = time();

    $this->actingAs($w['owner'])->put(route('intrapreneurs.update', $company), uplCompanyPayload(['name' => 'PT Baru Sekali', 'logo_url' => UploadedFile::fake()->image('new.webp')]))
        ->assertSessionHasNoErrors();

    $stored = $company->fresh()->getRawOriginal('logo_url');
    uplExpectStamped($stored, '/storage/company-logos/pt-baru-sekali_', '.webp', $from);
    Storage::disk('public')->assertMissing('company-logos/old.png');
    Storage::disk('public')->assertExists(Str::after($stored, '/storage/'));
});

test('the work profile delete flag removes the logo file; no file and no flag keeps it', function () {
    $w = uplWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Lama', 'category_id' => $w['category']->id, 'logo_url' => uplPutFile('company-logos/old.png')]);

    $this->actingAs($w['owner'])->put(route('intrapreneurs.update', $company), uplCompanyPayload(['name' => 'PT Lama']))->assertSessionHasNoErrors();
    expect($company->fresh()->getRawOriginal('logo_url'))->toBe('/storage/company-logos/old.png');
    Storage::disk('public')->assertExists('company-logos/old.png');

    $this->actingAs($w['owner'])->put(route('intrapreneurs.update', $company), uplCompanyPayload(['name' => 'PT Lama', 'delete_logo' => 1]))->assertSessionHasNoErrors();
    expect($company->fresh()->getRawOriginal('logo_url'))->toBeNull();
    Storage::disk('public')->assertMissing('company-logos/old.png');
});

test('a work profile logo may be 5 MB of any image type, bmp included, but not svg or pdf', function () {
    $w = uplWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Lama', 'category_id' => $w['category']->id]);
    $put = fn (UploadedFile $file) => $this->actingAs($w['owner'])->put(route('intrapreneurs.update', $company), uplCompanyPayload(['name' => 'PT Lama', 'logo_url' => $file]));

    $put(UploadedFile::fake()->image('a.png')->size(5121))->assertSessionHasErrors(['logo_url' => 'The logo url field must not be greater than 5120 kilobytes.']);
    $put(UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'))->assertSessionHasErrors(['logo_url' => 'The logo url field must be an image.']);
    $put(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'))->assertSessionHasErrors(['logo_url' => 'The logo url field must be an image.']);
    expect(Storage::disk('public')->allFiles())->toBe([]);

    $put(UploadedFile::fake()->image('a.png')->size(5120))->assertSessionHasNoErrors();
    $put(UploadedFile::fake()->image('a.bmp'))->assertSessionHasNoErrors();
    expect($company->fresh()->getRawOriginal('logo_url'))->toEndWith('.bmp');
});

test('a work profile loses its old logo file even when storing the new one fails', function () {
    $w = uplWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Lama', 'category_id' => $w['category']->id, 'logo_url' => uplPutFile('company-logos/old.png')]);
    $this->app->instance(UploadStorage::class, new class extends UploadStorage
    {
        public function store(UploadedFile $file, string $directory, ?string $name = null): string
        {
            throw new RuntimeException('Storage is not reachable.');
        }
    });

    $this->actingAs($w['owner'])->put(route('intrapreneurs.update', $company), uplCompanyPayload(['name' => 'PT Lama', 'logo_url' => UploadedFile::fake()->image('new.png')]))
        ->assertStatus(500);

    expect($company->fresh()->getRawOriginal('logo_url'))->toBe('/storage/company-logos/old.png');
    Storage::disk('public')->assertMissing('company-logos/old.png');
});

test('only the owner or an admin can change a work profile logo', function () {
    $w = uplWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Lama', 'category_id' => $w['category']->id, 'logo_url' => uplPutFile('company-logos/old.png')]);

    $this->actingAs($w['stranger'])->put(route('intrapreneurs.update', $company), uplCompanyPayload(['name' => 'PT Lama', 'logo_url' => UploadedFile::fake()->image('new.png')]))
        ->assertForbidden();
    expect(Storage::disk('public')->allFiles())->toBe(['company-logos/old.png']);

    $from = time();
    $this->actingAs($w['admin'])->put(route('intrapreneurs.update', $company), uplCompanyPayload(['name' => 'PT Lama', 'logo_url' => UploadedFile::fake()->image('new.png')]))
        ->assertSessionHasNoErrors();
    uplExpectStamped($company->fresh()->getRawOriginal('logo_url'), '/storage/company-logos/pt-lama_', '.png', $from);
    Storage::disk('public')->assertMissing('company-logos/old.png');
});

test('deleting a work profile leaves its local logo file on the disk', function () {
    $w = uplWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Lama', 'category_id' => $w['category']->id, 'logo_url' => uplPutFile('company-logos/old.png')]);

    $this->actingAs($w['owner'])->delete(route('intrapreneurs.destroy', $company))->assertRedirect();

    expect(Company::find($company->id))->toBeNull();
    Storage::disk('public')->assertExists('company-logos/old.png');
});

// --- Admin profile photo ---

test('an admin-created profile photo is stored as profile-photos/<slug with dashes>_<time>.<extension as sent>', function () {
    $w = uplWorld();
    $from = time();

    $this->actingAs($w['admin'])->post(route('users.store'), uplUserPayload(['profile_photo_url' => UploadedFile::fake()->image('Me.PNG')]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('users.index'));

    $stored = User::where('email', 'siti@example.com')->firstOrFail()->getRawOriginal('profile_photo_url');
    uplExpectStamped($stored, '/storage/profile-photos/siti-nur-aisyah_', '.PNG', $from);
    Storage::disk('public')->assertExists(Str::after($stored, '/storage/'));
});

test('an admin profile photo may be 5 MB and must be an image', function () {
    $w = uplWorld();
    $target = User::factory()->create(['email' => 'siti@example.com']);
    $put = fn (UploadedFile $file) => $this->actingAs($w['admin'])->put(route('users.update', $target), uplUserPayload(['password' => null, 'password_confirmation' => null, 'profile_photo_url' => $file]));

    $put(UploadedFile::fake()->image('a.png')->size(5121))->assertSessionHasErrors(['profile_photo_url' => 'The profile photo url field must not be greater than 5120 kilobytes.']);
    $put(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'))->assertSessionHasErrors(['profile_photo_url' => 'The profile photo url field must be an image.']);
    $this->actingAs($w['admin'])->post(route('users.store'), uplUserPayload(['email' => 'big@example.com', 'profile_photo_url' => UploadedFile::fake()->image('a.png')->size(5121)]))
        ->assertSessionHasErrors('profile_photo_url');
    expect(Storage::disk('public')->allFiles())->toBe([]);

    $put(UploadedFile::fake()->image('a.png')->size(5120))->assertSessionHasNoErrors();
    expect(Storage::disk('public')->allFiles())->toHaveCount(1);
});

test('an admin profile photo error comes back as JSON for a JSON request', function () {
    $w = uplWorld();
    $target = User::factory()->create(['email' => 'siti@example.com']);

    $this->actingAs($w['admin'])->putJson(route('users.update', $target), uplUserPayload(['password' => null, 'password_confirmation' => null, 'profile_photo_url' => UploadedFile::fake()->image('a.png')->size(5121)]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['profile_photo_url' => 'The profile photo url field must not be greater than 5120 kilobytes.']);
});

test('only admins can upload a photo through the admin user form', function () {
    $w = uplWorld();
    $target = User::factory()->create(['email' => 'siti@example.com', 'profile_photo_url' => uplPutFile('profile-photos/old.png')]);
    $payload = uplUserPayload(['password' => null, 'password_confirmation' => null, 'profile_photo_url' => UploadedFile::fake()->image('new.png')]);

    $this->actingAs($w['owner'])->put(route('users.update', $target), $payload)->assertForbidden();
    $this->actingAs($w['owner'])->post(route('users.store'), uplUserPayload(['email' => 'x@example.com', 'profile_photo_url' => UploadedFile::fake()->image('x.png')]))->assertForbidden();
    auth()->logout();
    $this->put(route('users.update', $target), $payload)->assertRedirect('/');

    expect($target->fresh()->getRawOriginal('profile_photo_url'))->toBe('/storage/profile-photos/old.png')
        ->and(Storage::disk('public')->allFiles())->toBe(['profile-photos/old.png']);
});

// --- Own profile photo ---

test('an own profile photo is stored as profile-photos/<slug with underscores>_<time>.<extension as sent>', function () {
    $w = uplWorld();
    $w['owner']->update(['profile_photo_url' => uplPutFile('profile-photos/old.png')]);
    $from = time();

    $this->actingAs($w['owner'])->patch(route('profile.update'), ['name' => 'Siti Nur Aisyah', 'profile_photo' => UploadedFile::fake()->image('Me.PNG')])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('success', 'Profile updated!');

    $stored = $w['owner']->fresh()->getRawOriginal('profile_photo_url');
    uplExpectStamped($stored, '/storage/profile-photos/siti_nur_aisyah_', '.PNG', $from);
    Storage::disk('public')->assertMissing('profile-photos/old.png');
    Storage::disk('public')->assertExists(Str::after($stored, '/storage/'));
});

test('the own profile delete flag removes the photo; no file and no flag keeps it', function () {
    $w = uplWorld();
    $w['owner']->update(['profile_photo_url' => uplPutFile('profile-photos/old.png')]);

    $this->actingAs($w['owner'])->patch(route('profile.update'), ['name' => 'Upload Owner'])->assertSessionHasNoErrors();
    expect($w['owner']->fresh()->getRawOriginal('profile_photo_url'))->toBe('/storage/profile-photos/old.png');
    Storage::disk('public')->assertExists('profile-photos/old.png');

    $this->actingAs($w['owner'])->patch(route('profile.update'), ['name' => 'Upload Owner', 'delete_profile_photo' => 1])->assertSessionHasNoErrors();
    expect($w['owner']->fresh()->getRawOriginal('profile_photo_url'))->toBeNull();
    Storage::disk('public')->assertMissing('profile-photos/old.png');
});

test('an own profile photo may be 10 MB and must be an image other than svg', function () {
    $w = uplWorld();
    $patch = fn (UploadedFile $file) => $this->actingAs($w['owner'])->patch(route('profile.update'), ['name' => 'Upload Owner', 'profile_photo' => $file]);

    $patch(UploadedFile::fake()->image('a.png')->size(10241))->assertSessionHasErrors(['profile_photo' => 'The profile photo field must not be greater than 10240 kilobytes.']);
    $patch(UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'))->assertSessionHasErrors(['profile_photo' => 'The profile photo field must be an image.']);
    $patch(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'))->assertSessionHasErrors(['profile_photo' => 'The profile photo field must be an image.']);
    expect(Storage::disk('public')->allFiles())->toBe([]);

    $patch(UploadedFile::fake()->image('a.png')->size(10240))->assertSessionHasNoErrors();
    expect(Storage::disk('public')->allFiles())->toHaveCount(1);
});

test('a guest cannot upload a profile photo', function () {
    uplWorld();

    $this->patch(route('profile.update'), ['name' => 'Guest', 'profile_photo' => UploadedFile::fake()->image('a.png')])
        ->assertRedirect('/');

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('with cloudinary an own profile photo is uploaded as uco/profile-photos/<slug>_<time> and the old cloudinary photo is destroyed', function () {
    $w = uplWorld();
    $fake = uplFakeCloudinary();
    $w['owner']->update(['profile_photo_url' => 'https://res.cloudinary.com/demo/image/upload/v9/uco/profile-photos/old_photo.jpg']);
    $from = time();

    $this->actingAs($w['owner'])->patch(route('profile.update'), ['name' => 'Siti Nur Aisyah', 'profile_photo' => UploadedFile::fake()->image('me.png')])
        ->assertSessionHasNoErrors();

    expect($fake->destroyed)->toBe(['uco/profile-photos/old_photo'])
        ->and($fake->uploads)->toHaveCount(1)
        ->and($fake->uploads[0]['resource_type'])->toBe('auto');
    uplExpectStamped($fake->uploads[0]['public_id'], 'uco/profile-photos/siti_nur_aisyah_', '', $from);
    expect($w['owner']->fresh()->getRawOriginal('profile_photo_url'))->toBe('https://res.cloudinary.com/demo/image/upload/v1/'.$fake->uploads[0]['public_id'].'.png')
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

// --- Product and service photo ---

test('an offering photo is stored under products or services with the hashed name Laravel gives the file', function (string $route, string $folder) {
    $w = uplWorld();
    $photo = UploadedFile::fake()->image('Cake.JPG');

    $this->actingAs($w['owner'])->post(route($route, $w['business']), uplOfferingPayload(['photo' => $photo]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('businesses.show', $w['business']));

    $stored = Product::where('business_id', $w['business']->id)->firstOrFail()->getRawOriginal('photo_url');
    expect($stored)->toBe("/storage/{$folder}/".$photo->hashName())
        ->and($stored)->toMatch('/^\/storage\/'.$folder.'\/[A-Za-z0-9]{40}\.jpg$/');
    Storage::disk('public')->assertExists(Str::after($stored, '/storage/'));
})->with([
    'product' => ['businesses.products.store', 'products'],
    'service' => ['businesses.services.store', 'services'],
]);

test('a product added without a photo has no photo and no file', function () {
    $w = uplWorld();

    $this->actingAs($w['owner'])->post(route('businesses.products.store', $w['business']), uplOfferingPayload())->assertSessionHasNoErrors();

    expect(Product::where('business_id', $w['business']->id)->firstOrFail()->getRawOriginal('photo_url'))->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('a new offering photo deletes the old file and wins over the delete flag', function (string $type, string $folder) {
    $w = uplWorld();
    $offering = Product::create(['business_id' => $w['business']->id, 'type' => $type, 'name' => 'Lama', 'description' => 'Lama', 'price_type' => 'fixed', 'price' => 1000, 'photo_url' => uplPutFile("{$folder}/old.png")]);
    $photo = UploadedFile::fake()->image('new.png');

    $this->actingAs($w['owner'])->put(route("businesses.{$folder}.update", [$w['business'], $offering]), uplOfferingPayload(['photo' => $photo, 'delete_photo' => 1]))
        ->assertSessionHasNoErrors();

    expect($offering->fresh()->getRawOriginal('photo_url'))->toBe("/storage/{$folder}/".$photo->hashName());
    Storage::disk('public')->assertMissing("{$folder}/old.png");
    Storage::disk('public')->assertExists("{$folder}/".$photo->hashName());
})->with([['product', 'products'], ['service', 'services']]);

test('the delete flag removes a product photo file but a service ignores it', function () {
    $w = uplWorld();
    $product = Product::create(['business_id' => $w['business']->id, 'type' => 'product', 'name' => 'Kopi', 'description' => 'Kopi', 'price_type' => 'fixed', 'price' => 1000, 'photo_url' => uplPutFile('products/kopi.png')]);
    $service = Product::create(['business_id' => $w['business']->id, 'type' => 'service', 'name' => 'Desain', 'description' => 'Desain', 'price_type' => 'fixed', 'price' => 1000, 'photo_url' => uplPutFile('services/desain.png')]);

    $this->actingAs($w['owner'])->put(route('businesses.products.update', [$w['business'], $product]), uplOfferingPayload(['delete_photo' => 1]))->assertSessionHasNoErrors();
    $this->actingAs($w['owner'])->put(route('businesses.services.update', [$w['business'], $service]), uplOfferingPayload(['delete_photo' => 1]))->assertSessionHasNoErrors();

    expect($product->fresh()->getRawOriginal('photo_url'))->toBeNull()
        ->and($service->fresh()->getRawOriginal('photo_url'))->toBe('/storage/services/desain.png');
    Storage::disk('public')->assertMissing('products/kopi.png');
    Storage::disk('public')->assertExists('services/desain.png');
});

test('an offering update without a photo keeps the stored photo and its file', function () {
    $w = uplWorld();
    $product = Product::create(['business_id' => $w['business']->id, 'type' => 'product', 'name' => 'Kopi', 'description' => 'Kopi', 'price_type' => 'fixed', 'price' => 1000, 'photo_url' => uplPutFile('products/kopi.png')]);

    $this->actingAs($w['owner'])->put(route('businesses.products.update', [$w['business'], $product]), uplOfferingPayload())->assertSessionHasNoErrors();

    expect($product->fresh()->getRawOriginal('photo_url'))->toBe('/storage/products/kopi.png');
    Storage::disk('public')->assertExists('products/kopi.png');
});

test('removing an offering deletes its photo file', function () {
    $w = uplWorld();
    $product = Product::create(['business_id' => $w['business']->id, 'type' => 'product', 'name' => 'Kopi', 'description' => 'Kopi', 'price_type' => 'fixed', 'price' => 1000, 'photo_url' => uplPutFile('products/kopi.png')]);

    $this->actingAs($w['owner'])->delete(route('businesses.products.destroy', [$w['business'], $product]))
        ->assertRedirect(route('businesses.show', $w['business']));

    expect(Product::find($product->id))->toBeNull();
    Storage::disk('public')->assertMissing('products/kopi.png');
});

test('an offering photo may be 10 MB in jpeg, png, gif or webp only', function () {
    $w = uplWorld();
    $post = fn (UploadedFile $file) => $this->actingAs($w['owner'])->post(route('businesses.products.store', $w['business']), uplOfferingPayload(['photo' => $file]));

    $post(UploadedFile::fake()->image('a.png')->size(10241))->assertSessionHasErrors(['photo' => 'The photo field must not be greater than 10240 kilobytes.']);
    $post(UploadedFile::fake()->image('a.bmp'))->assertSessionHasErrors(['photo' => 'The photo field must be a file of type: jpeg, png, jpg, gif, svg, webp.']);
    $post(UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'))->assertSessionHasErrors(['photo' => 'The photo field must be an image.']);
    $post(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'))->assertSessionHasErrors(['photo' => 'The photo field must be an image.']);
    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and(Product::count())->toBe(0);

    $post(UploadedFile::fake()->image('a.gif')->size(10240))->assertSessionHasNoErrors();
    $post(UploadedFile::fake()->image('a.webp'))->assertSessionHasNoErrors();
    expect(Storage::disk('public')->allFiles())->toHaveCount(2);
});

test('only people who run the business can upload an offering photo, and only for its own offerings', function () {
    $w = uplWorld();
    $product = Product::create(['business_id' => $w['business']->id, 'type' => 'product', 'name' => 'Kopi', 'description' => 'Kopi', 'price_type' => 'fixed', 'price' => 1000, 'photo_url' => uplPutFile('products/kopi.png')]);
    $other = Business::factory()->for($w['stranger'])->approved()->create(['category_id' => $w['category']->id, 'offering_type' => 'both']);

    $this->actingAs($w['stranger'])->post(route('businesses.products.store', $w['business']), uplOfferingPayload(['photo' => UploadedFile::fake()->image('a.png')]))->assertForbidden();
    $this->actingAs($w['stranger'])->put(route('businesses.products.update', [$w['business'], $product]), uplOfferingPayload(['photo' => UploadedFile::fake()->image('a.png')]))->assertForbidden();
    $this->actingAs($w['stranger'])->put(route('businesses.products.update', [$other, $product]), uplOfferingPayload(['photo' => UploadedFile::fake()->image('a.png')]))->assertNotFound();
    $this->actingAs($w['owner'])->put(route('businesses.services.update', [$w['business'], $product]), uplOfferingPayload(['photo' => UploadedFile::fake()->image('a.png')]))->assertNotFound();
    auth()->logout();
    $this->post(route('businesses.products.store', $w['business']), uplOfferingPayload(['photo' => UploadedFile::fake()->image('a.png')]))->assertRedirect('/');

    expect($product->fresh()->getRawOriginal('photo_url'))->toBe('/storage/products/kopi.png')
        ->and(Storage::disk('public')->allFiles())->toBe(['products/kopi.png']);
});

test('with cloudinary an offering photo is uploaded as uco/<folder>/<hash> and removing it destroys it there', function () {
    $w = uplWorld();
    $fake = uplFakeCloudinary();
    $photo = UploadedFile::fake()->image('cake.png');
    $publicId = 'uco/services/'.pathinfo($photo->hashName(), PATHINFO_FILENAME);

    $this->actingAs($w['owner'])->post(route('businesses.services.store', $w['business']), uplOfferingPayload(['photo' => $photo]))->assertSessionHasNoErrors();
    $service = Product::where('business_id', $w['business']->id)->firstOrFail();
    expect($service->getRawOriginal('photo_url'))->toBe('https://res.cloudinary.com/demo/image/upload/v1/'.$publicId.'.png')
        ->and($fake->uploads)->toBe([['public_id' => $publicId, 'resource_type' => 'auto']]);

    $this->actingAs($w['owner'])->delete(route('businesses.services.destroy', [$w['business'], $service]))->assertRedirect();

    expect($fake->destroyed)->toBe([$publicId, $publicId])
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

// --- Compression before storing ---

function uplUploadWide(string $form, array $w): string
{
    $image = UploadedFile::fake()->image('Wide.png', 2400, 600);
    $owner = test()->actingAs($w['owner']);

    $response = match ($form) {
        'business logo' => $owner->post(route('businesses.store'), uplBusinessPayload($w['business'], ['name' => 'Kedai Lebar', 'logo' => $image])),
        'work profile logo' => $owner->post(route('intrapreneurs.store'), uplCompanyPayload(['logo_url' => $image])),
        'admin profile photo' => test()->actingAs($w['admin'])->post(route('users.store'), uplUserPayload(['profile_photo_url' => $image])),
        'own profile photo' => $owner->patch(route('profile.update'), ['name' => 'Upload Owner', 'profile_photo' => $image]),
        'product photo' => $owner->post(route('businesses.products.store', $w['business']), uplOfferingPayload(['photo' => $image])),
        'service photo' => $owner->post(route('businesses.services.store', $w['business']), uplOfferingPayload(['photo' => $image])),
    };
    $response->assertSessionHasNoErrors();

    return match ($form) {
        'business logo' => Business::where('name', 'Kedai Lebar')->firstOrFail()->getRawOriginal('logo_url'),
        'work profile logo' => Company::where('user_id', $w['owner']->id)->firstOrFail()->getRawOriginal('logo_url'),
        'admin profile photo' => User::where('email', 'siti@example.com')->firstOrFail()->getRawOriginal('profile_photo_url'),
        'own profile photo' => $w['owner']->fresh()->getRawOriginal('profile_photo_url'),
        'product photo', 'service photo' => Product::where('business_id', $w['business']->id)->firstOrFail()->getRawOriginal('photo_url'),
    };
}

test('every form shrinks an uploaded image to fit 1200 px before storing it', function (string $form) {
    $stored = uplUploadWide($form, uplWorld());

    $size = getimagesizefromstring(Storage::disk('public')->get(Str::after($stored, '/storage/')));
    expect([$size[0], $size[1]])->toBe([1200, 300]);
})->with(['business logo', 'work profile logo', 'admin profile photo', 'own profile photo', 'product photo', 'service photo']);
