<?php

use App\Models\Business;
use App\Models\Category;
use App\Models\Collab;
use App\Models\Company;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// --- Every query costs 20 to 30 ms on the live database: the busiest pages keep to a fixed number ---

function budgetVenture(string $name, string $province, string $city, bool $featured = true): Business
{
    return Business::factory()->for(User::factory()->create(['is_visible' => true]))->approved()->create([
        'name' => $name,
        'description' => 'Sells things.',
        'category_id' => jasaCategory()->id,
        'province' => $province,
        'city' => $city,
        'is_featured' => $featured,
    ]);
}

function queriesOf(string $path, ?User $as = null): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    ($as ? test()->actingAs($as) : test())->get($path)->assertOk();

    return count(DB::getQueryLog());
}

test('the home page runs nine queries however many sections have items', function () {
    foreach (range(1, 4) as $i) {
        budgetVenture("Venture {$i}", 'Jawa Timur', 'Kota Surabaya');
    }
    $entrepreneur = User::factory()->create(['is_featured' => true, 'current_status' => 'Entrepreneur', 'profile_photo_url' => 'https://example.test/e.jpg']);
    $intrapreneur = User::factory()->create(['is_featured' => true, 'current_status' => 'Intrapreneur', 'profile_photo_url' => 'https://example.test/i.jpg']);
    Company::factory()->for($intrapreneur)->approved()->create(['name' => 'Budget Corp', 'category_id' => Category::first()->id]);

    expect(queriesOf('/'))->toBe(9);
    $this->get('/')->assertSee($entrepreneur->name)->assertSee($intrapreneur->name)->assertSee('Budget Corp');
});

test('the directory runs seven queries, five for work profiles', function () {
    foreach (range(1, 8) as $i) {
        $venture = budgetVenture("Venture {$i}", 'Jawa Timur', 'Kota Surabaya', false);
        Company::create(['user_id' => $venture->user_id, 'name' => "Employer {$i}", 'category_id' => $venture->category_id, 'province' => 'Jawa Timur', 'city' => 'Kota Surabaya', 'is_visible' => true, 'approval_status' => 'approved']);
    }

    expect(queriesOf('/business'))->toBe(7)
        ->and(queriesOf('/business?view=intrapreneur'))->toBe(5);
});

test('the directory filters list a province or city once, whatever its case or trailing spaces', function () {
    budgetVenture('First', 'Jawa Timur', 'Kota Surabaya', false);
    budgetVenture('Second', 'JAWA TIMUR ', 'KOTA SURABAYA', false);
    budgetVenture('Third', 'Bali', 'Denpasar', false);

    $response = $this->get('/business');
    expect($response->viewData('availableProvinces')->values()->all())->toBe(['Bali', 'Jawa Timur'])
        ->and($response->viewData('directoryState')['availableCities']->all())->toBe(['Denpasar', 'Kota Surabaya']);

    $selected = $this->get('/business?province=jawa%20timur')->viewData('directoryState');
    expect($selected['availableCities']->all())->toBe(['Kota Surabaya']);
});

test('the inbox runs the same number of queries for three messages and connections as for twelve', function () {
    $inbox = function (int $n) {
        $me = User::factory()->create();
        foreach (range(1, $n) as $i) {
            $other = User::factory()->create(['whatsapp' => '0812'.$i]);
            budgetVenture("Inbox Venture {$i}-{$n}", 'Jawa Timur', 'Kota Surabaya', false)->update(['user_id' => $other->id]);
            Collab::create(['sender_id' => $other->id, 'recipient_id' => $me->id, 'status' => 'accepted']);
            Message::create(['sender_id' => $other->id, 'recipient_id' => $me->id, 'subject' => 'Hi', 'body' => 'Hi', 'type' => 'collab_invite']);
        }

        return queriesOf('/inbox', $me);
    };

    expect($inbox(12))->toBe($inbox(3));
});

test('a profile runs as many queries with three businesses as with one', function () {
    $owner = User::factory()->create(['is_visible' => true]);
    $add = fn (string $name) => Business::factory()->for($owner)->approved()->create(['name' => $name, 'category_id' => jasaCategory()->id]);

    $add('First');
    $one = queriesOf(route('users.show', $owner));
    $add('Second');
    $add('Third');

    expect(queriesOf(route('users.show', $owner)))->toBe($one);
});

test('the admin number cards come from one query on Manage Users and on each Manage Businesses tab', function () {
    withSqliteRegexp();
    $admin = User::factory()->admin()->create();
    User::factory()->count(3)->create(['current_status' => 'Entrepreneur', 'student_status' => 'alumni', 'is_featured' => true]);
    budgetVenture('Counted', 'Jawa Timur', 'Kota Surabaya');

    $statQueries = function (string $path) use ($admin): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->get($path)->assertOk();

        return collect(DB::getQueryLog())->filter(fn ($q) => preg_match('/^select (count\(\*\)|sum\(case)/i', $q['query']))->count();
    };

    // One for the cards and one for the pagination of the list.
    expect($statQueries('/admin/users'))->toBe(2)
        ->and($statQueries('/admin/business'))->toBe(2)
        ->and($statQueries('/admin/business?type=intrapreneur'))->toBe(2);
});

test('the admin number cards are zero, not empty, when there is nothing to count', function () {
    withSqliteRegexp();
    $admin = User::factory()->admin()->create();
    $response = $this->actingAs($admin)->get('/admin/users')->assertOk();

    expect(collect(['totalUsers', 'totalEntrepreneurs', 'totalIntrapreneurs', 'totalAlumni', 'featuredUserCount', 'featuredIntrapreneurCount', 'featuredEntrepreneurCount'])->map(fn ($key) => $response->viewData($key))->all())->each->toBe(0);

    $tab = $this->actingAs($admin)->get('/admin/business?type=intrapreneur')->assertOk();

    expect(collect(['totalBusinesses', 'approvedBusinesses', 'pendingBusinesses', 'rejectedBusinesses', 'featuredBusinessesCount'])->map(fn ($key) => $tab->viewData($key))->all())->each->toBe(0);
});
