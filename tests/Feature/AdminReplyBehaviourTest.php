<?php

use App\Models\Business;
use App\Models\User;

// --- Business featured toggle: JSON for the list's fetch calls, a redirect otherwise ---

test('the business featured toggle answers json to a request that only says it is ajax', function () {
    $admin = User::factory()->admin()->create();
    $business = Business::factory()->approved()->create(['name' => 'Kopi Senja']);

    $this->actingAs($admin)
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->post(route('businesses.toggle-featured', $business))
        ->assertStatus(200)
        ->assertExactJson(['success' => true, 'message' => '"Kopi Senja" is now featured.', 'is_featured' => true]);

    expect($business->fresh()->is_featured)->toBeTrue();
});

test('the business featured toggle without javascript goes back with a success message each way', function () {
    $admin = User::factory()->admin()->create();
    $business = Business::factory()->approved()->create(['name' => 'Kopi Senja']);

    $this->actingAs($admin)->from('/admin/business?status=approved')
        ->post(route('businesses.toggle-featured', $business))
        ->assertStatus(302)
        ->assertRedirect('/admin/business?status=approved')
        ->assertSessionHas('success', '"Kopi Senja" is now featured.')
        ->assertSessionHasNoErrors();
    expect($business->fresh()->is_featured)->toBeTrue();

    $this->actingAs($admin)->from('/admin/business')
        ->post(route('businesses.toggle-featured', $business))
        ->assertRedirect('/admin/business')
        ->assertSessionHas('success', '"Kopi Senja" removed from featured.')
        ->assertSessionHasNoErrors();
    expect($business->fresh()->is_featured)->toBeFalse();
});

test('the business featured toggle refuses every status but approved with 422 json and no featured key', function (string $status) {
    $admin = User::factory()->admin()->create();
    $business = Business::factory()->create(['name' => 'Kopi Senja', 'approval_status' => $status]);

    $this->actingAs($admin)
        ->postJson(route('businesses.toggle-featured', $business))
        ->assertStatus(422)
        ->assertExactJson(['success' => false, 'message' => 'Only approved businesses can be featured.']);
})->with(['pending', 'rejected', 'need_revision']);

test('the business featured toggle without javascript refuses an unapproved business through the approval error bag', function () {
    $admin = User::factory()->admin()->create();
    $business = Business::factory()->create(['name' => 'Kopi Senja', 'approval_status' => 'pending']);

    $this->actingAs($admin)->from('/admin/business?status=pending')
        ->post(route('businesses.toggle-featured', $business))
        ->assertStatus(302)
        ->assertRedirect('/admin/business?status=pending')
        ->assertSessionHasErrors(['approval' => 'Only approved businesses can be featured.'])
        ->assertSessionMissing('success');
});

test('the business featured toggle writes success and message before is_featured in the raw json body', function () {
    $admin = User::factory()->admin()->create();
    $business = Business::factory()->approved()->create(['name' => 'Kopi Senja']);
    $pending = Business::factory()->create(['name' => 'Kopi Pagi', 'approval_status' => 'pending']);

    expect($this->actingAs($admin)->postJson(route('businesses.toggle-featured', $business))->getContent())
        ->toBe('{"success":true,"message":"\"Kopi Senja\" is now featured.","is_featured":true}')
        ->and($this->actingAs($admin)->postJson(route('businesses.toggle-featured', $pending))->getContent())
        ->toBe('{"success":false,"message":"Only approved businesses can be featured."}');
});

test('the business featured toggle without javascript puts a refusal only in the approval error bag and flashes no old input', function () {
    $admin = User::factory()->admin()->create();
    $business = Business::factory()->approved()->create(['name' => 'Kopi Senja']);
    $pending = Business::factory()->create(['name' => 'Kopi Pagi', 'approval_status' => 'pending']);

    $this->actingAs($admin)->from('/admin/business')
        ->post(route('businesses.toggle-featured', $pending))
        ->assertSessionHasErrors(['approval' => 'Only approved businesses can be featured.'])
        ->assertSessionMissing('error')
        ->assertSessionMissing('_old_input');

    $this->actingAs($admin)->from('/admin/business')
        ->post(route('businesses.toggle-featured', $business))
        ->assertSessionHas('success')
        ->assertSessionMissing('error')
        ->assertSessionMissing('_old_input');
});

test('the business featured toggle only checks approval, so a hidden approved business or one of a hidden owner can be featured', function () {
    $admin = User::factory()->admin()->create();
    $hiddenBusiness = Business::factory()->approved()->create(['name' => 'Hidden Venture', 'is_visible' => false]);
    $hiddenOwner = User::factory()->create(['is_visible' => false]);
    $ownerHidden = Business::factory()->for($hiddenOwner)->approved()->create(['name' => 'Owner Hidden']);

    $this->actingAs($admin)->postJson(route('businesses.toggle-featured', $hiddenBusiness))
        ->assertOk()->assertExactJson(['success' => true, 'message' => '"Hidden Venture" is now featured.', 'is_featured' => true]);
    $this->actingAs($admin)->postJson(route('businesses.toggle-featured', $ownerHidden))
        ->assertOk()->assertExactJson(['success' => true, 'message' => '"Owner Hidden" is now featured.', 'is_featured' => true]);

    $this->assertDatabaseHas('businesses', ['id' => $hiddenBusiness->id, 'is_featured' => true, 'is_visible' => false]);
    $this->assertDatabaseHas('businesses', ['id' => $ownerHidden->id, 'is_featured' => true]);
});

// --- User featured toggle ---

test('the user featured toggle answers the exact json each way, also to a request that only says it is ajax', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create(['name' => 'Student Person', 'is_visible' => true]);

    $this->actingAs($admin)
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->post(route('users.toggle-featured', $student))
        ->assertStatus(200)
        ->assertExactJson(['success' => true, 'is_featured' => true, 'message' => "User 'Student Person' has been added to featured list."]);

    $this->actingAs($admin)->postJson(route('users.toggle-featured', $student))
        ->assertStatus(200)
        ->assertExactJson(['success' => true, 'is_featured' => false, 'message' => "User 'Student Person' has been removed from featured list."]);
});

test('the user featured toggle without javascript goes back with a success message', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create(['name' => 'Student Person', 'is_visible' => true]);

    $this->actingAs($admin)->from('/admin/users?search=Student')
        ->post(route('users.toggle-featured', $student))
        ->assertStatus(302)
        ->assertRedirect('/admin/users?search=Student')
        ->assertSessionHas('success', "User 'Student Person' has been added to featured list.")
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('users', ['id' => $student->id, 'is_featured' => true]);
});

test('the user featured toggle refuses a hidden user with exact 422 json', function () {
    $admin = User::factory()->admin()->create();
    $hidden = User::factory()->create(['name' => 'Hidden Person', 'is_visible' => false]);

    $this->actingAs($admin)
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->post(route('users.toggle-featured', $hidden))
        ->assertStatus(422)
        ->assertExactJson(['success' => false, 'message' => 'Cannot feature an inactive user. Please activate the user first.']);

    $this->assertDatabaseHas('users', ['id' => $hidden->id, 'is_featured' => false]);
});

test('the user featured toggle without javascript refuses a hidden user through the error flash, not the error bag', function () {
    $admin = User::factory()->admin()->create();
    $hidden = User::factory()->create(['name' => 'Hidden Person', 'is_visible' => false]);

    $this->actingAs($admin)->from('/admin/users')
        ->post(route('users.toggle-featured', $hidden))
        ->assertStatus(302)
        ->assertRedirect('/admin/users')
        ->assertSessionHas('error', 'Cannot feature an inactive user. Please activate the user first.')
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('success');

    $this->assertDatabaseHas('users', ['id' => $hidden->id, 'is_featured' => false]);
});

test('the user featured toggle still lets an admin un-feature a hidden user who is featured', function () {
    $admin = User::factory()->admin()->create();
    $hidden = User::factory()->create(['name' => 'Hidden Person', 'is_visible' => false, 'is_featured' => true]);

    $this->actingAs($admin)->postJson(route('users.toggle-featured', $hidden))
        ->assertOk()
        ->assertExactJson(['success' => true, 'is_featured' => false, 'message' => "User 'Hidden Person' has been removed from featured list."]);

    $this->assertDatabaseHas('users', ['id' => $hidden->id, 'is_featured' => false, 'is_visible' => false]);
});

// --- User visibility toggle ---

test('the user visibility toggle answers the exact json each way, also to a request that only says it is ajax', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create(['name' => 'Student Person', 'is_visible' => true, 'is_featured' => true]);

    $this->actingAs($admin)
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->post(route('users.toggle-status', $student))
        ->assertStatus(200)
        ->assertExactJson(['success' => true, 'is_visible' => false, 'is_featured' => false, 'message' => "User 'Student Person' has been deactivated successfully."]);

    $this->actingAs($admin)->postJson(route('users.toggle-status', $student))
        ->assertStatus(200)
        ->assertExactJson(['success' => true, 'is_visible' => true, 'is_featured' => false, 'message' => "User 'Student Person' has been activated successfully."]);
});

test('the user visibility toggle without javascript goes back with a success message when it hides someone', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create(['name' => 'Student Person', 'is_visible' => true, 'is_featured' => true]);

    $this->actingAs($admin)->from('/admin/users?page=2')
        ->post(route('users.toggle-status', $student))
        ->assertStatus(302)
        ->assertRedirect('/admin/users?page=2')
        ->assertSessionHas('success', "User 'Student Person' has been deactivated successfully.")
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('users', ['id' => $student->id, 'is_visible' => false, 'is_featured' => false]);
});

test('hiding a user keeps their own businesses visible in the table and leaves their featured flag alone', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create(['is_visible' => true]);
    $business = Business::factory()->for($student)->approved()->featured()->create(['name' => 'Kopi Senja']);

    $this->actingAs($admin)->postJson(route('users.toggle-status', $student))->assertOk();

    $this->assertDatabaseHas('businesses', ['id' => $business->id, 'is_visible' => true, 'is_featured' => true]);
    expect(Business::visible()->whereKey($business->id)->exists())->toBeFalse();
});

// --- Testimony featured toggle: always JSON ---

test('the testimony featured toggle answers the exact json each way', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create(['is_visible' => true, 'testimony' => 'Great place to study.']);

    $this->actingAs($admin)->postJson(route('uc-testimonies.toggle-featured', $student))
        ->assertStatus(200)
        ->assertExactJson(['success' => true, 'is_featured' => true, 'message' => 'Testimony featured status updated successfully.']);
    $this->assertDatabaseHas('users', ['id' => $student->id, 'is_featured_testimony' => true, 'is_featured' => false]);

    $this->actingAs($admin)->postJson(route('uc-testimonies.toggle-featured', $student))
        ->assertStatus(200)
        ->assertExactJson(['success' => true, 'is_featured' => false, 'message' => 'Testimony featured status updated successfully.']);
    $this->assertDatabaseHas('users', ['id' => $student->id, 'is_featured_testimony' => false]);
});

test('the testimony featured toggle answers json even to a plain form post', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create(['is_visible' => true, 'testimony' => 'Great place to study.']);
    $hidden = User::factory()->create(['is_visible' => false, 'testimony' => 'Hidden words.']);

    $this->actingAs($admin)->from('/admin/testimonies')
        ->post(route('uc-testimonies.toggle-featured', $student))
        ->assertStatus(200)
        ->assertExactJson(['success' => true, 'is_featured' => true, 'message' => 'Testimony featured status updated successfully.']);

    $this->actingAs($admin)->from('/admin/testimonies')
        ->post(route('uc-testimonies.toggle-featured', $hidden))
        ->assertStatus(400)
        ->assertExactJson(['success' => false, 'message' => 'Cannot feature an invisible user.']);
});

test('the testimony featured toggle refuses a hidden user with 400 json', function () {
    $admin = User::factory()->admin()->create();
    $hidden = User::factory()->create(['is_visible' => false, 'testimony' => 'Hidden words.']);

    $this->actingAs($admin)->postJson(route('uc-testimonies.toggle-featured', $hidden))
        ->assertStatus(400)
        ->assertExactJson(['success' => false, 'message' => 'Cannot feature an invisible user.']);

    $this->assertDatabaseHas('users', ['id' => $hidden->id, 'is_featured_testimony' => false]);
});

test('the testimony featured toggle currently cannot un-feature the testimony of a hidden user', function () {
    $admin = User::factory()->admin()->create();
    $hidden = User::factory()->create(['is_visible' => false, 'testimony' => 'Hidden words.', 'is_featured_testimony' => true]);

    $this->actingAs($admin)->postJson(route('uc-testimonies.toggle-featured', $hidden))
        ->assertStatus(400)
        ->assertExactJson(['success' => false, 'message' => 'Cannot feature an invisible user.']);

    $this->assertDatabaseHas('users', ['id' => $hidden->id, 'is_featured_testimony' => true]);
});

test('the testimony featured toggle binds the person by id, features someone without a testimony and refuses guests', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create(['is_visible' => true, 'testimony' => null]);

    $this->post("/admin/testimonies/{$student->id}/toggle-featured")->assertRedirect('/');
    $this->postJson("/admin/testimonies/{$student->id}/toggle-featured")->assertStatus(401)->assertExactJson(['message' => 'Unauthenticated.']);

    $this->actingAs($admin)->postJson("/admin/testimonies/{$student->slug}/toggle-featured")->assertNotFound();
    $this->actingAs($admin)->postJson("/admin/testimonies/{$student->id}/toggle-featured")
        ->assertOk()->assertJson(['success' => true, 'is_featured' => true]);

    $this->assertDatabaseHas('users', ['id' => $student->id, 'is_featured_testimony' => true]);
});

// --- Home page: what the featured flags put on it ---

test('a business featured through the toggle appears on the home page and leaves it when un-featured', function () {
    $admin = User::factory()->admin()->create();
    $business = Business::factory()->approved()->create(['name' => 'Kopi Senja']);
    $names = fn () => collect($this->get('/')->viewData('featuredVentures'))->pluck('name')->all();

    expect($names())->toBe([]);
    $this->actingAs($admin)->postJson(route('businesses.toggle-featured', $business))->assertOk();
    expect($names())->toBe(['Kopi Senja']);
    $this->actingAs($admin)->postJson(route('businesses.toggle-featured', $business))->assertOk();
    expect($names())->toBe([]);
});

test('the home page leaves out featured ventures that are hidden, owned by a hidden person or not entrepreneur ventures', function () {
    Business::factory()->approved()->featured()->create(['name' => 'Shown Venture']);
    Business::factory()->approved()->featured()->create(['name' => 'Hidden Venture', 'is_visible' => false]);
    Business::factory()->for(User::factory()->create(['is_visible' => false]))->approved()->featured()->create(['name' => 'Owner Hidden']);
    Business::factory()->approved()->featured()->create(['name' => 'Other Type', 'type' => 'intrapreneur']);

    expect(collect($this->get('/')->viewData('featuredVentures'))->pluck('name')->all())->toBe(['Shown Venture']);
});

test('the home page shows featured people only when visible, not admin, with a photo and an entrepreneur or intrapreneur status', function () {
    $photo = 'https://example.test/p.jpg';
    User::factory()->create(['name' => 'Ena Founder', 'is_featured' => true, 'current_status' => 'Entrepreneur', 'profile_photo_url' => $photo]);
    User::factory()->create(['name' => 'Ira Employee', 'is_featured' => true, 'current_status' => 'intrapreneur', 'profile_photo_url' => $photo]);
    User::factory()->create(['name' => 'No Photo', 'is_featured' => true, 'current_status' => 'Entrepreneur']);
    User::factory()->create(['name' => 'Hidden Founder', 'is_featured' => true, 'is_visible' => false, 'current_status' => 'Entrepreneur', 'profile_photo_url' => $photo]);
    User::factory()->admin()->create(['name' => 'Admin Founder', 'is_featured' => true, 'current_status' => 'Entrepreneur', 'profile_photo_url' => $photo]);
    User::factory()->create(['name' => 'Plain Student', 'is_featured' => true, 'current_status' => 'Student', 'profile_photo_url' => $photo]);
    User::factory()->create(['name' => 'Not Featured', 'current_status' => 'Entrepreneur', 'profile_photo_url' => $photo]);

    $response = $this->get('/')->assertOk();

    expect(collect($response->viewData('topEntrepreneurs'))->pluck('name')->all())->toBe(['Ena Founder'])
        ->and(collect($response->viewData('topIntrapreneurs'))->pluck('name')->all())->toBe(['Ira Employee']);
});

test('the home page shows featured testimonies scored 80 or more or never scored, from visible people with a photo', function () {
    $photo = 'https://example.test/p.jpg';
    $testimony = fn (string $name, array $extra = []) => User::factory()->create($extra + [
        'name' => $name, 'testimony' => "Words of {$name}.", 'is_featured_testimony' => true, 'profile_photo_url' => $photo,
    ]);
    $testimony('Scored Eighty', ['ai_score' => 80]);
    $testimony('Never Scored', ['ai_score' => null]);
    $testimony('Scored Low', ['ai_score' => 79.99]);
    $testimony('Not Picked', ['is_featured_testimony' => false]);
    $testimony('No Photo', ['profile_photo_url' => null]);
    $testimony('Hidden Writer', ['is_visible' => false]);
    $testimony('Empty Words', ['testimony' => '']);

    $names = collect($this->get('/')->assertOk()->viewData('testimonies'))->pluck('name')->sort()->values()->all();

    expect($names)->toBe(['Never Scored', 'Scored Eighty']);
});
