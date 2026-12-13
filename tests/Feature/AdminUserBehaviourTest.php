<?php

use App\Actions\Users\SetUserVisibility;
use App\Models\Business;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// --- World ---

function usrAdmin(): User
{
    Storage::fake('public');
    withSqliteRegexp();

    return User::factory()->admin()->create(['name' => 'Zed Admin', 'major' => 'Admin Major', 'current_status' => 'Entrepreneur', 'student_status' => 'alumni', 'is_featured' => true]);
}

function usrPerson(string $name, array $attributes = []): User
{
    return User::factory()->create(['name' => $name] + $attributes);
}

function usrPayload(array $overrides = []): array
{
    return $overrides + [
        'name' => 'New Person',
        'email' => 'new.person@example.com',
        'password' => 'Secret-Password-123',
        'password_confirmation' => 'Secret-Password-123',
        'role' => 'user',
        'student_status' => 'alumni',
    ];
}

function usrNames($response): array
{
    return $response->viewData('users')->pluck('name')->all();
}

function usrErrorKeys(): array
{
    return session('errors')?->getBag('default')->keys() ?? [];
}

// --- Admin list: filters ---

test('search matches part of the name, email or student number, trims spaces and ignores a list', function () {
    $admin = usrAdmin();
    usrPerson('Alpha Person', ['email' => 'alpha@example.com', 'nis' => '1111']);
    usrPerson('Beta Person', ['email' => 'beta@uc.ac.id', 'nis' => '22334']);

    $names = fn (string $query) => usrNames($this->actingAs($admin)->get(route('users.index').$query));

    expect($names('?search=%20%20alpha%20%20'))->toBe(['Alpha Person'])
        ->and($names('?search=uc.ac'))->toBe(['Beta Person'])
        ->and($names('?search=233'))->toBe(['Beta Person'])
        ->and($names('?search=Admin'))->toBe([])
        ->and($names('?search[]=Alpha'))->toBe(['Beta Person', 'Alpha Person'])
        ->and($names('?search=nobody'))->toBe([]);
});

test('status, career, major and enrollment year filters; an unknown student status is ignored', function () {
    $admin = usrAdmin();
    usrPerson('One', ['student_status' => 'alumni', 'current_status' => 'ENTREPRENEUR', 'major' => 'Bisnis', 'year_of_enrollment' => '2021']);
    usrPerson('Two', ['student_status' => 'alumni aktif', 'current_status' => 'Intrapreneur', 'major' => 'Bisnis Digital', 'year_of_enrollment' => '2022']);
    usrPerson('Three', ['student_status' => 'active']);

    $names = fn (string $query) => usrNames($this->actingAs($admin)->get(route('users.index').$query));

    expect($names(''))->toBe(['Three', 'Two', 'One'])
        ->and($names('?student_status=alumni'))->toBe(['Two', 'One'])
        ->and($names('?student_status=active'))->toBe(['Three'])
        ->and($names('?student_status=student%20aktif'))->toBe(['Three', 'Two', 'One'])
        ->and($names('?current_status=entrepreneur'))->toBe(['One'])
        ->and($names('?current_status=INTRAPRENEUR'))->toBe(['Two'])
        ->and($names('?major=Bisnis'))->toBe(['One'])
        ->and($names('?year_of_enrollment=2022'))->toBe(['Two'])
        ->and($names('?major=Bisnis&year_of_enrollment=2022'))->toBe([]);
});

test('sorting by name or by enrollment year, other years counting as zero, unknown directions ignored', function () {
    $admin = usrAdmin();
    usrPerson('Charlie', ['year_of_enrollment' => '2020']);
    usrPerson('Alpha', ['year_of_enrollment' => 'unknown']);
    usrPerson('Bravo', ['year_of_enrollment' => '2023']);
    usrPerson('Delta', ['year_of_enrollment' => null]);

    $names = fn (string $query) => usrNames($this->actingAs($admin)->get(route('users.index').$query));

    expect($names('?sort_name=asc'))->toBe(['Alpha', 'Bravo', 'Charlie', 'Delta'])
        ->and($names('?sort_name=desc'))->toBe(['Delta', 'Charlie', 'Bravo', 'Alpha'])
        ->and($names('?sort_year=desc'))->toBe(['Bravo', 'Charlie', 'Delta', 'Alpha'])
        ->and($names('?sort_year=asc'))->toBe(['Delta', 'Alpha', 'Charlie', 'Bravo'])
        ->and($names('?sort_name=sideways&sort_year=up'))->toBe(['Delta', 'Bravo', 'Alpha', 'Charlie'])
        ->and($names('?sort_name=desc&sort_year=desc'))->toBe(['Delta', 'Charlie', 'Bravo', 'Alpha']);
});

test('the list pages ten users at a time and counts each user\'s own businesses', function () {
    $admin = usrAdmin();
    $people = collect(range(1, 12))->map(fn (int $i) => usrPerson(sprintf('Person %02d', $i)));
    Business::factory()->for($people[0])->count(2)->create();
    $member = Business::factory()->for($people[1])->create();
    $member->members()->attach($people[0]->id);

    $first = $this->actingAs($admin)->get(route('users.index'))->viewData('users');
    $second = $this->actingAs($admin)->get(route('users.index').'?page=2')->viewData('users');

    expect([$first->total(), $first->perPage(), $first->count(), $first->lastPage()])->toBe([12, 10, 10, 2])
        ->and($first->first()->name)->toBe('Person 12')
        ->and($second->pluck('name')->all())->toBe(['Person 02', 'Person 01'])
        ->and($second->pluck('businesses_count', 'name')->all())->toBe(['Person 02' => 1, 'Person 01' => 2]);
});

test('the list page hands back the filters as text and lists majors and enrollment years, admins included', function () {
    $admin = usrAdmin();
    usrPerson('A', ['major' => 'Management', 'year_of_enrollment' => '2019']);
    usrPerson('B', ['major' => 'Bisnis', 'year_of_enrollment' => '2023']);
    usrPerson('C', ['major' => 'Bisnis', 'year_of_enrollment' => 'unknown']);
    usrPerson('D', ['major' => '', 'year_of_enrollment' => '2023']);
    usrPerson('E', ['major' => null, 'year_of_enrollment' => '']);

    $response = $this->actingAs($admin)->get(route('users.index').'?search[]=x&current_status=Entrepreneur&sort_name=asc')->assertOk()->assertViewIs('users.index');

    expect($response->viewData('filters'))->toBe([
        'search' => '', 'sort_name' => 'asc', 'sort_year' => '', 'student_status' => '', 'current_status' => 'Entrepreneur', 'major' => '', 'year_of_enrollment' => '',
    ])
        ->and($response->viewData('availableMajors')->all())->toBe(['Admin Major', 'Bisnis', 'Management'])
        ->and($response->viewData('availableEnrollmentYears')->all())->toBe(['2023', '2019', 'unknown']);
});

test('current behaviour: the filter flag follows six keys and the career filter alone does not count', function () {
    $admin = usrAdmin();
    $flag = fn (string $query) => $this->actingAs($admin)->get(route('users.index').$query)->viewData('hasActiveFilters');

    foreach (['?search=zzz', '?sort_name=asc', '?sort_name=sideways', '?sort_year=asc', '?student_status=alumni', '?student_status=unknown', '?major=None', '?year_of_enrollment=1900'] as $query) {
        expect($flag($query))->toBeTrue();
    }

    expect($flag(''))->toBeFalse()
        ->and($flag('?search='))->toBeFalse()
        ->and($flag('?current_status=Nobody'))->toBeFalse();

    $this->actingAs($admin)->get(route('users.index').'?current_status=Nobody')->assertSee('No users yet.')->assertDontSee('No users match your filters.');
    $this->actingAs($admin)->get(route('users.index').'?search=zzz')->assertSee('No users match your filters.')->assertDontSee('No users yet.');
});

test('an ajax list request answers only the rows, varies on the header and keeps the filter flag', function () {
    $admin = usrAdmin();
    usrPerson('Row Person');

    $response = $this->actingAs($admin)->get(route('users.index').'?search=nobody', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertViewIs('users.partials.list')
        ->assertViewHas('hasActiveFilters', true)
        ->assertSee('No users match your filters.');

    expect($response->headers->get('Vary'))->toContain('X-Requested-With')
        ->and($response->getContent())->not->toContain('id="stat-total"');

    $this->actingAs($admin)->get(route('users.index'), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertViewHas('hasActiveFilters', false)
        ->assertSee('Row Person');
});

// --- Admin list: counters ---

test('the counters leave admins out, read the career in any case and include legacy alumni', function () {
    $admin = usrAdmin();
    usrPerson('E1', ['current_status' => 'entrepreneur', 'is_featured' => true]);
    usrPerson('E2', ['current_status' => 'ENTREPRENEUR']);
    usrPerson('I1', ['current_status' => 'Intrapreneur', 'student_status' => 'alumni', 'is_featured' => true]);
    usrPerson('A1', ['student_status' => 'alumni aktif', 'is_featured' => true]);

    $page = $this->actingAs($admin)->get(route('users.index'));
    expect(collect(['totalUsers', 'totalEntrepreneurs', 'totalIntrapreneurs', 'totalAlumni', 'featuredUserCount', 'featuredIntrapreneurCount', 'featuredEntrepreneurCount'])->map(fn ($key) => $page->viewData($key))->all())
        ->toBe([4, 2, 1, 2, 3, 1, 1]);

    $stats = $this->actingAs($admin)->get(route('users.stats'))->assertOk();
    expect($stats->json())->toBe([
        'total' => 4, 'entrepreneurs' => 2, 'intrapreneurs' => 1, 'alumni' => 2,
        'featured' => 3, 'featured_intrapreneurs' => 1, 'featured_entrepreneurs' => 1,
    ]);
});

test('the stats answer zeros when there is nobody but admins', function () {
    $admin = usrAdmin();

    expect($this->actingAs($admin)->getJson(route('users.stats'))->assertOk()->json())->toBe([
        'total' => 0, 'entrepreneurs' => 0, 'intrapreneurs' => 0, 'alumni' => 0,
        'featured' => 0, 'featured_intrapreneurs' => 0, 'featured_entrepreneurs' => 0,
    ]);
});

// --- Access ---

test('guests are sent to the home page, students are refused; an unverified admin still gets in', function () {
    Storage::fake('public');
    $student = usrPerson('Student');
    $unverified = User::factory()->admin()->unverified()->create();
    $requests = [
        ['get', route('users.index')],
        ['get', route('users.stats')],
        ['get', route('users.create')],
        ['get', route('users.edit', $student)],
        ['post', route('users.store')],
        ['put', route('users.update', $student)],
        ['post', route('users.toggle-status', $student)],
        ['post', route('users.toggle-featured', $student)],
    ];

    foreach ($requests as [$method, $url]) {
        $this->{$method}($url)->assertRedirect('/');
        $this->actingAs($student)->{$method}($url)->assertForbidden();
        auth()->logout();
    }

    expect($student->fresh()->is_visible)->toBeTrue();
    withSqliteRegexp();
    $this->actingAs($unverified)->get(route('users.index'))->assertOk();
});

test('an unknown user id answers 404 on the admin user routes', function () {
    $admin = usrAdmin();

    $this->actingAs($admin)->get(route('users.edit', 99999))->assertNotFound();
    $this->actingAs($admin)->put(route('users.update', 99999), usrPayload())->assertNotFound();
    $this->actingAs($admin)->post(route('users.toggle-status', 99999))->assertNotFound();
    $this->actingAs($admin)->post(route('users.toggle-featured', 99999))->assertNotFound();
});

test('there is no admin route to delete a user', function () {
    $admin = usrAdmin();
    $student = usrPerson('Stays');

    expect(Route::has('users.destroy'))->toBeFalse();
    $this->actingAs($admin)->delete('/admin/users/'.$student->id)->assertStatus(405);
    expect(User::find($student->id))->not->toBeNull();
});

// --- Store ---

test('store names each missing required field, and student status only when the role is user', function () {
    $admin = usrAdmin();

    $this->actingAs($admin)->post(route('users.store'), [])->assertSessionHasErrors();
    expect(usrErrorKeys())->toBe(['name', 'email', 'password', 'role']);

    $this->actingAs($admin)->post(route('users.store'), usrPayload(['student_status' => null]));
    expect(usrErrorKeys())->toBe(['student_status']);

    $this->actingAs($admin)->post(route('users.store'), usrPayload(['role' => 'superuser', 'student_status' => null]));
    expect(usrErrorKeys())->toBe(['role']);

    $this->actingAs($admin)->post(route('users.store'), usrPayload(['password' => 'Abc1234', 'password_confirmation' => 'Abc1234']));
    expect(usrErrorKeys())->toBe(['password']);

    $this->actingAs($admin)->post(route('users.store'), usrPayload(['password_confirmation' => 'Different-123']));
    expect(usrErrorKeys())->toBe(['password']);

    expect(User::where('email', 'new.person@example.com')->exists())->toBeFalse();

    $this->actingAs($admin)->post(route('users.store'), usrPayload(['password' => 'Abcd1234', 'password_confirmation' => 'Abcd1234']))->assertSessionHasNoErrors();
});

test('store and update share the length limits of the profile fields', function () {
    $admin = usrAdmin();
    $limits = [
        'name' => 255, 'prefix_title' => 255, 'suffix_title' => 255, 'phone_number' => 50, 'mobile_number' => 50, 'whatsapp' => 50,
        'linkedin' => 255, 'nis' => 255, 'year_of_enrollment' => 50, 'graduate_year' => 50, 'major' => 255, 'current_status' => 255,
    ];
    $atLimit = collect($limits)->map(fn (int $max) => str_repeat('a', $max))->all();
    $overLimit = collect($limits)->map(fn (int $max) => str_repeat('a', $max + 1))->all();

    $this->actingAs($admin)->post(route('users.store'), usrPayload($overLimit + ['personal_email' => 'not-an-email']));
    expect(usrErrorKeys())->toBe(['name', 'prefix_title', 'suffix_title', 'personal_email', 'phone_number', 'mobile_number', 'whatsapp', 'linkedin', 'nis', 'year_of_enrollment', 'graduate_year', 'major', 'current_status']);

    $this->actingAs($admin)->post(route('users.store'), usrPayload($atLimit))->assertSessionHasNoErrors();
    $stored = User::where('email', 'new.person@example.com')->firstOrFail();
    expect(mb_strlen($stored->getRawOriginal('phone_number')))->toBe(50)
        ->and(mb_strlen($stored->getRawOriginal('major')))->toBe(255);

    $target = usrPerson('Target', ['email' => 'target@example.com']);
    $this->actingAs($admin)->put(route('users.update', $target), usrPayload($overLimit + ['email' => 'target@example.com', 'password' => null, 'password_confirmation' => null, 'personal_email' => 'nope']));
    expect(usrErrorKeys())->toBe(['name', 'prefix_title', 'suffix_title', 'personal_email', 'phone_number', 'mobile_number', 'whatsapp', 'linkedin', 'nis', 'year_of_enrollment', 'graduate_year', 'major', 'current_status']);

    $this->actingAs($admin)->put(route('users.update', $target), usrPayload($atLimit + ['email' => 'target@example.com', 'password' => null, 'password_confirmation' => null]))->assertSessionHasNoErrors();
});

test('store checks the flags, the activity PDF size and the businesses to assign', function () {
    $admin = usrAdmin();

    $this->actingAs($admin)->post(route('users.store'), usrPayload([
        'owned_businesses' => [99999],
        'is_visible' => 'maybe',
        'show_contact_details' => 'maybe',
    ]));
    expect(usrErrorKeys())->toBe(['show_contact_details', 'is_visible', 'owned_businesses.0']);

    $this->actingAs($admin)->post(route('users.store'), usrPayload([
        'activities_doc_url' => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf'),
        'owned_businesses' => 'not-a-list',
    ]));
    expect(usrErrorKeys())->toBe(['activities_doc_url', 'owned_businesses']);

    expect(User::where('email', 'new.person@example.com')->exists())->toBeFalse();

    $this->actingAs($admin)->post(route('users.store'), usrPayload([
        'profile_photo_url' => UploadedFile::fake()->image('ok.jpg')->size(5120),
        'activities_doc_url' => UploadedFile::fake()->create('ok.pdf', 10240, 'application/pdf'),
    ]))->assertSessionHasNoErrors();
});

test('store writes empty fields as null, contact sharing and featured off, and admins as active even when alumni is sent', function () {
    $admin = usrAdmin();

    $this->actingAs($admin)->post(route('users.store'), usrPayload([
        'testimony' => '',
        'nis' => '',
        'major' => 'Management',
    ]))->assertRedirect(route('users.index'));

    $user = User::where('email', 'new.person@example.com')->firstOrFail();
    expect($user->getRawOriginal('testimony'))->toBeNull()
        ->and($user->nis)->toBeNull()
        ->and($user->major)->toBe('Management')
        ->and($user->role)->toBe('user')
        ->and($user->show_contact_details)->toBeFalse()
        ->and($user->is_featured)->toBeFalse();

    $this->actingAs($admin)->post(route('users.store'), usrPayload(['email' => 'boss@example.com', 'role' => 'admin', 'student_status' => 'alumni', 'show_contact_details' => 1]));
    $boss = User::where('email', 'boss@example.com')->firstOrFail();
    expect($boss->student_status)->toBe('active')
        ->and($boss->role)->toBe('admin')
        ->and($boss->show_contact_details)->toBeTrue();
});

// --- Update ---

test('update accepts the user\'s own email, refuses another\'s, and checks the password and the photo delete flag', function () {
    $admin = usrAdmin();
    $target = usrPerson('Target', ['email' => 'target@example.com']);
    usrPerson('Other', ['email' => 'other@example.com']);
    $base = usrPayload(['name' => 'Target', 'email' => 'target@example.com', 'password' => null, 'password_confirmation' => null]);

    $this->actingAs($admin)->put(route('users.update', $target), $base)->assertSessionHasNoErrors();

    $this->actingAs($admin)->put(route('users.update', $target), ['email' => 'other@example.com'] + $base);
    expect(usrErrorKeys())->toBe(['email']);

    $this->actingAs($admin)->put(route('users.update', $target), ['password' => 'Short1', 'password_confirmation' => 'Short1'] + $base);
    expect(usrErrorKeys())->toBe(['password']);

    $this->actingAs($admin)->put(route('users.update', $target), ['password' => 'Long-Enough-1', 'password_confirmation' => 'Mismatch-123'] + $base);
    expect(usrErrorKeys())->toBe(['password']);

    $this->actingAs($admin)->put(route('users.update', $target), ['delete_profile_photo_url' => 'maybe'] + $base);
    expect(usrErrorKeys())->toBe(['delete_profile_photo_url']);

    expect($target->fresh()->email)->toBe('target@example.com');
});

test('unsent optional profile fields are written as null on admin update', function () {
    $admin = usrAdmin();
    $target = usrPerson('Target', [
        'email' => 'target@example.com',
        'testimony' => 'An old testimony',
        'nis' => '777',
    ]);

    $this->actingAs($admin)->put(route('users.update', $target), usrPayload([
        'name' => 'Target', 'email' => 'target@example.com', 'password' => null, 'password_confirmation' => null,
    ]))->assertRedirect(route('users.show', $target))->assertSessionHasNoErrors();

    $target->refresh();
    expect($target->getRawOriginal('testimony'))->toBeNull()
        ->and($target->nis)->toBeNull()
        ->and($target->student_status)->toBe('alumni');
});

test('the admin form, badge and filter agree on stored student statuses', function ($stored, $value, $label) {
    $admin = usrAdmin();
    $user = usrPerson('Target', ['student_status' => $stored]);
    $form = $this->actingAs($admin)->get(route('users.edit', $user))->assertOk();
    preg_match('#<select name="student_status".*?</select>#s', $form->getContent(), $match);

    expect(substr_count($match[0], '<option'))->toBe(4)
        ->and($match[0])->toMatch('#<option value="'.$value.'"\s+selected>'.$label.'</option>#')
        ->and($user->display_status)->toBe($value === 'alumni' ? 'Alumni' : 'Student');

    $page = $this->get(route('users.index', ['student_status' => $value]))->assertOk();
    expect(usrNames($page))->toBe(['Target']);
    $page->assertSee('>'.$label.'</span>', false);

    $this->put(route('users.update', $user), usrPayload(['email' => $user->email, 'student_status' => $value]))
        ->assertSessionHasNoErrors();
    expect($user->refresh()->student_status)->toBe($value);
})->with([
    ['active', 'active', 'Student, active'],
    ['student aktif', 'active', 'Student, active'],
    ['inactive', 'inactive', 'Student, inactive'],
    ['student non aktif', 'inactive', 'Student, inactive'],
    ['cuti', 'cuti', 'Student, on leave'],
    ['student cuti', 'cuti', 'Student, on leave'],
    ['alumni', 'alumni', 'Alumni'],
    ['alumni aktif', 'alumni', 'Alumni'],
    ['alumni non aktif', 'alumni', 'Alumni'],
    ['alumni cuti', 'alumni', 'Alumni'],
]);

test('admin user forms reject old and unknown student statuses', function ($status) {
    $admin = usrAdmin();
    $target = usrPerson('Target');
    $payload = usrPayload(['student_status' => $status]);

    $this->actingAs($admin)->post(route('users.store'), $payload)->assertSessionHasErrors('student_status');
    $this->put(route('users.update', $target), $payload)->assertSessionHasErrors('student_status');
})->with(['student aktif', 'alumni cuti', 'unknown']);

test('edit offers only businesses owned by someone else; create offers every business', function () {
    $admin = usrAdmin();
    $target = usrPerson('Target');
    $own = Business::factory()->for($target)->create();
    $others = Business::factory()->for(usrPerson('Other'))->create();

    $this->actingAs($admin)->get(route('users.edit', $target))->assertOk()
        ->assertViewHas('availableBusinesses', fn ($list) => $list->pluck('id')->all() === [$others->id] && ! $list->first()->relationLoaded('category'))
        ->assertViewMissing('ownedBusinessIds')->assertViewMissing('provinces');

    $this->actingAs($admin)->get(route('users.create'))->assertOk()
        ->assertViewHas('availableBusinesses', fn ($list) => $list->pluck('id')->sort()->values()->all() === [$own->id, $others->id] && ! $list->first()->relationLoaded('category'))
        ->assertViewMissing('ownedBusinessIds')->assertViewMissing('provinces')
        ->assertViewHas('userToEdit', null);
});

// --- Business assignment ---

test('current behaviour: assigning a business moves it away from its owner and leaves co-owners and approval alone', function () {
    $admin = usrAdmin();
    $previous = usrPerson('Previous Owner');
    $coOwner = usrPerson('Co Owner');
    $target = usrPerson('Target', ['email' => 'target@example.com']);
    $business = Business::factory()->for($previous)->approved()->featured()->create();
    $business->members()->attach($coOwner->id);

    $this->actingAs($admin)->put(route('users.update', $target), usrPayload([
        'name' => 'Target', 'email' => 'target@example.com', 'password' => null, 'password_confirmation' => null, 'owned_businesses' => [$business->id],
    ]))->assertSessionHasNoErrors();

    $business->refresh();
    expect($business->user_id)->toBe($target->id)
        ->and($business->approval_status)->toBe('approved')
        ->and($business->is_featured)->toBeTrue()
        ->and($business->members->pluck('id')->all())->toBe([$coOwner->id])
        ->and($previous->businesses()->count())->toBe(0);

    $this->actingAs($admin)->put(route('users.update', $previous), usrPayload([
        'name' => 'Previous Owner', 'email' => $previous->email, 'password' => null, 'password_confirmation' => null, 'owned_businesses' => [],
    ]))->assertSessionHasNoErrors();
    expect($business->fresh()->user_id)->toBe($target->id);

    $this->actingAs($admin)->put(route('users.update', $previous), usrPayload([
        'name' => 'Previous Owner', 'email' => $previous->email, 'password' => null, 'password_confirmation' => null, 'owned_businesses' => [$business->id, 99999],
    ]));
    expect(usrErrorKeys())->toBe(['owned_businesses.1'])
        ->and($business->fresh()->user_id)->toBe($target->id);
});

// --- Hide and show ---

test('hiding a user writes false on them and their work profiles and leaves their business rows untouched', function () {
    $admin = usrAdmin();
    $person = usrPerson('Hidden Person', ['is_featured' => true]);
    $business = Business::factory()->for($person)->approved()->featured()->create();
    $shown = Company::factory()->for($person)->approved()->create();
    $alreadyHidden = Company::factory()->for($person)->create(['is_visible' => false]);
    $otherBusiness = Business::factory()->for(usrPerson('Bystander'))->approved()->create();

    $this->actingAs($admin)->postJson(route('users.toggle-status', $person))->assertOk()->assertExactJson([
        'success' => true, 'is_visible' => false, 'is_featured' => false, 'message' => "User 'Hidden Person' has been deactivated successfully.",
    ]);

    $person->refresh();
    $business->refresh();
    expect([$person->is_visible, $person->is_featured])->toBe([false, false])
        ->and([$business->is_visible, $business->is_featured, $business->approval_status])->toBe([true, true, 'approved'])
        ->and(Business::visible()->pluck('id')->all())->toBe([$otherBusiness->id])
        ->and([$shown->fresh()->is_visible, $alreadyHidden->fresh()->is_visible])->toBe([false, false]);

    $this->actingAs($admin)->from(route('users.index'))->post(route('users.toggle-status', $person))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('success', "User 'Hidden Person' has been activated successfully.");

    expect([$person->fresh()->is_visible, $person->fresh()->is_featured])->toBe([true, false])
        ->and([$shown->fresh()->is_visible, $alreadyHidden->fresh()->is_visible])->toBe([true, true])
        ->and(Business::visible()->pluck('id')->sort()->values()->all())->toBe([$business->id, $otherBusiness->id]);
});

test('current behaviour: showing a user marks every business row of theirs visible, even a rejected one', function () {
    $admin = usrAdmin();
    $person = usrPerson('Returning', ['is_visible' => false]);
    $business = Business::factory()->for($person)->create();
    $business->applyApprovalStatus('rejected', 'Not a real business');
    expect($business->fresh()->is_visible)->toBeFalse();

    $this->actingAs($admin)->postJson(route('users.toggle-status', $person))->assertJson(['is_visible' => true]);

    $business->refresh();
    expect([$business->is_visible, $business->approval_status, $business->rejection_reason])->toBe([true, 'rejected', 'Not a real business'])
        ->and(Business::visible()->whereKey($business->id)->exists())->toBeFalse();
});

test('a hidden owner leaves a business public while a visible co-owner runs it', function () {
    $admin = usrAdmin();
    $owner = usrPerson('Owner');
    $partner = usrPerson('Partner');
    $business = Business::factory()->for($owner)->approved()->create();
    $business->members()->attach($partner->id);

    $this->actingAs($admin)->postJson(route('users.toggle-status', $owner))->assertJson(['is_visible' => false]);
    expect(Business::visible()->whereKey($business->id)->exists())->toBeTrue();

    $this->actingAs($admin)->postJson(route('users.toggle-status', $partner))->assertJson(['is_visible' => false]);
    expect(Business::visible()->whereKey($business->id)->exists())->toBeFalse()
        ->and($business->fresh()->is_visible)->toBeTrue();

    $this->actingAs($admin)->postJson(route('users.toggle-status', $partner))->assertJson(['is_visible' => true]);
    expect(Business::visible()->whereKey($business->id)->exists())->toBeTrue()
        ->and($owner->fresh()->is_visible)->toBeFalse();
});

test('the hide and show toggle answers JSON to an ajax request and also works on an admin account', function () {
    $admin = usrAdmin();
    $person = usrPerson('Toggled');
    $otherAdmin = User::factory()->admin()->create(['name' => 'Other Admin']);

    $this->actingAs($admin)->post(route('users.toggle-status', $person), [], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertJson(['success' => true, 'is_visible' => false]);

    $this->actingAs($admin)->postJson(route('users.toggle-status', $otherAdmin))->assertOk()->assertJson(['is_visible' => false]);
    expect($otherAdmin->fresh()->is_visible)->toBeFalse();
});

test('featuring a hidden user is refused with a flash; a hidden user who is still featured can be un-featured', function () {
    $admin = usrAdmin();
    $hidden = usrPerson('Hidden One', ['is_visible' => false]);
    $stuck = usrPerson('Stuck One', ['is_visible' => false, 'is_featured' => true]);

    $this->actingAs($admin)->from(route('users.index'))->post(route('users.toggle-featured', $hidden))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('error', 'Cannot feature an inactive user. Please activate the user first.');
    $this->actingAs($admin)->post(route('users.toggle-featured', $hidden), [], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertStatus(422)->assertExactJson(['success' => false, 'message' => 'Cannot feature an inactive user. Please activate the user first.']);
    expect($hidden->fresh()->is_featured)->toBeFalse();

    $this->actingAs($admin)->postJson(route('users.toggle-featured', $stuck))->assertOk()->assertExactJson([
        'success' => true, 'is_featured' => false, 'message' => "User 'Stuck One' has been removed from featured list.",
    ]);
    expect($stuck->fresh()->is_featured)->toBeFalse();
});

// --- Own profile form ---

test('the profile form has its own text limits, skills up to 1000 characters and a photo limit above the admin form\'s 5 MB', function () {
    Storage::fake('public');
    $user = usrPerson('Profile Person');
    $patch = fn (array $data) => $this->actingAs($user)->patch(route('profile.update'), $data + ['name' => 'Profile Person']);

    $this->actingAs($user)->patch(route('profile.update'), []);
    expect(usrErrorKeys())->toBe(['name']);

    $patch([
        'name' => str_repeat('a', 256), 'prefix_title' => str_repeat('a', 256), 'personal_email' => 'nope', 'phone_number' => str_repeat('1', 51),
        'whatsapp' => str_repeat('1', 51), 'year_of_enrollment' => str_repeat('1', 51), 'skills' => str_repeat('x', 1001),
        'show_contact_details' => 'maybe',
    ]);
    expect(usrErrorKeys())->toBe(['prefix_title', 'name', 'personal_email', 'phone_number', 'whatsapp', 'show_contact_details', 'year_of_enrollment', 'skills']);

    $patch([
        'profile_photo' => UploadedFile::fake()->image('big.jpg')->size(6000),
        'skills' => str_repeat('x', 1000),
    ])->assertSessionHasNoErrors();

    $admin = usrAdmin();
    $this->actingAs($admin)->post(route('users.store'), usrPayload(['profile_photo_url' => UploadedFile::fake()->image('big.jpg')->size(6000)]));
    expect(usrErrorKeys())->toBe(['profile_photo_url']);
});

test('the profile form ignores account fields and turns contact sharing off when the box is not sent', function () {
    Storage::fake('public');
    $user = usrPerson('Own Person', [
        'email' => 'own@example.com', 'show_contact_details' => true, 'student_status' => 'alumni', 'major' => 'Bisnis',
        'nis' => '123', 'testimony' => 'Kept testimony', 'current_status' => 'Entrepreneur', 'graduate_year' => '2024',
    ]);
    $hash = $user->password;

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Own Person Renamed', 'email' => 'changed@example.com', 'role' => 'admin', 'is_featured' => 1, 'is_visible' => 0,
        'student_status' => 'student aktif', 'major' => 'Other', 'nis' => '999', 'testimony' => 'Changed', 'password' => 'Brand-New-123',
        'graduate_year' => '',
    ])->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->only(['name', 'email', 'role', 'is_featured', 'is_visible', 'student_status', 'major', 'nis', 'current_status', 'graduate_year', 'show_contact_details']))->toBe([
        'name' => 'Own Person Renamed', 'email' => 'own@example.com', 'role' => 'user', 'is_featured' => false, 'is_visible' => true,
        'student_status' => 'alumni', 'major' => 'Bisnis', 'nis' => '123', 'current_status' => 'Entrepreneur', 'graduate_year' => null, 'show_contact_details' => false,
    ])
        ->and($user->getRawOriginal('testimony'))->toBe('Kept testimony')
        ->and($user->password)->toBe($hash);
});

// --- Action and scopes ---

test('SetUserVisibility updates the user, un-features when hiding and cascades to ventures', function () {
    $person = usrPerson('Action Person', ['is_featured' => true]);
    $business = Business::factory()->for($person)->create(['is_visible' => false]);
    $company = Company::factory()->for($person)->approved()->create();
    $action = new SetUserVisibility;

    $action($person, false);
    expect([$person->fresh()->is_visible, $person->fresh()->is_featured])->toBe([false, false])
        ->and($company->fresh()->is_visible)->toBeFalse()
        ->and($business->fresh()->is_visible)->toBeFalse();

    $action($person, true);
    expect([$person->fresh()->is_visible, $person->fresh()->is_featured])->toBe([true, false])
        ->and($company->fresh()->is_visible)->toBeTrue()
        ->and($business->fresh()->is_visible)->toBeTrue();
});

test('User scopes select admins, public people, career focus and filled columns', function () {
    usrAdmin();
    usrPerson('Visible Founder', ['current_status' => 'ENTREPRENEUR', 'major' => 'Bisnis']);
    usrPerson('Hidden Founder', ['is_visible' => false, 'current_status' => 'Entrepreneur', 'major' => '']);
    usrPerson('Visible Employee', ['current_status' => 'Intrapreneur', 'major' => null]);

    expect(User::admins()->pluck('name')->all())->toBe(['Zed Admin'])
        ->and(User::public()->orderBy('name')->pluck('name')->all())->toBe(['Visible Employee', 'Visible Founder'])
        ->and(User::nonAdmins()->career(User::CAREER_ENTREPRENEUR)->orderBy('name')->pluck('name')->all())->toBe(['Hidden Founder', 'Visible Founder'])
        ->and(User::public()->career(User::CAREER_ENTREPRENEUR, User::CAREER_INTRAPRENEUR)->orderBy('name')->pluck('name')->all())->toBe(['Visible Employee', 'Visible Founder'])
        ->and(User::career()->count())->toBe(0)
        ->and(User::filledColumn('major')->orderBy('major')->pluck('major')->all())->toBe(['Admin Major', 'Bisnis'])
        ->and(User::where('name', 'Visible Founder')->firstOrFail()->isPublic())->toBeTrue()
        ->and(User::where('name', 'Hidden Founder')->firstOrFail()->isPublic())->toBeFalse()
        ->and(User::where('name', 'Zed Admin')->firstOrFail()->isPublic())->toBeFalse();
});

test('the admin student status filter also accepts inactive and cuti', function () {
    $admin = usrAdmin();
    usrPerson('Inactive One', ['student_status' => 'inactive']);
    usrPerson('Leave One', ['student_status' => 'cuti']);
    usrPerson('Active One', ['student_status' => 'active']);

    $names = fn (string $query) => usrNames($this->actingAs($admin)->get(route('users.index').$query));

    expect($names('?student_status=inactive'))->toBe(['Inactive One'])
        ->and($names('?student_status=cuti'))->toBe(['Leave One']);
});

test('the admin user forms keep picked businesses selected after a failed save', function () {
    $admin = usrAdmin();
    $target = usrPerson('Target');
    $picked = Business::factory()->for(usrPerson('Other'))->create();
    $unpicked = Business::factory()->for(usrPerson('Third'))->create();

    $this->actingAs($admin)->from(route('users.create'))->post(route('users.store'), ['owned_businesses' => [$picked->id]]);
    $createHtml = $this->actingAs($admin)->get(route('users.create'))->assertOk()->getContent();
    expect($createHtml)->toMatch('#<option value="'.$picked->id.'"\s+selected>#')
        ->not->toMatch('#<option value="'.$unpicked->id.'"\s+selected>#');

    $this->actingAs($admin)->from(route('users.edit', $target))->put(route('users.update', $target), ['owned_businesses' => [$picked->id]]);
    $editHtml = $this->actingAs($admin)->get(route('users.edit', $target))->assertOk()->getContent();
    expect($editHtml)->toMatch('#<option value="'.$picked->id.'"\s+selected>#')
        ->not->toMatch('#<option value="'.$unpicked->id.'"\s+selected>#');
});

test('the profile form checks and saves every shared text field in form order plus the deletion flags', function () {
    Storage::fake('public');
    $user = usrPerson('Full Profile');

    $this->actingAs($user)->patch(route('profile.update'), [
        'prefix_title' => str_repeat('a', 256),
        'name' => str_repeat('a', 256),
        'suffix_title' => str_repeat('a', 256),
        'personal_email' => 'bad',
        'phone_number' => str_repeat('1', 51),
        'mobile_number' => str_repeat('1', 51),
        'whatsapp' => str_repeat('1', 51),
        'linkedin' => str_repeat('a', 256),
        'show_contact_details' => 'maybe',
        'current_status' => str_repeat('a', 256),
        'year_of_enrollment' => str_repeat('1', 51),
        'graduate_year' => str_repeat('1', 51),
        'activities_caption' => ['not-a-string'],
        'delete_profile_photo' => 'maybe',
        'delete_activities_files' => [['nested']],
        'delete_certification_files' => [['nested']],
    ]);
    expect(usrErrorKeys())->toBe([
        'prefix_title', 'name', 'suffix_title', 'personal_email', 'phone_number', 'mobile_number', 'whatsapp', 'linkedin',
        'show_contact_details', 'current_status', 'year_of_enrollment', 'graduate_year', 'activities_caption',
        'delete_profile_photo', 'delete_activities_files.0', 'delete_certification_files.0',
    ]);

    $saved = [
        'prefix_title' => 'Dr.',
        'name' => 'Full Profile Saved',
        'suffix_title' => 'M.Kom',
        'personal_email' => 'personal@example.com',
        'phone_number' => '0315551234',
        'mobile_number' => '08123456789',
        'whatsapp' => '08123456789',
        'linkedin' => 'https://linkedin.com/in/full',
        'current_status' => 'Intrapreneur',
        'year_of_enrollment' => '2020',
        'graduate_year' => '2024',
        'activities_caption' => 'Campus pitch day',
    ];
    $this->actingAs($user)->patch(route('profile.update'), $saved + ['show_contact_details' => '1'])->assertSessionHasNoErrors();
    expect($user->fresh()->only(array_keys($saved)))->toBe($saved)
        ->and($user->fresh()->show_contact_details)->toBeTrue();

    $admin = usrAdmin();
    $this->actingAs($admin)->put(route('users.update', $user), usrPayload([
        'email' => $user->email, 'password' => null, 'password_confirmation' => null,
        'delete_activities_files' => [['nested']],
    ]));
    expect(usrErrorKeys())->toBe(['delete_activities_files.0']);
});

test('the admin user list gives URL sorting and student status priority over a JSON body', function () {
    $admin = usrAdmin();
    usrPerson('Alice', ['student_status' => 'active', 'year_of_enrollment' => '2021']);
    usrPerson('Bob', ['student_status' => 'active', 'year_of_enrollment' => '2020']);
    usrPerson('Carol', ['student_status' => 'alumni']);

    foreach (['sort_name' => ['Alice', 'Bob'], 'sort_year' => ['Bob', 'Alice']] as $sort => $expected) {
        $response = $this->actingAs($admin)->json('GET', route('users.index').'?student_status=active&'.$sort.'=asc', [
            'student_status' => 'alumni', $sort => 'desc',
        ]);
        expect(usrNames($response))->toBe($expected);
    }
});
