<?php

use App\Models\Business;
use App\Models\Category;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// --- World ---

function venWorld(): array
{
    $category = Category::create(['name' => 'Kuliner', 'slug' => 'kuliner']);
    $admin = User::factory()->admin()->create(['name' => 'Admin Person']);
    $owner = User::factory()->create(['name' => 'Owner Person']);
    $stranger = User::factory()->create(['name' => 'Stranger Person']);

    return compact('category', 'admin', 'owner', 'stranger');
}

function venBusinessPayload(Category $category, array $overrides = []): array
{
    return $overrides + [
        'name' => 'Warung Baru',
        'description' => 'Warung makan keluarga.',
        'category_id' => $category->id,
        'business_mode' => 'both',
    ];
}

function venCompanyPayload(Category $category, array $overrides = []): array
{
    return $overrides + [
        'name' => 'PT Student',
        'category_id' => $category->id,
        'position' => 'Staff',
        'job_description' => 'Mengelola data penjualan.',
    ];
}

function venNames($response, string $key = 'businesses'): array
{
    return $response->viewData($key)->pluck('name')->all();
}

// --- My testimony ---

test('guests are sent home from my testimony and its save; a json guest gets 401', function () {
    $this->get(route('uc-testimonies.my'))->assertRedirect('/');
    $this->post(route('uc-testimonies.store'), ['content' => 'Guest testimony text'])->assertRedirect('/');
    $this->postJson(route('uc-testimonies.store'), ['content' => 'Guest testimony text'])
        ->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);

    expect(User::withTestimony()->count())->toBe(0);
});

test('my testimony page shows the person their saved testimony; an admin can open it too', function () {
    $w = venWorld();
    $w['owner']->forceFill(['testimony' => 'Kampus yang hangat.'])->save();

    $this->actingAs($w['owner'])->get(route('uc-testimonies.my'))
        ->assertOk()
        ->assertViewIs('uc-testimonies.my')
        ->assertViewHas('user', fn ($user) => $user->id === $w['owner']->id)
        ->assertSee('Kampus yang hangat.')
        ->assertSee('Owner Person');

    $this->actingAs($w['admin'])->get(route('uc-testimonies.my'))
        ->assertOk()
        ->assertViewHas('user', fn ($user) => $user->id === $w['admin']->id);
});

test('saving a testimony stores the trimmed text with the time, redirects to my testimony and says so', function () {
    $w = venWorld();
    $this->travelTo('2026-12-01 09:30:00');

    $this->actingAs($w['owner'])->post(route('uc-testimonies.store'), ['content' => "   Belajar di UC membuka jalan.  \n "])
        ->assertRedirect(route('uc-testimonies.my'))
        ->assertSessionHas('success', 'Your testimony has been saved successfully!')
        ->assertSessionHasNoErrors();

    $owner = $w['owner']->fresh();
    expect($owner->getRawOriginal('testimony'))->toBe('Belajar di UC membuka jalan.')
        ->and($owner->submitted_at->toDateTimeString())->toBe('2026-12-01 09:30:00');
});

test('saving again replaces the testimony and moves the submitted time, keeping the featured flag', function () {
    $w = venWorld();
    $w['owner']->forceFill(['testimony' => 'Yang lama sekali.', 'submitted_at' => '2026-01-01 08:00:00', 'is_featured_testimony' => true])->save();
    $this->travelTo('2026-12-02 10:00:00');

    $this->actingAs($w['owner'])->post(route('uc-testimonies.store'), ['content' => 'Yang baru ditulis.'])
        ->assertSessionHas('success', 'Your testimony has been saved successfully!');

    $owner = $w['owner']->fresh();
    expect($owner->getRawOriginal('testimony'))->toBe('Yang baru ditulis.')
        ->and($owner->submitted_at->toDateTimeString())->toBe('2026-12-02 10:00:00')
        ->and($owner->is_featured_testimony)->toBeTrue();
});

test('a testimony is required, a string, and between 5 and 255 characters after trimming; nothing is saved when it fails', function (array $payload, string $message) {
    $w = venWorld();
    $w['owner']->forceFill(['testimony' => 'Tetap seperti ini.'])->save();

    $this->actingAs($w['owner'])->from(route('uc-testimonies.my'))->post(route('uc-testimonies.store'), $payload)
        ->assertRedirect(route('uc-testimonies.my'))
        ->assertSessionHasErrors(['content' => $message])
        ->assertSessionMissing('success');

    $owner = $w['owner']->fresh();
    expect($owner->getRawOriginal('testimony'))->toBe('Tetap seperti ini.')
        ->and($owner->submitted_at)->toBeNull();
})->with([
    'missing' => [[], 'The content field is required.'],
    'empty' => [['content' => ''], 'The content field is required.'],
    'only spaces' => [['content' => '      '], 'The content field is required.'],
    'four letters inside spaces' => [['content' => '  abcd  '], 'The content field must be at least 5 characters.'],
    '256 characters' => [['content' => str_repeat('a', 256)], 'The content field must not be greater than 255 characters.'],
    'a list' => [['content' => ['Sebuah daftar.']], 'The content field must be a string.'],
]);

test('a testimony of exactly 5 or exactly 255 characters is saved', function () {
    $w = venWorld();

    $this->actingAs($w['owner'])->post(route('uc-testimonies.store'), ['content' => 'abcde'])->assertSessionHasNoErrors();
    expect($w['owner']->fresh()->getRawOriginal('testimony'))->toBe('abcde');

    $this->actingAs($w['owner'])->post(route('uc-testimonies.store'), ['content' => str_repeat('b', 255)])->assertSessionHasNoErrors();
    expect($w['owner']->fresh()->getRawOriginal('testimony'))->toBe(str_repeat('b', 255));
});

test('a json testimony save that fails answers 422 with the content error', function () {
    $w = venWorld();

    $this->actingAs($w['owner'])->postJson(route('uc-testimonies.store'), ['content' => 'abc'])
        ->assertUnprocessable()
        ->assertExactJson([
            'message' => 'The content field must be at least 5 characters.',
            'errors' => ['content' => ['The content field must be at least 5 characters.']],
        ]);
});

test('a hidden person can still save a testimony and stays hidden and unfeatured', function () {
    $w = venWorld();
    $w['owner']->forceFill(['is_visible' => false])->save();

    $this->actingAs($w['owner'])->post(route('uc-testimonies.store'), ['content' => 'Masih bisa menulis.'])
        ->assertRedirect(route('uc-testimonies.my'))
        ->assertSessionHas('success', 'Your testimony has been saved successfully!');

    $this->assertDatabaseHas('users', [
        'id' => $w['owner']->id,
        'testimony' => 'Masih bisa menulis.',
        'is_visible' => false,
        'is_featured_testimony' => false,
    ]);
});

test('html in a testimony is stored as sent and read back without tags', function () {
    $w = venWorld();

    $this->actingAs($w['owner'])->post(route('uc-testimonies.store'), ['content' => 'Kuliah <b>seru</b><br>sekali']);

    $owner = $w['owner']->fresh();
    expect($owner->getRawOriginal('testimony'))->toBe('Kuliah <b>seru</b><br>sekali')
        ->and($owner->testimony)->toBe('Kuliah seru sekali');
});

test('only the testimony is taken from the form: other fields sent with it change nothing', function () {
    $w = venWorld();

    $this->actingAs($w['owner'])->post(route('uc-testimonies.store'), [
        'content' => 'Hanya kesaksian ini.',
        'is_featured_testimony' => 1,
        'is_visible' => 0,
        'name' => 'Someone Else',
        'role' => 'admin',
    ])->assertSessionHasNoErrors();

    $this->assertDatabaseHas('users', [
        'id' => $w['owner']->id,
        'testimony' => 'Hanya kesaksian ini.',
        'name' => 'Owner Person',
        'role' => 'user',
        'is_visible' => true,
        'is_featured_testimony' => false,
    ]);
});

// --- Testimony admin list ---

test('the admin testimony list searches the name or the testimony text and filters featured 1 and 0; other values show all', function () {
    $w = venWorld();
    User::factory()->create(['name' => 'Ani Lestari', 'testimony' => 'Dosen yang peduli.', 'is_featured_testimony' => true, 'submitted_at' => '2026-12-03 10:00:00']);
    User::factory()->create(['name' => 'Budi Santoso', 'testimony' => 'Ani membantu saya.', 'submitted_at' => '2026-12-02 10:00:00']);
    User::factory()->create(['name' => 'Citra Dewi', 'testimony' => 'Fasilitas lengkap.', 'submitted_at' => '2026-12-01 10:00:00']);
    User::factory()->create(['name' => 'Ani Kosong', 'testimony' => null]);

    $list = fn (array $query) => venNames($this->actingAs($w['admin'])->get(route('uc-testimonies.admin', $query)), 'users');

    expect($list([]))->toBe(['Ani Lestari', 'Budi Santoso', 'Citra Dewi'])
        ->and($list(['search' => 'Ani']))->toBe(['Ani Lestari', 'Budi Santoso'])
        ->and($list(['search' => '  peduli  ']))->toBe(['Ani Lestari'])
        ->and($list(['featured' => '1']))->toBe(['Ani Lestari'])
        ->and($list(['featured' => '0']))->toBe(['Budi Santoso', 'Citra Dewi'])
        ->and($list(['featured' => 'yes']))->toBe(['Ani Lestari', 'Budi Santoso', 'Citra Dewi'])
        ->and($list(['search' => 'Ani', 'featured' => '0']))->toBe(['Budi Santoso']);

    $this->actingAs($w['admin'])->get(route('uc-testimonies.admin', ['search' => 'Ani', 'featured' => '0']))
        ->assertOk()
        ->assertViewIs('uc-testimonies.admin')
        ->assertViewHas('filters', ['search' => 'Ani', 'featured' => '0'])
        ->assertViewHas('totalTestimonies', 3)
        ->assertViewHas('featuredTestimonies', 1);
});

test('the admin testimony list includes hidden people and admin accounts that have a testimony', function () {
    $w = venWorld();
    User::factory()->create(['name' => 'Hidden Person', 'testimony' => 'Tersembunyi.', 'is_visible' => false, 'submitted_at' => '2026-12-02 10:00:00']);
    $w['admin']->forceFill(['testimony' => 'Admin juga menulis.', 'submitted_at' => '2026-12-01 10:00:00'])->save();

    $response = $this->actingAs($w['admin'])->get(route('uc-testimonies.admin'))->assertOk();

    expect(venNames($response, 'users'))->toBe(['Hidden Person', 'Admin Person'])
        ->and($response->viewData('totalTestimonies'))->toBe(2);
});

test('the admin testimony list orders by newest submission, then newest account, then id, twelve to a page', function () {
    $w = venWorld();
    $this->travelTo('2026-11-01 08:00:00');
    foreach (range(1, 13) as $i) {
        User::factory()->create(['name' => "Writer {$i}", 'testimony' => "Kesaksian nomor {$i}.", 'submitted_at' => now()->addDays($i)]);
    }
    User::factory()->create(['name' => 'Never Submitted', 'testimony' => 'Tanpa tanggal.', 'submitted_at' => null]);
    $sameTimeA = User::factory()->create(['name' => 'Same Time A', 'testimony' => 'Sama.', 'submitted_at' => '2026-10-01 00:00:00']);
    $sameTimeB = User::factory()->create(['name' => 'Same Time B', 'testimony' => 'Sama.', 'submitted_at' => '2026-10-01 00:00:00']);

    $first = $this->actingAs($w['admin'])->get(route('uc-testimonies.admin'));
    $second = $this->actingAs($w['admin'])->get(route('uc-testimonies.admin', ['page' => 2]));

    expect(venNames($first, 'users'))->toBe(array_map(fn ($i) => "Writer {$i}", range(13, 2)))
        ->and($first->viewData('users')->total())->toBe(16)
        ->and(venNames($second, 'users'))->toBe(['Writer 1', 'Same Time B', 'Same Time A', 'Never Submitted'])
        ->and($sameTimeB->id)->toBeGreaterThan($sameTimeA->id);
});

// --- Public directory ---

test('the directory pages six ventures at a time, newest first, and its page links keep the query string', function () {
    $w = venWorld();
    $this->travelTo('2026-12-01 08:00:00');
    foreach (range(1, 7) as $i) {
        Business::factory()->for($w['owner'])->approved()->create(['name' => "Venture {$i}", 'category_id' => $w['category']->id]);
        $this->travel(1)->minutes();
    }

    $first = $this->get('/business?category='.$w['category']->id);
    $second = $this->get('/business?category='.$w['category']->id.'&page=2');

    expect(venNames($first))->toBe(['Venture 7', 'Venture 6', 'Venture 5', 'Venture 4', 'Venture 3', 'Venture 2'])
        ->and($first->viewData('businesses')->total())->toBe(7)
        ->and($first->viewData('businesses')->nextPageUrl())->toEndWith('/business?category='.$w['category']->id.'&page=2')
        ->and(venNames($second))->toBe(['Venture 1']);
});

test('the business directory search matches the name, the owner, the description, the city and the province', function () {
    $w = venWorld();
    $rina = User::factory()->create(['name' => 'Rina Wati']);
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'Kopi Pagi', 'description' => 'Roti hangat.', 'city' => 'Surabaya', 'province' => 'Jawa Timur', 'position' => 'Pendiri']);
    Business::factory()->for($rina)->approved()->create(['name' => 'Batik Sari', 'description' => 'Kain tulis halus.', 'city' => 'Solo', 'province' => 'Jawa Tengah']);
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'Kriya Bali', 'description' => 'Ukiran kayu.', 'city' => 'Denpasar', 'province' => 'Bali']);

    $search = fn (string $term) => venNames($this->get('/business?search='.urlencode($term)));

    expect($search('Kopi'))->toBe(['Kopi Pagi'])
        ->and($search('Rina'))->toBe(['Batik Sari'])
        ->and($search('Ukiran'))->toBe(['Kriya Bali'])
        ->and($search('Solo'))->toBe(['Batik Sari'])
        ->and($search('Bali'))->toBe(['Kriya Bali'])
        ->and($search('Jawa'))->toBe(['Batik Sari', 'Kopi Pagi'])
        ->and($search('Pendiri'))->toBe([])
        ->and($search('Nothing Like This'))->toBe([]);
});

test('the work profile directory search matches the name, the person, the job description, the position, the achievement, the city and the province', function () {
    $w = venWorld();
    $rina = User::factory()->create(['name' => 'Rina Wati']);
    Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Sinar', 'position' => 'Marketing Lead', 'job_description' => 'Mengelola kampanye digital.', 'achievement' => '- Best seller award', 'city' => 'Surabaya', 'province' => 'Jawa Timur', 'level_position' => 'Manajer']);
    Company::factory()->for($rina)->approved()->create(['name' => 'CV Laut', 'position' => 'Finance Staff', 'job_description' => 'Menyusun laporan keuangan.', 'city' => 'Makassar', 'province' => 'Sulawesi Selatan']);

    $search = fn (string $term) => venNames($this->get('/business?view=intrapreneur&search='.urlencode($term)));

    expect($search('Sinar'))->toBe(['PT Sinar'])
        ->and($search('Rina'))->toBe(['CV Laut'])
        ->and($search('kampanye'))->toBe(['PT Sinar'])
        ->and($search('Finance'))->toBe(['CV Laut'])
        ->and($search('award'))->toBe(['PT Sinar'])
        ->and($search('Makassar'))->toBe(['CV Laut'])
        ->and($search('Sulawesi'))->toBe(['CV Laut'])
        ->and($search('Manajer'))->toBe([]);
});

test('the directory filters city and province by partial text and the category exactly', function () {
    $w = venWorld();
    $other = Category::create(['name' => 'Jasa', 'slug' => 'jasa']);
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'Kopi Pagi', 'category_id' => $w['category']->id, 'city' => 'Surabaya', 'province' => 'Jawa Timur']);
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'Batik Sari', 'category_id' => $other->id, 'city' => 'Bandung', 'province' => 'Jawa Barat']);
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'Kriya Bali', 'category_id' => $w['category']->id, 'city' => 'Denpasar', 'province' => 'Bali']);

    expect(venNames($this->get('/business?province=jawa')))->toBe(['Batik Sari', 'Kopi Pagi'])
        ->and(venNames($this->get('/business?city=Sura')))->toBe(['Kopi Pagi'])
        ->and(venNames($this->get('/business?province=Jawa&category='.$w['category']->id)))->toBe(['Kopi Pagi'])
        ->and(venNames($this->get('/business?province=Jawa&city=Denpasar')))->toBe([]);
});

test('the business directory leaves out other venture types, hidden or unapproved businesses and those of hidden people', function () {
    $w = venWorld();
    $hiddenPerson = User::factory()->create(['is_visible' => false]);
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'Listed']);
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'Old Type', 'type' => 'intrapreneur']);
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'Hidden', 'is_visible' => false]);
    Business::factory()->for($w['owner'])->create(['name' => 'Waiting', 'approval_status' => 'pending']);
    Business::factory()->for($w['owner'])->create(['name' => 'Revise', 'approval_status' => 'need_revision']);
    Business::factory()->for($hiddenPerson)->approved()->create(['name' => 'Hidden Owner']);

    expect(venNames($this->get('/business')))->toBe(['Listed'])
        ->and(venNames($this->get('/business?view=entrepreneur')))->toBe(['Listed']);
});

test('the directory hands its script the provinces, the province to city map and the cities of the chosen province', function () {
    $w = venWorld();
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'A', 'province' => 'Jawa Timur', 'city' => 'Surabaya']);
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'B', 'province' => 'Jawa Timur', 'city' => 'Malang']);
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'C', 'province' => 'Bali', 'city' => 'Denpasar']);
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'D', 'province' => 'BALI', 'city' => 'Ubud']);
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'E', 'province' => null, 'city' => 'Kediri']);
    Business::factory()->for($w['owner'])->create(['name' => 'F', 'province' => 'Papua', 'city' => 'Jayapura', 'approval_status' => 'pending']);
    Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Timur', 'province' => 'Maluku', 'city' => 'Ambon']);

    $all = $this->get('/business');
    expect($all->viewData('availableProvinces')->values()->all())->toBe(['Bali', 'Jawa Timur'])
        ->and($all->viewData('directoryState'))->toEqual([
            'viewType' => 'entrepreneur',
            'isPending' => false,
            'provinceCityMap' => ['Jawa Timur' => ['Malang', 'Surabaya'], 'Bali' => ['Denpasar'], 'BALI' => ['Ubud']],
            'selectedProvince' => '',
            'selectedCity' => '',
            'availableCities' => collect(['Denpasar', 'Kediri', 'Malang', 'Surabaya', 'Ubud']),
        ]);

    $bali = $this->get('/business?province=bali&city=Ubud&status=pending');
    $state = $bali->viewData('directoryState');
    expect($state['availableCities']->all())->toBe(['Denpasar', 'Ubud'])
        ->and($state['selectedProvince'])->toBe('bali')
        ->and($state['selectedCity'])->toBe('Ubud')
        ->and($state['isPending'])->toBeTrue()
        ->and(venNames($bali))->toBe(['D']);

    $work = $this->get('/business?view=intrapreneur');
    expect($work->viewData('availableProvinces')->values()->all())->toBe(['Maluku'])
        ->and($work->viewData('directoryState')['provinceCityMap'])->toBe(['Maluku' => ['Ambon']]);
});

test('a list sent as the view counts as the default entrepreneur view', function () {
    $w = venWorld();
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'Kopi Pagi']);

    $response = $this->get('/business?view[]=intrapreneur')->assertOk();
    expect($response->viewData('viewType'))->toBe('entrepreneur')
        ->and(venNames($response))->toBe(['Kopi Pagi']);
});

test('current behaviour: an unknown view value lists businesses, passes the value on, and searches the businesses by the work profile columns', function () {
    $w = venWorld();
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'Kopi Pagi']);
    Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Sinar']);

    $response = $this->get('/business?view=x')->assertOk();
    expect($response->viewData('viewType'))->toBe('x')
        ->and(venNames($response))->toBe(['Kopi Pagi'])
        ->and($response->viewData('directoryState')['viewType'])->toBe('x');

    $statements = [];
    DB::beforeExecuting(function (string $sql) use (&$statements) {
        $statements[] = $sql;
    });
    $this->get('/business?view=x&search=Kopi');

    $search = collect($statements)->first(fn (string $sql) => str_starts_with($sql, 'select * from "businesses"'));
    expect($search)->toContain('"job_description" LIKE ?')
        ->and($search)->toContain('"position" LIKE ?')
        ->and($search)->toContain('"achievement" LIKE ?')
        ->and($search)->not->toContain('"description" LIKE ?');
});

// --- Showcase address ---

test('when a business and a work profile share an address the business wins, and a hidden business answers 404 instead of the work profile', function () {
    $w = venWorld();
    Company::factory()->for($w['stranger'])->approved()->create(['name' => 'Twin Name', 'slug' => 'twin-name']);
    $business = Business::factory()->for($w['owner'])->approved()->create(['name' => 'Twin Name', 'slug' => 'twin-name']);

    $this->get('/business/twin-name')->assertOk()->assertViewIs('businesses.show')
        ->assertViewHas('business', fn ($shown) => $shown->id === $business->id);

    $business->update(['is_visible' => false]);
    $this->get('/business/twin-name')->assertNotFound();
    $this->actingAs($w['stranger'])->get('/business/twin-name')->assertNotFound();
    $this->actingAs($w['owner'])->get('/business/twin-name')->assertOk()->assertViewIs('businesses.show')
        ->assertViewHas('showReviewNotice', true);
});

test('the work profile page receives its person and whether the viewer manages it', function () {
    $w = venWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Sinar']);

    $this->get('/business/'.$company->slug)->assertOk()->assertViewIs('work-profiles.show')
        ->assertViewHas('student', fn ($student) => $student->id === $w['owner']->id)
        ->assertViewHas('canManage', false)
        ->assertViewHas('showReviewNotice', false);
    $this->actingAs($w['owner'])->get('/business/'.$company->slug)
        ->assertViewHas('canManage', true)
        ->assertViewHas('showReviewNotice', false);
    $this->actingAs($w['admin'])->get('/business/'.$company->slug)->assertViewHas('canManage', true);
});

test('the business page hands the manage flag and the revenue only to its owner, a co-owner and an admin', function () {
    $w = venWorld();
    $business = Business::factory()->for($w['owner'])->approved()->create(['name' => 'Revenue Venture', 'revenue_range' => 'Rp 10 to 50 million a month']);
    $coOwner = User::factory()->create(['name' => 'Partner Person']);
    $business->members()->attach($coOwner->id);

    $seen = [];
    foreach (['guest' => null, 'stranger' => $w['stranger'], 'coOwner' => $coOwner, 'owner' => $w['owner'], 'admin' => $w['admin']] as $viewer => $user) {
        $response = ($user ? $this->actingAs($user) : $this)->get(route('businesses.show', $business))->assertOk();
        $seen[$viewer] = [$response->viewData('canManageBusiness'), $response->viewData('showRevenue'), str_contains($response->getContent(), 'Rp 10 to 50 million a month')];
    }

    expect($seen)->toBe([
        'guest' => [false, false, false],
        'stranger' => [false, false, false],
        'coOwner' => [true, true, true],
        'owner' => [true, true, true],
        'admin' => [true, true, true],
    ]);
});

// --- Venture forms ---

test('business owner options are only loaded for admins and editing keeps the selected co-owners', function () {
    $w = venWorld();
    withRegionTables();
    $business = Business::factory()->for($w['owner'])->approved()->create();
    $business->members()->attach($w['stranger']->id);

    foreach ([route('businesses.create'), route('businesses.edit', $business)] as $url) {
        $this->actingAs($w['owner'])->get($url)->assertOk()
            ->assertViewHas('users', fn ($users) => $users->isEmpty())
            ->assertDontSee('name="owner_ids[]"', false);

        $admin = $this->actingAs($w['admin'])->get($url)->assertOk()
            ->assertViewHas('users', fn ($users) => $users->modelKeys() === [$w['owner']->id, $w['stranger']->id])
            ->assertSee('name="owner_ids[]"', false);
    }

    $admin->assertViewHas('memberIds', [$w['stranger']->id])
        ->assertSee('value="'.$w['stranger']->id.'" selected', false);
});

test('the work profile form asks for a student only when an admin creates a profile', function () {
    $w = venWorld();
    withRegionTables();
    $company = Company::factory()->for($w['owner'])->approved()->create();

    foreach ([$w['admin'], $w['owner']] as $actor) {
        $create = $this->actingAs($actor)->get(route('intrapreneurs.create'))->assertOk()
            ->assertViewIs('work-profiles.form')->assertViewHas('company', null)
            ->assertSee('action="'.route('intrapreneurs.store').'"', false)
            ->assertDontSee('Delete work profile');
        expect(str_contains($create->getContent(), 'name="user_id"'))->toBe($actor->isAdmin());

        $this->get(route('intrapreneurs.edit', $company))->assertOk()
            ->assertDontSee('name="user_id"', false)
            ->assertSee('href="'.route('intrapreneurs.show', $company).'"', false)
            ->assertSee('Delete work profile');
    }
});

test('a student registering an empty business gets errors for name, description, category and mode, never for the owner, and nothing is stored', function () {
    $w = venWorld();

    $this->actingAs($w['owner'])->post(route('businesses.store'), [])
        ->assertSessionHasErrors(['name', 'description', 'category_id', 'business_mode'])
        ->assertSessionDoesntHaveErrors(['user_id']);
    $this->actingAs($w['owner'])->postJson(route('businesses.store'), ['business_mode' => 'shop', 'category_id' => 999])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'description', 'category_id', 'business_mode'])
        ->assertJsonMissingValidationErrors(['user_id']);

    expect(Business::count())->toBe(0);
});

// --- My businesses ---

test('current behaviour: My businesses lists what the person owns, newest first, hidden and pending included, and leaves out businesses they run as a co-owner', function () {
    $w = venWorld();
    $this->travelTo('2026-12-01 08:00:00');
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'First Owned']);
    $this->travel(1)->hours();
    Business::factory()->for($w['owner'])->create(['name' => 'Second Owned', 'approval_status' => 'pending', 'is_visible' => false]);
    $this->travel(1)->hours();
    $shared = Business::factory()->for($w['stranger'])->approved()->create(['name' => 'Run Together']);
    $shared->members()->attach($w['owner']->id);
    Company::factory()->for($w['owner'])->approved()->create(['name' => 'Employer One']);
    $this->travel(1)->hours();
    Company::factory()->for($w['owner'])->create(['name' => 'Employer Two', 'approval_status' => 'pending']);
    Company::factory()->for($w['stranger'])->approved()->create(['name' => 'Not Mine']);

    $response = $this->actingAs($w['owner'])->get(route('businesses.my'))->assertOk()->assertViewIs('businesses.my');

    expect(venNames($response, 'myBusinesses'))->toBe(['Second Owned', 'First Owned'])
        ->and(venNames($response, 'myCompanies'))->toBe(['Employer Two', 'Employer One']);

    $coOwnerView = $this->actingAs($w['stranger'])->get(route('businesses.my'));
    expect(venNames($coOwnerView, 'myBusinesses'))->toBe(['Run Together']);
});

test('an admin opening My businesses sees only their own, which is nothing', function () {
    $w = venWorld();
    Business::factory()->for($w['owner'])->approved()->create(['name' => 'Student Venture']);

    $response = $this->actingAs($w['admin'])->get(route('businesses.my'))->assertOk();
    expect($response->viewData('myBusinesses')->all())->toBe([])
        ->and($response->viewData('myCompanies')->all())->toBe([]);
});

// --- Work profile forms ---

test('a student work profile is stored for the student with the fields sent and the student is sent to its page', function () {
    $w = venWorld();

    $this->actingAs($w['owner'])->post(route('intrapreneurs.store'), venCompanyPayload($w['category'], [
        'user_id' => $w['stranger']->id,
        'level_position' => 'Staff',
        'company_scale' => 'Perusahaan swasta nasional',
        'year_started_working' => 2024,
        'achievement' => '- Not from this form',
        'approval_status' => 'approved',
    ]))
        ->assertRedirect('/business/pt-student')
        ->assertSessionHas('success', 'Work profile registered successfully!');

    $this->assertDatabaseHas('companies', [
        'slug' => 'pt-student',
        'name' => 'PT Student',
        'user_id' => $w['owner']->id,
        'category_id' => $w['category']->id,
        'position' => 'Staff',
        'level_position' => 'Staff',
        'company_scale' => 'Perusahaan swasta nasional',
        'year_started_working' => 2024,
        'job_description' => 'Mengelola data penjualan.',
        'achievement' => null,
        'is_visible' => true,
        'approval_status' => 'pending',
        'logo_url' => null,
    ]);
});

test('a work profile needs a job description of at least ten characters and a sensible start year', function () {
    $w = venWorld();

    $this->actingAs($w['owner'])->postJson(route('intrapreneurs.store'), venCompanyPayload($w['category'], ['job_description' => 'Pendek', 'year_started_working' => 1899]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['job_description', 'year_started_working']);
    $this->actingAs($w['owner'])->postJson(route('intrapreneurs.store'), venCompanyPayload($w['category'], ['year_started_working' => (int) date('Y') + 2]))
        ->assertJsonValidationErrors(['year_started_working']);

    expect(Company::count())->toBe(0);
});

// --- Achievements ---

test('an added achievement is trimmed and appended as a new bullet line, and json lists every item', function () {
    $w = venWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Sinar', 'achievement' => '- First award']);
    $empty = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Kosong', 'achievement' => null]);

    $this->actingAs($w['owner'])->postJson(route('intrapreneurs.add_achievement', $company), ['achievement' => '  Second award  '])
        ->assertOk()
        ->assertExactJson(['success' => true, 'message' => 'Achievement added successfully!', 'achievements' => ['First award', 'Second award']]);
    $this->actingAs($w['owner'])->post(route('intrapreneurs.add_achievement', $empty), ['achievement' => 'Only award'], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertExactJson(['success' => true, 'message' => 'Achievement added successfully!', 'achievements' => ['Only award']]);

    expect($company->fresh()->getRawOriginal('achievement'))->toBe("- First award\n- Second award")
        ->and($empty->fresh()->getRawOriginal('achievement'))->toBe('- Only award');
});

test('an achievement is required and at most 500 characters', function () {
    $w = venWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Sinar', 'achievement' => '- First award']);
    $url = route('intrapreneurs.add_achievement', $company);

    $this->actingAs($w['owner'])->postJson($url, ['achievement' => ''])->assertUnprocessable()->assertJsonValidationErrors(['achievement']);
    $this->actingAs($w['owner'])->postJson($url, ['achievement' => str_repeat('a', 501)])->assertUnprocessable()->assertJsonValidationErrors(['achievement']);
    $this->actingAs($w['owner'])->from('/business/'.$company->slug)->post($url, [])
        ->assertRedirect('/business/'.$company->slug)
        ->assertSessionHasErrors(['achievement']);
    expect($company->fresh()->getRawOriginal('achievement'))->toBe('- First award');

    $this->actingAs($w['owner'])->postJson($url, ['achievement' => str_repeat('a', 500)])->assertOk()->assertJson(['success' => true]);
});

test('deleting the last achievement empties the column; a form delete goes back with the success flash', function () {
    $w = venWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Sinar', 'achievement' => '- Only award']);
    $other = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Dua', 'achievement' => "- One\n- Two"]);

    $this->actingAs($w['owner'])->deleteJson(route('intrapreneurs.delete_achievement', $company), ['index' => 0, 'text' => 'Only award'])
        ->assertOk()
        ->assertExactJson(['success' => true, 'message' => 'Achievement deleted successfully!', 'achievements' => []]);
    expect($company->fresh()->getRawOriginal('achievement'))->toBeNull();

    $this->actingAs($w['owner'])->from('/business/'.$other->slug)->delete(route('intrapreneurs.delete_achievement', $other), ['index' => 0])
        ->assertRedirect('/business/'.$other->slug)
        ->assertSessionHas('success', 'Achievement deleted successfully!');
    expect($other->fresh()->getRawOriginal('achievement'))->toBe('- Two');
});

test('a stale achievement delete answers 200 with the exact refusal json, success and message first, also to a request that only says it is ajax', function () {
    $w = venWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Sinar', 'achievement' => "- One\n- Two"]);
    $url = route('intrapreneurs.delete_achievement', $company);
    $body = '{"success":false,"message":"This list changed in the meantime. Nothing was deleted; check the list and try again.","achievements":["One","Two"]}';

    expect($this->actingAs($w['owner'])->deleteJson($url, ['index' => 5])->assertStatus(200)->getContent())->toBe($body)
        ->and($this->actingAs($w['owner'])->delete($url, ['index' => 0, 'text' => 'Gone'], ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(200)->getContent())->toBe($body)
        ->and($this->actingAs($w['owner'])->deleteJson($url, ['index' => 0])->assertStatus(200)->getContent())
        ->toBe('{"success":true,"message":"Achievement deleted successfully!","achievements":["Two"]}');
});

test('a stale achievement delete through the form goes back with the exact error flash, no error bag and no old input', function () {
    $w = venWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Sinar', 'achievement' => '- One']);

    $this->actingAs($w['owner'])->from('/business/'.$company->slug)
        ->delete(route('intrapreneurs.delete_achievement', $company), ['index' => 3, 'text' => 'One'])
        ->assertStatus(302)
        ->assertRedirect('/business/'.$company->slug)
        ->assertSessionHas('error', 'This list changed in the meantime. Nothing was deleted; check the list and try again.')
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('success')
        ->assertSessionMissing('_old_input');

    $this->actingAs($w['owner'])->from('/business/'.$company->slug)
        ->delete(route('intrapreneurs.delete_achievement', $company), ['index' => 0, 'text' => 'One'])
        ->assertSessionHas('success', 'Achievement deleted successfully!')
        ->assertSessionMissing('error')
        ->assertSessionMissing('_old_input');
    expect($company->fresh()->getRawOriginal('achievement'))->toBeNull();
});

test('an achievement delete needs a whole index of zero or more', function () {
    $w = venWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Sinar', 'achievement' => '- One']);
    $url = route('intrapreneurs.delete_achievement', $company);

    $this->actingAs($w['owner'])->deleteJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['index']);
    $this->actingAs($w['owner'])->deleteJson($url, ['index' => -1])->assertUnprocessable()->assertJsonValidationErrors(['index']);
    $this->actingAs($w['owner'])->deleteJson($url, ['index' => 'first'])->assertUnprocessable()->assertJsonValidationErrors(['index']);

    expect($company->fresh()->getRawOriginal('achievement'))->toBe('- One');
});

test('current behaviour: an achievement containing " - " is read back as several achievements', function () {
    $w = venWorld();
    $company = Company::factory()->for($w['owner'])->approved()->create(['name' => 'PT Sinar', 'achievement' => null]);

    $this->actingAs($w['owner'])->postJson(route('intrapreneurs.add_achievement', $company), ['achievement' => 'Juara 1 - Lomba Nasional'])
        ->assertExactJson(['success' => true, 'message' => 'Achievement added successfully!', 'achievements' => ['Juara 1', 'Lomba Nasional']]);

    expect($company->fresh()->getRawOriginal('achievement'))->toBe('- Juara 1 - Lomba Nasional');
});
