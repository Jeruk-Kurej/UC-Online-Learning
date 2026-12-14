<?php

use App\Models\Business;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// --- Every feature test runs on Laravel's TestCase with a fresh in-memory database ---

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// --- Shared setup ---

/**
 * The admin user list sorts enrollment years with MySQL's REGEXP; SQLite only has it once a function is registered.
 */
function withSqliteRegexp(): void
{
    if (DB::connection()->getDriverName() === 'sqlite') {
        DB::connection()->getPdo()->sqliteCreateFunction('REGEXP', fn ($pattern, $value) => (int) preg_match('/'.$pattern.'/', (string) $value), 2);
    }
}

/**
 * The IndoRegion migrations index `id` instead of making it a primary key, which SQLite refuses as a foreign-key target,
 * so the region tables are recreated with primary keys and Jawa Timur with Surabaya and Malang.
 */
function withRegionTables(): void
{
    foreach (['villages', 'districts', 'regencies', 'provinces'] as $table) {
        Schema::dropIfExists($table);
    }
    Schema::create('provinces', fn ($t) => [$t->char('id', 2)->primary(), $t->string('name')]);
    Schema::create('regencies', fn ($t) => [$t->char('id', 4)->primary(), $t->char('province_id', 2), $t->string('name')]);

    DB::table('provinces')->insert(['id' => '35', 'name' => 'JAWA TIMUR']);
    DB::table('regencies')->insert([
        ['id' => '3578', 'province_id' => '35', 'name' => 'KOTA SURABAYA'],
        ['id' => '3573', 'province_id' => '35', 'name' => 'KOTA MALANG'],
    ]);
}

function jasaCategory(): Category
{
    return Category::firstOrCreate(['slug' => 'jasa'], ['name' => 'Jasa']);
}

/**
 * The form fields a collab request needs: one of the sender's own businesses.
 */
function collabPayload(User $sender, array $extra = []): array
{
    $business = $sender->businesses()->visible()->first()
        ?? Business::factory()->for($sender)->approved()->create();

    return ['business_id' => $business->id] + $extra;
}
