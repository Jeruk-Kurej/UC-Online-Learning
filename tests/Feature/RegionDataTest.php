<?php

use App\Models\Business;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// --- World ---

function regWorld(): array
{
    withRegionTables();

    DB::table('provinces')->insert([
        ['id' => '51', 'name' => 'BALI'],
        ['id' => '53', 'name' => 'NUSA TENGGARA-TIMUR'],
        ['id' => '74', 'name' => 'SULAWESI TENGGARA'],
        ['id' => '99', 'name' => 'EMPTY PROVINCE'],
    ]);
    DB::table('regencies')->insert([
        ['id' => '5171', 'province_id' => '51', 'name' => 'KOTA DENPASAR'],
        ['id' => '7472', 'province_id' => '74', 'name' => 'KOTA BAU-BAU'],
        ['id' => '7401', 'province_id' => '74', 'name' => 'KABUPATEN BUTON'],
    ]);

    return [
        'admin' => User::factory()->admin()->create(),
        'owner' => User::factory()->create(),
        'category' => jasaCategory(),
    ];
}

function regBusiness(array $w, array $overrides = []): Business
{
    return Business::factory()->for($w['owner'])->approved()->create($overrides + [
        'name' => 'Region Venture',
        'description' => 'A venture with a place.',
        'category_id' => $w['category']->id,
        'offering_type' => 'both',
    ]);
}

function regCompany(array $w, array $overrides = []): Company
{
    return Company::factory()->for($w['owner'])->approved()->create($overrides + [
        'name' => 'Region Corp',
        'position' => 'Lead',
        'job_description' => 'Leads the regional team.',
        'category_id' => $w['category']->id,
    ]);
}

function regRegionSelects(string $html): string
{
    preg_match_all('/<select name="(?:province|city)".*?<\/select>/s', $html, $selects);

    return implode("\n", $selects[0]);
}

function regBusinessPayload(array $w, array $overrides = []): array
{
    return $overrides + [
        'name' => 'Region Venture',
        'description' => 'A venture with a place.',
        'category_id' => $w['category']->id,
        'business_mode' => 'both',
    ];
}

function regCompanyPayload(array $w, array $overrides = []): array
{
    return $overrides + [
        'name' => 'Region Corp',
        'position' => 'Lead',
        'job_description' => 'Leads the regional team.',
        'category_id' => $w['category']->id,
    ];
}

// --- Regencies endpoint ---

test('the regencies endpoint sends guests to the home page, and JSON guests a 401', function () {
    regWorld();

    $this->get('/api/regencies?province_id=35')->assertRedirect('/');
    $this->getJson('/api/regencies?province_id=35')->assertUnauthorized();
});

test('the regencies endpoint returns the exact JSON body of a province, sorted by name, ids as numbers and names title-cased', function () {
    $w = regWorld();

    $response = $this->actingAs($w['owner'])->get(route('api.regencies', ['province_id' => '35']))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/json')
        ->and($response->getContent())->toBe('[{"id":3573,"name":"Kota Malang"},{"id":3578,"name":"Kota Surabaya"}]');
});

test('the regencies endpoint capitalises each part of a hyphenated name and keeps other provinces out', function () {
    $w = regWorld();

    $this->actingAs($w['owner'])->getJson('/api/regencies?province_id=74')->assertOk()->assertExactJson([
        ['id' => 7401, 'name' => 'Kabupaten Buton'],
        ['id' => 7472, 'name' => 'Kota Bau-Bau'],
    ]);
    $this->actingAs($w['owner'])->getJson('/api/regencies?province_id=51')->assertExactJson([
        ['id' => 5171, 'name' => 'Kota Denpasar'],
    ]);
});

test('the regencies endpoint answers an empty list for an unknown, empty, listed or regency-less province', function () {
    $w = regWorld();

    foreach (['?province_id=12', '?province_id=', '?province_id[]=35', '?province_id=99', '', '?province=35'] as $query) {
        $response = $this->actingAs($w['owner'])->get('/api/regencies'.$query)->assertOk();
        expect($response->getContent())->toBe('[]');
    }
});

test('the regencies endpoint orders the cities by name, not by id', function () {
    $w = regWorld();
    DB::table('regencies')->insert(['id' => '5172', 'province_id' => '51', 'name' => 'KABUPATEN BADUNG']);

    $response = $this->actingAs($w['owner'])->get('/api/regencies?province_id=51')->assertOk();

    expect($response->getContent())->toBe('[{"id":5172,"name":"Kabupaten Badung"},{"id":5171,"name":"Kota Denpasar"}]');
});

test('the regencies endpoint escapes non-ASCII letters and slashes in the JSON body and keeps quotes, ampersands and tags as they are', function () {
    $w = regWorld();
    DB::table('regencies')->insert(['id' => '5301', 'province_id' => '53', 'name' => "KOTA İNDAH D'ARC & \"CO\" <B> / X"]);

    $response = $this->actingAs($w['owner'])->get('/api/regencies?province_id=53')->assertOk();

    expect($response->getContent())->toBe('[{"id":5301,"name":"Kota \u0130ndah D\'arc & \"Co\" <B> \/ X"}]');
});

test('the regencies endpoint does not query the regencies when no province is sent', function () {
    $w = regWorld();
    $this->actingAs($w['owner']);

    foreach (['', '?province_id=', '?province_id[]=35', '?province=35'] as $query) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/api/regencies'.$query)->assertOk();
        $regencyQueries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, 'regencies'));
        DB::disableQueryLog();

        expect($regencyQueries->all())->toBe([]);
    }
});

test('the regencies endpoint answers admins the same as students', function () {
    $w = regWorld();

    $this->actingAs($w['admin'])->getJson('/api/regencies?province_id=35')->assertExactJson([
        ['id' => 3573, 'name' => 'Kota Malang'],
        ['id' => 3578, 'name' => 'Kota Surabaya'],
    ]);
});

// --- Create forms ---

test('the business create form receives every province sorted by name and no city', function () {
    $w = regWorld();

    foreach ([$w['owner'], $w['admin']] as $actor) {
        $response = $this->actingAs($actor)->get(route('businesses.create'))->assertOk();

        expect($response->viewData('provinces')->pluck('name')->all())->toBe(['BALI', 'EMPTY PROVINCE', 'JAWA TIMUR', 'NUSA TENGGARA-TIMUR', 'SULAWESI TENGGARA'])
            ->and($response->viewData('selectedProvinceId'))->toBeNull()
            ->and($response->viewData('availableCities')->all())->toBe([])
            ->and($response->viewData('selectedCityId'))->toBeNull();
    }
});

test('the work profile create form receives every province sorted by name and no city', function () {
    $w = regWorld();

    foreach ([$w['owner'], $w['admin']] as $actor) {
        $response = $this->actingAs($actor)->get(route('intrapreneurs.create'))->assertOk();

        expect($response->viewData('provinces')->pluck('name')->all())->toBe(['BALI', 'EMPTY PROVINCE', 'JAWA TIMUR', 'NUSA TENGGARA-TIMUR', 'SULAWESI TENGGARA'])
            ->and($response->viewData('selectedProvinceId'))->toBeNull()
            ->and($response->viewData('availableCities')->all())->toBe([])
            ->and($response->viewData('selectedCityId'))->toBeNull();
    }
});

test('the create forms render province options by id with ucwords labels and a disabled city select', function () {
    $w = regWorld();

    foreach ([route('businesses.create'), route('intrapreneurs.create')] as $url) {
        $html = regRegionSelects($this->actingAs($w['owner'])->get($url)->getContent());

        expect($html)->toContain('data-regencies-url="/api/regencies"')
            ->and($html)->toContain('data-region-city-placeholder="Choose a province first"')
            ->and($html)->toContain('data-region-city-starts-disabled')
            ->and(preg_match_all('/<option value="(\d+)"\s*>\s*([^<]+?)\s*<\/option>/', $html, $options))->toBe(5)
            ->and($options[1])->toBe(['51', '99', '35', '53', '74'])
            ->and($options[2])->toBe(['Bali', 'Empty Province', 'Jawa Timur', 'Nusa Tenggara-timur', 'Sulawesi Tenggara'])
            ->and(preg_match('/<option value="\d+" selected>/', $html))->toBe(0);
    }
});

test('the create forms select nothing and list no city even when the student already has a business and a work profile with a region', function () {
    $w = regWorld();
    regBusiness($w, ['province' => 'JAWA TIMUR', 'city' => 'KOTA SURABAYA']);
    regCompany($w, ['province' => 'Jawa Timur', 'city' => 'Kota Surabaya']);

    foreach ([$w['owner'], $w['admin']] as $actor) {
        foreach ([route('businesses.create'), route('intrapreneurs.create')] as $url) {
            $response = $this->actingAs($actor)->get($url)->assertOk();

            expect($response->viewData('selectedProvinceId'))->toBeNull()
                ->and($response->viewData('availableCities')->all())->toBe([])
                ->and($response->viewData('selectedCityId'))->toBeNull()
                ->and(preg_match('/<option value="\d+" selected>/', regRegionSelects($response->getContent())))->toBe(0);
        }
    }
});

test('the admin user forms receive the provinces sorted by name with only id and name', function () {
    $w = regWorld();
    withSqliteRegexp();

    foreach ([route('users.create'), route('users.edit', $w['owner'])] as $url) {
        $response = $this->actingAs($w['admin'])->get($url)->assertOk();

        expect($response->viewData('provinces')->toArray())->toBe([
            ['id' => 51, 'name' => 'BALI'],
            ['id' => 99, 'name' => 'EMPTY PROVINCE'],
            ['id' => 35, 'name' => 'JAWA TIMUR'],
            ['id' => 53, 'name' => 'NUSA TENGGARA-TIMUR'],
            ['id' => 74, 'name' => 'SULAWESI TENGGARA'],
        ]);
    }
});

// --- Edit forms: selected province and city ---

test('the business edit form selects the saved province and city whatever their case, as id strings', function () {
    $w = regWorld();

    foreach ([['Jawa Timur', 'Kota Surabaya'], ['JAWA TIMUR', 'KOTA SURABAYA'], ['jawa timur', 'kota surabaya']] as [$province, $city]) {
        $business = regBusiness($w, ['name' => "Venture {$province}", 'province' => $province, 'city' => $city]);

        foreach ([$w['owner'], $w['admin']] as $actor) {
            $response = $this->actingAs($actor)->get(route('businesses.edit', $business))->assertOk();

            expect($response->viewData('selectedProvinceId'))->toBe('35')
                ->and($response->viewData('selectedCityId'))->toBe('3578')
                ->and($response->viewData('availableCities')->pluck('name', 'id')->all())->toBe([3573 => 'KOTA MALANG', 3578 => 'KOTA SURABAYA']);
        }
    }
});

test('the work profile edit form selects the saved province and city whatever their case, as id strings', function () {
    $w = regWorld();

    foreach ([['Sulawesi Tenggara', 'Kota Bau-Bau'], ['SULAWESI TENGGARA', 'KOTA BAU-BAU'], ['sulawesi tenggara', 'kota bau-bau']] as [$province, $city]) {
        $company = regCompany($w, ['name' => "Corp {$province}", 'province' => $province, 'city' => $city]);

        foreach ([$w['owner'], $w['admin']] as $actor) {
            $response = $this->actingAs($actor)->get(route('intrapreneurs.edit', $company))->assertOk();

            expect($response->viewData('selectedProvinceId'))->toBe('74')
                ->and($response->viewData('selectedCityId'))->toBe('7472')
                ->and($response->viewData('availableCities')->pluck('name', 'id')->all())->toBe([7401 => 'KABUPATEN BUTON', 7472 => 'KOTA BAU-BAU']);
        }
    }
});

test('the edit forms receive every province sorted by name, like the create forms', function () {
    $w = regWorld();
    $business = regBusiness($w, ['province' => 'JAWA TIMUR', 'city' => 'KOTA MALANG']);
    $company = regCompany($w, ['province' => 'Jawa Timur', 'city' => 'Kota Malang']);

    foreach ([route('businesses.edit', $business), route('intrapreneurs.edit', $company)] as $url) {
        $response = $this->actingAs($w['owner'])->get($url)->assertOk();

        expect($response->viewData('provinces')->pluck('name')->all())->toBe(['BALI', 'EMPTY PROVINCE', 'JAWA TIMUR', 'NUSA TENGGARA-TIMUR', 'SULAWESI TENGGARA'])
            ->and($response->viewData('selectedCityId'))->toBe('3573');
    }
});

test('the edit forms order the cities of the saved province by name, not by id', function () {
    $w = regWorld();
    DB::table('regencies')->insert(['id' => '5172', 'province_id' => '51', 'name' => 'KABUPATEN BADUNG']);
    $business = regBusiness($w, ['province' => 'BALI', 'city' => 'KOTA DENPASAR']);
    $company = regCompany($w, ['province' => 'Bali', 'city' => 'Kota Denpasar']);

    foreach ([route('businesses.edit', $business), route('intrapreneurs.edit', $company)] as $url) {
        $response = $this->actingAs($w['owner'])->get($url)->assertOk();

        expect($response->viewData('availableCities')->pluck('name', 'id')->all())->toBe([5172 => 'KABUPATEN BADUNG', 5171 => 'KOTA DENPASAR'])
            ->and($response->viewData('selectedCityId'))->toBe('5171');
    }
});

test('the edit forms render the selected options, the city labels with ucwords casing and the enabled city select', function () {
    $w = regWorld();
    $business = regBusiness($w, ['province' => 'SULAWESI TENGGARA', 'city' => 'KOTA BAU-BAU']);
    $company = regCompany($w, ['province' => 'Sulawesi Tenggara', 'city' => 'Kota Bau-Bau']);

    foreach ([route('businesses.edit', $business), route('intrapreneurs.edit', $company)] as $url) {
        $html = regRegionSelects($this->actingAs($w['owner'])->get($url)->getContent());

        expect($html)->toContain('data-region-city-placeholder="Choose a city"')
            ->and($html)->not->toContain('data-region-city-starts-disabled')
            ->and(preg_match_all('/<option value="(\d+)" selected>\s*([^<]+?)\s*<\/option>/', $html, $selected))->toBe(2)
            ->and($selected[1])->toBe(['74', '7472'])
            ->and($selected[2])->toBe(['Sulawesi Tenggara', 'Kota Bau-bau'])
            ->and($html)->toMatch('/<option value="7401"\s*>\s*Kabupaten Buton\s*<\/option>/');
    }
});

test('the edit forms select nothing when the saved province is missing or unknown', function () {
    $w = regWorld();

    foreach ([[null, 'Kota Surabaya'], ['Atlantis', 'Kota Surabaya'], ['', '']] as $i => [$province, $city]) {
        $business = regBusiness($w, ['name' => "Lost Venture {$i}", 'province' => $province, 'city' => $city]);
        $company = regCompany($w, ['name' => "Lost Corp {$i}", 'province' => $province, 'city' => $city]);

        foreach ([route('businesses.edit', $business), route('intrapreneurs.edit', $company)] as $url) {
            $response = $this->actingAs($w['owner'])->get($url)->assertOk();

            expect($response->viewData('selectedProvinceId'))->toBeNull()
                ->and($response->viewData('availableCities')->all())->toBe([])
                ->and($response->viewData('selectedCityId'))->toBeNull();
        }
    }
});

test('the edit forms list the province cities but select no city when the saved city is not one of them', function () {
    $w = regWorld();

    foreach ([['Jawa Timur', 'Surabaya'], ['Jawa Timur', 'Kota Denpasar'], ['Jawa Timur', null]] as $i => [$province, $city]) {
        $business = regBusiness($w, ['name' => "Half Venture {$i}", 'province' => $province, 'city' => $city]);
        $company = regCompany($w, ['name' => "Half Corp {$i}", 'province' => $province, 'city' => $city]);

        foreach ([route('businesses.edit', $business), route('intrapreneurs.edit', $company)] as $url) {
            $response = $this->actingAs($w['owner'])->get($url)->assertOk();

            expect($response->viewData('selectedProvinceId'))->toBe('35')
                ->and($response->viewData('availableCities')->pluck('id')->all())->toBe([3573, 3578])
                ->and($response->viewData('selectedCityId'))->toBeNull();
        }
    }
});

test('the edit forms prefer the old input over the saved province and city after a failed save', function () {
    $w = regWorld();
    $business = regBusiness($w, ['province' => 'JAWA TIMUR', 'city' => 'KOTA SURABAYA']);
    $company = regCompany($w, ['province' => 'Jawa Timur', 'city' => 'Kota Surabaya']);

    foreach ([route('businesses.edit', $business), route('intrapreneurs.edit', $company)] as $url) {
        $html = regRegionSelects($this->actingAs($w['owner'])->withSession(['_old_input' => ['province' => '35', 'city' => '3573']])->get($url)->getContent());

        expect(preg_match_all('/<option value="(\d+)" selected>/', $html, $selected))->toBe(2)
            ->and($selected[1])->toBe(['35', '3573']);
    }
});

test('the create forms select the old province after a failed save but offer no city to select', function () {
    $w = regWorld();

    foreach ([route('businesses.create'), route('intrapreneurs.create')] as $url) {
        $html = regRegionSelects($this->actingAs($w['owner'])->withSession(['_old_input' => ['province' => '35', 'city' => '3573']])->get($url)->getContent());

        expect(preg_match_all('/<option value="(\d+)" selected>/', $html, $selected))->toBe(1)
            ->and($selected[1])->toBe(['35'])
            ->and($html)->toContain('data-region-city-starts-disabled')
            ->and($html)->not->toContain('value="3573"')
            ->and(preg_match('/<select name="city".*?<\/select>/s', $html, $city))->toBe(1)
            ->and(substr_count($city[0], '<option'))->toBe(1);
    }
});

// --- Saved names: businesses keep the IndoRegion capitals ---

test('a business saved with region ids stores the IndoRegion names in capitals, on create and on update', function () {
    $w = regWorld();

    $this->actingAs($w['owner'])->post(route('businesses.store'), regBusinessPayload($w, ['name' => 'Capital Venture', 'province' => '74', 'city' => '7472']))->assertSessionHasNoErrors();
    $business = Business::where('name', 'Capital Venture')->firstOrFail();
    expect($business->getRawOriginal('province'))->toBe('SULAWESI TENGGARA')
        ->and($business->getRawOriginal('city'))->toBe('KOTA BAU-BAU');

    $this->actingAs($w['owner'])->put(route('businesses.update', $business), regBusinessPayload($w, ['name' => 'Capital Venture', 'province' => '35', 'city' => '3573']))
        ->assertRedirect(route('businesses.show', $business->fresh()));
    $this->assertDatabaseHas('businesses', ['id' => $business->id, 'province' => 'JAWA TIMUR', 'city' => 'KOTA MALANG']);
});

test('an admin business saved with region ids stores the same capitals for the student picked as owner', function () {
    $w = regWorld();

    $this->actingAs($w['admin'])->post(route('businesses.store'), regBusinessPayload($w, ['name' => 'Admin Venture', 'user_id' => $w['owner']->id, 'province' => '51', 'city' => '5171']))->assertSessionHasNoErrors();

    $this->assertDatabaseHas('businesses', ['name' => 'Admin Venture', 'user_id' => $w['owner']->id, 'province' => 'BALI', 'city' => 'KOTA DENPASAR']);
});

test('a business keeps region text, unknown ids and mismatched pairs as sent, and an empty region as null', function () {
    $w = regWorld();
    $business = regBusiness($w, ['province' => 'JAWA TIMUR', 'city' => 'KOTA SURABAYA']);

    $cases = [
        [['province' => 'Jawa Barat', 'city' => 'bandung'], ['province' => 'Jawa Barat', 'city' => 'bandung']],
        [['province' => '12', 'city' => '1234'], ['province' => '12', 'city' => '1234']],
        [['province' => '35', 'city' => '5171'], ['province' => 'JAWA TIMUR', 'city' => 'KOTA DENPASAR']],
        [['province' => '', 'city' => ''], ['province' => null, 'city' => null]],
    ];

    foreach ($cases as [$sent, $stored]) {
        $this->actingAs($w['owner'])->put(route('businesses.update', $business), regBusinessPayload($w, $sent))->assertSessionHasNoErrors();
        expect($business->fresh()->only(['province', 'city']))->toBe($stored);
    }
});

test('a business province or city of 256 characters fails validation on that field alone, 255 is stored', function () {
    $w = regWorld();
    $business = regBusiness($w, ['province' => 'JAWA TIMUR', 'city' => 'KOTA SURABAYA']);

    $this->actingAs($w['owner'])->put(route('businesses.update', $business), regBusinessPayload($w, ['province' => str_repeat('a', 256), 'city' => '3578']))
        ->assertSessionHasErrors('province')->assertSessionDoesntHaveErrors('city');
    $this->actingAs($w['owner'])->put(route('businesses.update', $business), regBusinessPayload($w, ['province' => '35', 'city' => str_repeat('a', 256)]))
        ->assertSessionHasErrors('city')->assertSessionDoesntHaveErrors('province');
    $this->actingAs($w['owner'])->put(route('businesses.update', $business), regBusinessPayload($w, ['province' => str_repeat('a', 255), 'city' => str_repeat('b', 255)]))
        ->assertSessionHasNoErrors();
    $this->assertDatabaseHas('businesses', ['id' => $business->id, 'province' => str_repeat('a', 255), 'city' => str_repeat('b', 255)]);
});

test('a business region sent as a list fails validation and stores nothing', function () {
    $w = regWorld();
    $business = regBusiness($w, ['province' => 'JAWA TIMUR', 'city' => 'KOTA SURABAYA']);

    $this->actingAs($w['owner'])->put(route('businesses.update', $business), regBusinessPayload($w, ['province' => ['35'], 'city' => ['3578']]))
        ->assertSessionHasErrors(['province', 'city']);

    $this->assertDatabaseHas('businesses', ['id' => $business->id, 'province' => 'JAWA TIMUR', 'city' => 'KOTA SURABAYA']);
});

// --- Saved names: work profiles title-case them ---

test('a work profile saved with region ids stores title-cased names, on create and on update', function () {
    $w = regWorld();

    $this->actingAs($w['owner'])->post(route('intrapreneurs.store'), regCompanyPayload($w, ['name' => 'Title Corp', 'province' => '74', 'city' => '7472']))->assertSessionHasNoErrors();
    $company = Company::where('name', 'Title Corp')->firstOrFail();
    expect($company->getRawOriginal('province'))->toBe('Sulawesi Tenggara')
        ->and($company->getRawOriginal('city'))->toBe('Kota Bau-Bau');

    $this->actingAs($w['owner'])->put(route('intrapreneurs.update', $company), regCompanyPayload($w, ['name' => 'Title Corp', 'province' => '35', 'city' => '3573']))
        ->assertRedirect(route('intrapreneurs.show', $company));
    $this->assertDatabaseHas('companies', ['id' => $company->id, 'province' => 'Jawa Timur', 'city' => 'Kota Malang']);
});

test('an admin work profile saved with region ids stores the same title-cased names for the student picked', function () {
    $w = regWorld();

    $this->actingAs($w['admin'])->post(route('intrapreneurs.store'), regCompanyPayload($w, ['name' => 'Admin Corp', 'user_id' => $w['owner']->id, 'province' => '51', 'city' => '5171']))->assertSessionHasNoErrors();

    $this->assertDatabaseHas('companies', ['name' => 'Admin Corp', 'user_id' => $w['owner']->id, 'province' => 'Bali', 'city' => 'Kota Denpasar']);
});

test('a work profile keeps region text untouched, unknown ids and mismatched pairs as sent, and an empty region as null', function () {
    $w = regWorld();
    $company = regCompany($w, ['province' => 'Jawa Timur', 'city' => 'Kota Surabaya']);

    $cases = [
        [['province' => 'JAWA BARAT', 'city' => 'bandung'], ['province' => 'JAWA BARAT', 'city' => 'bandung']],
        [['province' => '12', 'city' => '1234'], ['province' => '12', 'city' => '1234']],
        [['province' => '35', 'city' => '5171'], ['province' => 'Jawa Timur', 'city' => 'Kota Denpasar']],
        [['province' => '', 'city' => ''], ['province' => null, 'city' => null]],
    ];

    foreach ($cases as [$sent, $stored]) {
        $this->actingAs($w['owner'])->put(route('intrapreneurs.update', $company), regCompanyPayload($w, $sent))->assertSessionHasNoErrors();
        expect($company->fresh()->only(['province', 'city']))->toBe($stored);
    }
});

test('a saved region round-trips: the edit form selects what the save stored, for businesses and work profiles', function () {
    $w = regWorld();
    $business = regBusiness($w);
    $company = regCompany($w);

    $this->actingAs($w['owner'])->put(route('businesses.update', $business), regBusinessPayload($w, ['province' => '74', 'city' => '7472']))->assertSessionHasNoErrors();
    $this->actingAs($w['owner'])->put(route('intrapreneurs.update', $company), regCompanyPayload($w, ['province' => '74', 'city' => '7472']))->assertSessionHasNoErrors();

    foreach ([route('businesses.edit', $business), route('intrapreneurs.edit', $company)] as $url) {
        $response = $this->actingAs($w['owner'])->get($url);
        expect([$response->viewData('selectedProvinceId'), $response->viewData('selectedCityId')])->toBe(['74', '7472']);
    }
});

test('current behaviour: a work profile update accepts region lists and stores them as JSON text', function () {
    $w = regWorld();
    $company = regCompany($w, ['province' => 'Jawa Timur', 'city' => 'Kota Surabaya']);

    $this->actingAs($w['owner'])->put(route('intrapreneurs.update', $company), regCompanyPayload($w, ['province' => ['35'], 'city' => ['3578']]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('intrapreneurs.show', $company));

    expect($company->fresh()->getRawOriginal('province'))->toBe('["35"]')
        ->and($company->fresh()->getRawOriginal('city'))->toBe('["3578"]');
});

test('current behaviour: a new work profile sent region lists fails with a server error and stores nothing', function () {
    $w = regWorld();
    $payload = regCompanyPayload($w, ['name' => 'List Corp', 'province' => ['35'], 'city' => ['3578']]);

    $this->actingAs($w['owner'])->post(route('intrapreneurs.store'), $payload)->assertStatus(500);
    $this->assertDatabaseMissing('companies', ['name' => 'List Corp']);

    $this->withoutExceptionHandling();
    expect(fn () => $this->actingAs($w['owner'])->post(route('intrapreneurs.store'), $payload))
        ->toThrow(QueryException::class, 'Array to string conversion');
    $this->assertDatabaseMissing('companies', ['name' => 'List Corp']);
});
