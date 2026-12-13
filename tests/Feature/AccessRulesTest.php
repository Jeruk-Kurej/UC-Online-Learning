<?php

use App\Http\Middleware\IsAdmin;
use App\Models\Business;
use App\Models\Collab;
use App\Models\Company;
use App\Models\Message;
use App\Models\Page;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

// --- World ---

function accWorld(): array
{
    $owner = User::factory()->create(['name' => 'Acc Owner']);
    $coOwner = User::factory()->create(['name' => 'Acc Partner']);
    $stranger = User::factory()->create(['name' => 'Acc Stranger']);
    $admin = User::factory()->admin()->create(['name' => 'Acc Admin']);

    $business = Business::factory()->for($owner)->approved()->create([
        'name' => 'Acc Venture',
        'description' => 'A venture for the access tests.',
        'category_id' => jasaCategory()->id,
        'offering_type' => 'both',
    ]);
    $business->members()->attach($coOwner->id);

    $company = Company::factory()->for($owner)->approved()->create([
        'name' => 'Acc Employer',
        'category_id' => jasaCategory()->id,
        'position' => 'Lead',
        'job_description' => 'Leads the sales team.',
        'achievement' => '- First award',
    ]);

    return compact('owner', 'coOwner', 'stranger', 'admin', 'business', 'company');
}

function accBusinessPayload(array $overrides = []): array
{
    return $overrides + [
        'name' => 'Acc Venture Renamed',
        'description' => 'A venture for the access tests.',
        'category_id' => jasaCategory()->id,
        'business_mode' => 'both',
    ];
}

function accCompanyPayload(array $overrides = []): array
{
    return $overrides + [
        'name' => 'Acc Employer',
        'category_id' => jasaCategory()->id,
        'position' => 'Head of Sales',
        'job_description' => 'Leads the sales team.',
    ];
}

// --- Business: policy and canBeManagedBy ---

test('BusinessPolicy lets anyone create, owner co-owner and admin update, and only owner and admin delete', function () {
    $w = accWorld();

    $abilities = [];
    foreach (['owner', 'coOwner', 'admin', 'stranger'] as $actor) {
        $gate = Gate::forUser($w[$actor]);
        $abilities[$actor] = [
            $gate->allows('create', Business::class),
            $gate->allows('update', $w['business']),
            $gate->allows('delete', $w['business']),
        ];
    }

    expect($abilities)->toBe([
        'owner' => [true, true, true],
        'coOwner' => [true, true, false],
        'admin' => [true, true, true],
        'stranger' => [true, false, false],
    ]);
});

test('Business::canBeManagedBy is true for owner, co-owner and admin, and false for a stranger or a co-owner of another business', function () {
    $w = accWorld();
    $other = Business::factory()->for($w['stranger'])->approved()->create(['name' => 'Acc Other Venture']);
    $other->members()->attach($w['owner']->id);

    expect($w['business']->canBeManagedBy($w['owner']))->toBeTrue()
        ->and($w['business']->canBeManagedBy($w['coOwner']))->toBeTrue()
        ->and($w['business']->canBeManagedBy($w['admin']))->toBeTrue()
        ->and($w['business']->canBeManagedBy($w['stranger']))->toBeFalse()
        ->and($other->canBeManagedBy($w['coOwner']))->toBeFalse()
        ->and($other->canBeManagedBy($w['owner']))->toBeTrue();
});

// --- Business: routes ---

test('a co-owner opens the edit form and saves the business, which stays with its owner', function () {
    $w = accWorld();

    $this->actingAs($w['coOwner'])->get(route('businesses.edit', $w['business']))->assertOk()->assertViewIs('businesses.form');

    $this->actingAs($w['coOwner'])->put(route('businesses.update', $w['business']), accBusinessPayload())
        ->assertRedirect(route('businesses.show', $w['business']->fresh()))
        ->assertSessionHas('success', 'Business updated successfully!');

    $this->assertDatabaseHas('businesses', ['id' => $w['business']->id, 'name' => 'Acc Venture Renamed', 'user_id' => $w['owner']->id]);
    expect($w['business']->members()->pluck('users.id')->all())->toBe([$w['coOwner']->id]);
});

test('a refused business edit, update or delete answers 403 with the policy message, before validation', function () {
    $w = accWorld();

    $this->actingAs($w['stranger'])->getJson(route('businesses.edit', $w['business']))
        ->assertForbidden()->assertJson(['message' => 'This action is unauthorized.']);
    $this->actingAs($w['stranger'])->putJson(route('businesses.update', $w['business']), [])
        ->assertForbidden()->assertJson(['message' => 'This action is unauthorized.']);
    $this->actingAs($w['stranger'])->deleteJson(route('businesses.destroy', $w['business']))
        ->assertForbidden()->assertJson(['message' => 'This action is unauthorized.']);
    $this->actingAs($w['coOwner'])->deleteJson(route('businesses.destroy', $w['business']))
        ->assertForbidden()->assertJson(['message' => 'This action is unauthorized.']);
    $this->actingAs($w['stranger'])->put(route('businesses.update', $w['business']), [])->assertForbidden();

    $this->assertDatabaseHas('businesses', ['id' => $w['business']->id, 'name' => 'Acc Venture']);
});

test('guests are sent to the home page from business edit, update and delete; JSON guests get 401', function () {
    $w = accWorld();

    $this->get(route('businesses.edit', $w['business']))->assertRedirect('/');
    $this->put(route('businesses.update', $w['business']), accBusinessPayload())->assertRedirect('/');
    $this->delete(route('businesses.destroy', $w['business']))->assertRedirect('/');
    $this->get(route('businesses.create'))->assertRedirect('/');
    $this->deleteJson(route('businesses.destroy', $w['business']))->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);

    $this->assertDatabaseHas('businesses', ['id' => $w['business']->id, 'name' => 'Acc Venture']);
});

test('an unknown business slug answers 404 on edit, update and delete, even for an admin', function () {
    $w = accWorld();

    $this->actingAs($w['admin'])->get('/business/no-such-venture/edit')->assertNotFound();
    $this->actingAs($w['admin'])->put('/business/no-such-venture', accBusinessPayload())->assertNotFound();
    $this->actingAs($w['stranger'])->delete('/business/no-such-venture')->assertNotFound();
});

test('a stranger is refused the offering pages with the message "Unauthorized action."; a co-owner opens them', function () {
    $w = accWorld();

    $this->actingAs($w['stranger'])->getJson(route('businesses.products.create', $w['business']))
        ->assertForbidden()->assertJson(['message' => 'Unauthorized action.']);
    $this->actingAs($w['stranger'])->postJson(route('businesses.services.store', $w['business']), [])
        ->assertForbidden()->assertJson(['message' => 'Unauthorized action.']);

    $this->actingAs($w['coOwner'])->get(route('businesses.products.create', $w['business']))->assertOk();
    $this->actingAs($w['coOwner'])->get(route('businesses.services.create', $w['business']))->assertOk();
});

test('a stranger is refused editing, saving or removing an existing offering with "Unauthorized action.", and an unknown offering answers 404 before that', function () {
    $w = accWorld();
    $product = Product::create(['business_id' => $w['business']->id, 'type' => 'product', 'name' => 'Acc Coffee', 'description' => 'Coffee with milk']);

    $this->actingAs($w['stranger'])->getJson(route('businesses.products.edit', [$w['business'], $product]))
        ->assertForbidden()->assertJson(['message' => 'Unauthorized action.']);
    $this->actingAs($w['stranger'])->putJson(route('businesses.products.update', [$w['business'], $product]), [])
        ->assertForbidden()->assertJson(['message' => 'Unauthorized action.']);
    $this->actingAs($w['stranger'])->deleteJson(route('businesses.products.destroy', [$w['business'], $product]))
        ->assertForbidden()->assertJson(['message' => 'Unauthorized action.']);
    $this->actingAs($w['stranger'])->getJson(route('businesses.products.edit', [$w['business'], 999999]))->assertNotFound();
    $this->actingAs($w['stranger'])->deleteJson(route('businesses.services.destroy', [$w['business'], 999999]))->assertNotFound();

    $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Acc Coffee']);
});

// --- Work profiles (Company) ---

test('a refused work profile edit, update or delete answers 403 with an empty message, the update before validation', function () {
    $w = accWorld();

    $this->actingAs($w['stranger'])->getJson(route('intrapreneurs.edit', $w['company']))
        ->assertForbidden()->assertJson(['message' => '']);
    $this->actingAs($w['stranger'])->putJson(route('intrapreneurs.update', $w['company']), [])
        ->assertForbidden()->assertJson(['message' => '']);
    $this->actingAs($w['stranger'])->deleteJson(route('intrapreneurs.destroy', $w['company']))
        ->assertForbidden()->assertJson(['message' => '']);
    $this->actingAs($w['stranger'])->put(route('intrapreneurs.update', $w['company']), [])->assertForbidden();
    $this->actingAs($w['stranger'])->delete(route('intrapreneurs.destroy', $w['company']))->assertForbidden();

    $this->assertDatabaseHas('companies', ['id' => $w['company']->id, 'position' => 'Lead']);
});

test('the owner sending an empty work profile update gets validation errors, not a refusal', function () {
    $w = accWorld();

    $this->actingAs($w['owner'])->from(route('intrapreneurs.edit', $w['company']))->put(route('intrapreneurs.update', $w['company']), [])
        ->assertRedirect(route('intrapreneurs.edit', $w['company']))
        ->assertSessionHasErrors(['name', 'category_id', 'position', 'job_description']);
});

test('anyone signed in may register a work profile: CompanyRequest only guards an existing one', function () {
    $w = accWorld();

    $this->actingAs($w['stranger'])->postJson(route('intrapreneurs.store'), [])
        ->assertUnprocessable()->assertJsonValidationErrors(['name', 'category_id', 'position', 'job_description'])
        ->assertJsonMissingValidationErrors(['user_id']);
    $this->actingAs($w['admin'])->postJson(route('intrapreneurs.store'), [])
        ->assertUnprocessable()->assertJsonValidationErrors(['user_id', 'name', 'category_id', 'position', 'job_description']);
});

test('a stranger is refused the achievement form, save and delete with the message "Unauthorized."', function () {
    $w = accWorld();

    $this->actingAs($w['stranger'])->getJson(route('intrapreneurs.create_achievement', $w['company']))
        ->assertForbidden()->assertJson(['message' => 'Unauthorized.']);
    $this->actingAs($w['stranger'])->postJson(route('intrapreneurs.add_achievement', $w['company']), ['achievement' => 'Stranger award'])
        ->assertForbidden()->assertJson(['message' => 'Unauthorized.']);
    $this->actingAs($w['stranger'])->deleteJson(route('intrapreneurs.delete_achievement', $w['company']), ['index' => 0])
        ->assertForbidden()->assertJson(['message' => 'Unauthorized.']);

    $this->assertDatabaseHas('companies', ['id' => $w['company']->id, 'achievement' => '- First award']);
});

test('an admin edits and updates any work profile and adds an achievement through a form post', function () {
    $w = accWorld();

    $this->actingAs($w['admin'])->get(route('intrapreneurs.edit', $w['company']))->assertOk()
        ->assertViewIs('work-profiles.form')
        ->assertViewHas('company', fn ($company) => $company->is($w['company']))
        ->assertSee('action="'.route('intrapreneurs.update', $w['company']).'"', false)
        ->assertSee('name="_method" value="PUT"', false)
        ->assertSee('Delete work profile');
    $this->actingAs($w['admin'])->put(route('intrapreneurs.update', $w['company']), accCompanyPayload())
        ->assertRedirect(route('intrapreneurs.show', $w['company']))
        ->assertSessionHas('success', 'Work profile updated successfully!');
    $this->assertDatabaseHas('companies', ['id' => $w['company']->id, 'position' => 'Head of Sales', 'user_id' => $w['owner']->id]);

    $this->actingAs($w['admin'])->post(route('intrapreneurs.add_achievement', $w['company']), ['achievement' => 'Second award'])
        ->assertRedirect(route('intrapreneurs.show', $w['company']))
        ->assertSessionHas('success', 'Achievement added successfully!');
    expect($w['company']->fresh()->getRawOriginal('achievement'))->toBe("- First award\n- Second award");
});

test('guests are sent home from work profile delete and the achievement actions; JSON guests get 401', function () {
    $w = accWorld();

    $this->delete(route('intrapreneurs.destroy', $w['company']))->assertRedirect('/');
    $this->get(route('intrapreneurs.create'))->assertRedirect('/');
    $this->post(route('intrapreneurs.store'), accCompanyPayload())->assertRedirect('/');
    $this->post(route('intrapreneurs.add_achievement', $w['company']), ['achievement' => 'Guest award'])->assertRedirect('/');
    $this->delete(route('intrapreneurs.delete_achievement', $w['company']), ['index' => 0])->assertRedirect('/');
    $this->postJson(route('intrapreneurs.add_achievement', $w['company']), ['achievement' => 'Guest award'])
        ->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    $this->putJson(route('intrapreneurs.update', $w['company']), accCompanyPayload())
        ->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);

    $this->assertDatabaseHas('companies', ['id' => $w['company']->id, 'achievement' => '- First award']);
});

test('an unknown work profile slug answers 404 on the manage routes', function () {
    $w = accWorld();

    $this->actingAs($w['admin'])->get('/intrapreneurs/no-such-employer/edit')->assertNotFound();
    $this->actingAs($w['admin'])->delete('/intrapreneurs/no-such-employer')->assertNotFound();
    $this->actingAs($w['owner'])->postJson('/intrapreneurs/no-such-employer/achievements', ['achievement' => 'x'])->assertNotFound();
});

// --- Collab requests ---

test('guests are sent home from every collab action; JSON guests get 401', function () {
    $w = accWorld();
    $collab = Collab::create(['sender_id' => $w['owner']->id, 'recipient_id' => $w['stranger']->id, 'status' => 'pending']);

    $this->post(route('collabs.store', $w['stranger']))->assertRedirect('/');
    $this->post(route('collabs.accept', $collab))->assertRedirect('/');
    $this->post(route('collabs.reject', $collab))->assertRedirect('/');
    $this->postJson(route('collabs.accept', $collab))->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);

    expect($collab->fresh()->status)->toBe('pending');
});

test('only the recipient answers a request: the sender, a stranger and an admin get 403 and nothing changes', function () {
    $w = accWorld();
    $collab = Collab::create(['sender_id' => $w['owner']->id, 'recipient_id' => $w['coOwner']->id, 'status' => 'pending']);

    foreach (['owner', 'stranger', 'admin'] as $actor) {
        $this->actingAs($w[$actor])->post(route('collabs.accept', $collab))->assertForbidden();
        $this->actingAs($w[$actor])->post(route('collabs.reject', $collab))->assertForbidden();
    }
    $this->actingAs($w['stranger'])->postJson(route('collabs.accept', $collab))->assertForbidden()->assertJson(['message' => '']);

    expect($collab->fresh()->status)->toBe('pending')->and(Message::count())->toBe(0);
});

test('an unknown collab answers 404 to accept and reject', function () {
    $w = accWorld();

    $this->actingAs($w['owner'])->post('/collabs/999999/accept')->assertNotFound();
    $this->actingAs($w['owner'])->post('/collabs/999999/reject')->assertNotFound();
});

test('a refused collab request answers 403 with an empty message and sends nothing', function () {
    $w = accWorld();
    $w['stranger']->update(['is_visible' => false]);

    $this->actingAs($w['owner'])->postJson(route('collabs.store', $w['stranger']))->assertForbidden()->assertJson(['message' => '']);
    $this->actingAs($w['owner'])->postJson(route('collabs.store', $w['admin']))->assertForbidden()->assertJson(['message' => '']);

    expect(Collab::count())->toBe(0)->and(Message::count())->toBe(0);
});

test('current behaviour: accepting does not check again that the sender is still visible', function () {
    $w = accWorld();
    $collab = Collab::create(['sender_id' => $w['owner']->id, 'recipient_id' => $w['stranger']->id, 'status' => 'pending']);
    $w['owner']->update(['is_visible' => false]);

    $this->actingAs($w['stranger'])->post(route('collabs.accept', $collab))
        ->assertSessionHas('success', 'You are now connected with Acc Owner!');

    expect($collab->fresh()->status)->toBe('accepted');
});

test('a declined sender can resend after the waiting period, and each resend adds another inbox message', function () {
    $w = accWorld();

    foreach (range(1, 3) as $round) {
        $this->actingAs($w['owner'])->post(route('collabs.store', $w['stranger']), collabPayload($w['owner']))->assertSessionHas('success', 'Collab request sent successfully!');
        Collab::query()->update(['status' => 'rejected', 'reject_count' => $round, 'rejected_at' => now()->subDays(8)]);
    }

    expect(Collab::count())->toBe(1)
        ->and(Message::where('recipient_id', $w['stranger']->id)->where('type', 'collab_invite')->count())->toBe(3);
});

// --- Inbox ---

test('guests are sent home from the inbox; JSON guests get 401', function () {
    $w = accWorld();
    $message = Message::create(['sender_id' => $w['owner']->id, 'recipient_id' => $w['stranger']->id, 'subject' => 'Hi', 'body' => 'Hello', 'type' => 'collab_invite']);

    $this->get(route('inbox.index'))->assertRedirect('/');
    $this->get(route('inbox.show', $message))->assertRedirect('/');
    $this->getJson(route('inbox.show', $message))->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
});

test('the recipient opening a message marks it read once', function () {
    $w = accWorld();
    $message = Message::create(['sender_id' => $w['owner']->id, 'recipient_id' => $w['coOwner']->id, 'subject' => 'Hi', 'body' => 'Hello', 'type' => 'collab_accepted']);

    $this->travelTo('2026-12-01 10:00:00');
    $this->actingAs($w['coOwner'])->get(route('inbox.show', $message))->assertOk()->assertViewIs('inbox.show')->assertViewHas('collab', null);

    $this->travelTo('2026-12-02 10:00:00');
    $this->actingAs($w['coOwner'])->get(route('inbox.show', $message))->assertOk();

    expect($message->fresh()->read_at->toDateTimeString())->toBe('2026-12-01 10:00:00');
});

test('an invite opens with the collab its sender sent to the reader', function () {
    $w = accWorld();
    $collab = Collab::create(['sender_id' => $w['owner']->id, 'recipient_id' => $w['stranger']->id, 'status' => 'pending']);
    $message = Message::create(['sender_id' => $w['owner']->id, 'recipient_id' => $w['stranger']->id, 'subject' => 'Hi', 'body' => 'Hello', 'type' => 'collab_invite']);

    $this->actingAs($w['stranger'])->get(route('inbox.show', $message))
        ->assertOk()
        ->assertViewHas('collab', fn ($found) => $found->is($collab))
        ->assertViewHas('senderBusiness', fn ($found) => $found->is($w['business']));
});

test('an admin gets 403 "Admin accounts have no inbox." on the inbox and on a message sent to them', function () {
    $w = accWorld();
    $message = Message::create(['sender_id' => $w['owner']->id, 'recipient_id' => $w['admin']->id, 'subject' => 'Hi', 'body' => 'Hello', 'type' => 'collab_invite']);

    $this->actingAs($w['admin'])->getJson(route('inbox.index'))->assertForbidden()->assertJson(['message' => 'Admin accounts have no inbox.']);
    $this->actingAs($w['admin'])->getJson(route('inbox.show', $message))->assertForbidden()->assertJson(['message' => 'Admin accounts have no inbox.']);

    expect($message->fresh()->read_at)->toBeNull();
});

test('an unknown message answers 404', function () {
    $w = accWorld();

    $this->actingAs($w['owner'])->get('/inbox/999999')->assertNotFound();
});

test('a message sent to someone else answers 403 with an empty message to its sender and a stranger, and stays unread', function () {
    $w = accWorld();
    $message = Message::create(['sender_id' => $w['owner']->id, 'recipient_id' => $w['coOwner']->id, 'subject' => 'Hi', 'body' => 'Hello', 'type' => 'collab_invite']);

    $this->actingAs($w['stranger'])->getJson(route('inbox.show', $message))->assertForbidden()->assertJson(['message' => '']);
    $this->actingAs($w['owner'])->getJson(route('inbox.show', $message))->assertForbidden()->assertJson(['message' => '']);
    $this->actingAs($w['stranger'])->get(route('inbox.show', $message))->assertForbidden();

    expect($message->fresh()->read_at)->toBeNull();
});

// --- Admin routes ---

test('a student gets 403 "Only admins can open this page." on every admin route, and nothing changes', function () {
    $w = accWorld();
    $w['business']->update(['is_featured' => true]);
    $student = User::factory()->create(['name' => 'Acc Student', 'is_featured' => false]);
    Page::create(['slug' => 'about', 'title' => 'About', 'content_json' => null]);

    $requests = [
        ['get', route('users.index')],
        ['get', route('users.create')],
        ['post', route('users.store')],
        ['get', route('users.edit', $student)],
        ['put', route('users.update', $student)],
        ['post', route('users.import')],
        ['get', route('users.stats')],
        ['post', route('users.toggle-featured', $student)],
        ['post', route('users.toggle-status', $student)],
        ['post', route('businesses.import')],
        ['post', route('businesses.toggle-featured', $w['business'])],
        ['get', route('businesses.admin')],
        ['post', route('businesses.update-status', $w['business'])],
        ['post', route('intrapreneurs.update-status', $w['company'])],
        ['get', route('uc-testimonies.admin')],
        ['post', route('uc-testimonies.toggle-featured', $student)],
        ['get', route('pages.edit', 'about')],
        ['put', route('pages.update', 'about')],
        ['get', route('import.check')],
        ['get', route('import.progress', 'some-id')],
        ['post', route('import.clear')],
    ];

    foreach ($requests as [$method, $uri]) {
        $this->actingAs($w['owner'])->json($method, $uri, ['status' => 'rejected'])
            ->assertForbidden()->assertJson(['message' => 'Only admins can open this page.']);
        $this->actingAs($w['owner'])->call($method, $uri)->assertForbidden();
    }

    $this->assertDatabaseHas('users', ['id' => $student->id, 'is_featured' => false, 'is_visible' => true]);
    $this->assertDatabaseHas('businesses', ['id' => $w['business']->id, 'is_featured' => true, 'approval_status' => 'approved']);
    $this->assertDatabaseHas('companies', ['id' => $w['company']->id, 'approval_status' => 'approved']);
});

test('guests on admin routes are sent to the home page by auth before the admin check; JSON guests get 401', function () {
    $w = accWorld();

    $this->get(route('users.index'))->assertRedirect('/')->assertSessionMissing('error');
    $this->get(route('businesses.admin'))->assertRedirect('/');
    $this->get(route('import.check'))->assertRedirect('/');
    $this->post(route('businesses.toggle-featured', $w['business']))->assertRedirect('/');
    $this->postJson(route('users.toggle-status', $w['owner']))->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
});

test('IsAdmin on its own sends a guest to the login page with a session-ended message, and passes an admin through', function () {
    $w = accWorld();
    $middleware = new IsAdmin;
    $next = fn () => response('passed');

    $response = $middleware->handle(Request::create('/admin/users'), $next);

    expect($response)->toBeInstanceOf(RedirectResponse::class)
        ->and($response->getTargetUrl())->toBe(route('login'))
        ->and(session('error'))->toBe('Your session has ended. Please log in again.');

    $this->actingAs($w['admin']);
    expect($middleware->handle(Request::create('/admin/users'), $next)->getContent())->toBe('passed');
});

test('email verification is not enforced: an unverified student opens the inbox and an unverified admin the admin pages', function () {
    $student = User::factory()->unverified()->create();
    $admin = User::factory()->admin()->unverified()->create();

    $this->actingAs($student)->get(route('inbox.index'))->assertOk();
    $this->actingAs($admin)->get(route('uc-testimonies.admin'))->assertOk();
});
