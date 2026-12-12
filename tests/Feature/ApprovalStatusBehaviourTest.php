<?php

use App\Models\Business;
use App\Models\Company;
use App\Models\User;

// --- Records in a given approval state ---

function aprBusiness(User $owner, string $status, array $extra = []): Business
{
    return Business::factory()->for($owner)->create($extra + [
        'name' => 'Apr Venture',
        'description' => 'Sells things.',
        'category_id' => jasaCategory()->id,
        'offering_type' => 'both',
        'is_visible' => $status === 'approved',
        'approval_status' => $status,
        'rejection_reason' => in_array($status, ['rejected', 'need_revision']) ? 'Add clearer photos.' : null,
    ]);
}

function aprCompany(User $owner, string $status, array $extra = []): Company
{
    return Company::create($extra + [
        'user_id' => $owner->id,
        'name' => 'Apr Corp',
        'category_id' => jasaCategory()->id,
        'position' => 'Lead',
        'job_description' => 'Leads the sales team.',
        'is_visible' => true,
        'approval_status' => $status,
        'rejection_reason' => in_array($status, ['rejected', 'need_revision']) ? 'Say what you do.' : null,
    ]);
}

function aprPills(string $html): array
{
    preg_match_all('/<span class="badge (badge-[a-z]+)">\s*<i class="bi (bi-[a-z-]+)" aria-hidden="true"><\/i>\s*([^<]+?)\s*<\/span>/', $html, $matches, PREG_SET_ORDER);

    return array_map(fn (array $m) => [$m[1], $m[2], $m[3]], $matches);
}

function aprNotice(string $html): ?array
{
    if (! preg_match('/<div class="([^"]*rounded-lg border p-4[^"]*)" role="status">(.*?)<\/div>/s', $html, $m)) {
        return null;
    }

    return [$m[1], trim(preg_replace('/\s+/', ' ', strip_tags($m[2])))];
}

// --- Admin status change: businesses ---

test('an admin status change stores the status, keeps a reason only for rejected and needs revision, and shows only approved businesses', function (string $status, bool $visible, ?string $reason, string $flash) {
    $admin = User::factory()->admin()->create();
    $business = aprBusiness(User::factory()->create(), 'pending');

    $this->actingAs($admin)->from(route('businesses.admin'))
        ->post(route('businesses.update-status', $business), ['status' => $status, 'rejection_reason' => 'Blurry logo'])
        ->assertRedirect(route('businesses.admin'))
        ->assertSessionHas('success', $flash)
        ->assertSessionHasNoErrors();

    expect($business->fresh()->only(['approval_status', 'rejection_reason', 'is_visible']))
        ->toBe(['approval_status' => $status, 'rejection_reason' => $reason, 'is_visible' => $visible]);
})->with([
    'approved' => ['approved', true, null, 'Business status updated to Approved'],
    'pending' => ['pending', false, null, 'Business status updated to Pending'],
    'rejected' => ['rejected', false, 'Blurry logo', 'Business status updated to Rejected'],
    'need revision' => ['need_revision', false, 'Blurry logo', 'Business status updated to Need revision'],
]);

test('moving a featured business away from approved un-features it, and approving it again does not feature it back', function () {
    $admin = User::factory()->admin()->create();
    $business = Business::factory()->for(User::factory())->approved()->featured()->create(['name' => 'Starred Venture']);

    $this->actingAs($admin)->post(route('businesses.update-status', $business), ['status' => 'approved']);
    expect($business->fresh()->is_featured)->toBeTrue();

    $this->actingAs($admin)->post(route('businesses.update-status', $business), ['status' => 'need_revision', 'rejection_reason' => 'Fix it']);
    expect($business->fresh()->only(['approval_status', 'is_featured', 'is_visible']))->toBe(['approval_status' => 'need_revision', 'is_featured' => false, 'is_visible' => false]);

    $this->actingAs($admin)->post(route('businesses.update-status', $business), ['status' => 'approved']);
    expect($business->fresh()->only(['approval_status', 'is_featured', 'is_visible']))->toBe(['approval_status' => 'approved', 'is_featured' => false, 'is_visible' => true]);
});

test('an invalid business status change is refused with a validation error and changes nothing', function (array $body, array $errors) {
    $admin = User::factory()->admin()->create();
    $business = aprBusiness(User::factory()->create(), 'pending');

    $this->actingAs($admin)->from(route('businesses.admin'))
        ->post(route('businesses.update-status', $business), $body)
        ->assertRedirect(route('businesses.admin'))
        ->assertSessionHasErrors($errors)
        ->assertSessionMissing('success');

    expect($business->fresh()->only(['approval_status', 'rejection_reason', 'is_visible']))
        ->toBe(['approval_status' => 'pending', 'rejection_reason' => null, 'is_visible' => false]);
})->with([
    'no status' => [[], ['status' => 'The status field is required.']],
    'unknown status' => [['status' => 'archived'], ['status' => 'The selected status is invalid.']],
    'status as a list' => [['status' => ['approved']], ['status' => 'The selected status is invalid.']],
    'rejected without a reason' => [['status' => 'rejected'], ['rejection_reason' => 'The rejection reason field is required when status is rejected.']],
    'needs revision with a blank reason' => [['status' => 'need_revision', 'rejection_reason' => '   '], ['rejection_reason' => 'The rejection reason field is required when status is need_revision.']],
]);

test('a json status change answers with the same redirect, and a json validation failure with 422 and the errors', function () {
    $admin = User::factory()->admin()->create();
    $business = aprBusiness(User::factory()->create(), 'pending');

    $this->actingAs($admin)->from(route('businesses.admin'))
        ->postJson(route('businesses.update-status', $business), ['status' => 'approved'])
        ->assertStatus(302)
        ->assertRedirect(route('businesses.admin'))
        ->assertSessionHas('success', 'Business status updated to Approved');

    $this->actingAs($admin)
        ->postJson(route('businesses.update-status', $business), ['status' => 'rejected'])
        ->assertStatus(422)
        ->assertExactJson([
            'message' => 'The rejection reason field is required when status is rejected.',
            'errors' => ['rejection_reason' => ['The rejection reason field is required when status is rejected.']],
        ]);

    $this->actingAs($admin)
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post(route('businesses.update-status', $business), ['status' => 'nope'])
        ->assertStatus(422)
        ->assertJsonPath('errors.status', ['The selected status is invalid.']);

    expect($business->fresh()->approval_status)->toBe('approved');
});

test('current behaviour: a rejection reason sent as a list ends in a server error and stores nothing', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $business = aprBusiness($owner, 'pending');
    $company = aprCompany($owner, 'pending');

    $this->actingAs($admin)->post(route('businesses.update-status', $business), ['status' => 'rejected', 'rejection_reason' => ['x']])->assertStatus(500);
    $this->actingAs($admin)->post(route('businesses.update-status', $business), ['status' => 'approved', 'rejection_reason' => ['x']])->assertStatus(500);
    $this->actingAs($admin)->post(route('intrapreneurs.update-status', $company), ['status' => 'need_revision', 'rejection_reason' => ['x']])->assertStatus(500);

    expect($business->fresh()->approval_status)->toBe('pending')
        ->and($company->fresh()->approval_status)->toBe('pending');
});

// --- Admin status change: work profiles ---

test('an admin status change on a work profile stores the status, the reason rule and the visibility', function (string $status, bool $visible, ?string $reason, string $flash) {
    $admin = User::factory()->admin()->create();
    $company = aprCompany(User::factory()->create(), 'need_revision');

    $this->actingAs($admin)->from(route('businesses.admin', ['type' => 'intrapreneur']))
        ->post(route('intrapreneurs.update-status', $company), ['status' => $status, 'rejection_reason' => 'Wrong employer'])
        ->assertRedirect(route('businesses.admin', ['type' => 'intrapreneur']))
        ->assertSessionHas('success', $flash);

    expect($company->fresh()->only(['approval_status', 'rejection_reason', 'is_visible']))
        ->toBe(['approval_status' => $status, 'rejection_reason' => $reason, 'is_visible' => $visible]);
})->with([
    'approved' => ['approved', true, null, 'Company status updated to Approved'],
    'pending' => ['pending', false, null, 'Company status updated to Pending'],
    'rejected' => ['rejected', false, 'Wrong employer', 'Company status updated to Rejected'],
    'need revision' => ['need_revision', false, 'Wrong employer', 'Company status updated to Need revision'],
]);

test('an invalid work profile status change is refused and changes nothing', function () {
    $admin = User::factory()->admin()->create();
    $company = aprCompany(User::factory()->create(), 'pending');

    $this->actingAs($admin)->post(route('intrapreneurs.update-status', $company), ['status' => 'need_revision'])
        ->assertSessionHasErrors(['rejection_reason' => 'The rejection reason field is required when status is need_revision.']);
    $this->actingAs($admin)->post(route('intrapreneurs.update-status', $company), ['status' => 'hidden'])
        ->assertSessionHasErrors(['status' => 'The selected status is invalid.']);
    $this->actingAs($admin)->postJson(route('intrapreneurs.update-status', $company), [])
        ->assertStatus(422)
        ->assertExactJson(['message' => 'The status field is required.', 'errors' => ['status' => ['The status field is required.']]]);

    expect($company->fresh()->only(['approval_status', 'rejection_reason', 'is_visible']))
        ->toBe(['approval_status' => 'pending', 'rejection_reason' => null, 'is_visible' => true]);
});

// --- Editing: what happens to the status ---

test('a co-owner saving a business that needs revision also sends it back for review', function () {
    $owner = User::factory()->create();
    $coOwner = User::factory()->create();
    $business = aprBusiness($owner, 'need_revision');
    $business->members()->attach($coOwner->id);

    $this->actingAs($coOwner)->put(route('businesses.update', $business), ['name' => 'Apr Venture', 'description' => 'Sells more.', 'category_id' => jasaCategory()->id, 'business_mode' => 'both'])
        ->assertSessionHas('success', 'Business updated and sent to the admin team for another review.');

    expect($business->fresh()->only(['approval_status', 'rejection_reason']))->toBe(['approval_status' => 'pending', 'rejection_reason' => null]);
});

test('an admin featuring a business that needs revision through the edit form is overruled by the un-feature rule', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $business = aprBusiness($owner, 'need_revision');

    $this->actingAs($admin)->put(route('businesses.update', $business), ['name' => 'Apr Venture', 'description' => 'Sells more.', 'category_id' => jasaCategory()->id, 'business_mode' => 'both', 'user_id' => $owner->id, 'is_featured' => 1, 'is_visible' => 1])
        ->assertSessionHas('success', 'Business updated successfully!');

    expect($business->fresh()->only(['approval_status', 'is_visible', 'is_featured', 'rejection_reason']))
        ->toBe(['approval_status' => 'need_revision', 'is_visible' => false, 'is_featured' => false, 'rejection_reason' => 'Add clearer photos.']);
});

test('editing a work profile keeps approved, pending and rejected; only a non-admin edit resubmits one that needs revision', function () {
    $owner = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $payload = fn (Company $c) => ['name' => $c->name, 'category_id' => jasaCategory()->id, 'position' => 'Lead', 'job_description' => 'Leads the sales team of six.', 'approval_status' => 'approved', 'is_visible' => 0];

    foreach (['approved' => 'Approved Corp', 'pending' => 'Pending Corp', 'rejected' => 'Rejected Corp'] as $status => $name) {
        $company = aprCompany($owner, $status, ['name' => $name]);
        $this->actingAs($owner)->put(route('intrapreneurs.update', $company), $payload($company))
            ->assertSessionHas('success', 'Work profile updated successfully!');
        expect($company->fresh()->only(['approval_status', 'is_visible', 'rejection_reason']))
            ->toBe(['approval_status' => $status, 'is_visible' => true, 'rejection_reason' => $status === 'rejected' ? 'Say what you do.' : null]);
    }

    $byAdmin = aprCompany($owner, 'need_revision', ['name' => 'Revision Corp']);
    $this->actingAs($admin)->put(route('intrapreneurs.update', $byAdmin), $payload($byAdmin))
        ->assertRedirect(route('intrapreneurs.show', $byAdmin))
        ->assertSessionHas('success', 'Work profile updated successfully!');
    expect($byAdmin->fresh()->only(['approval_status', 'rejection_reason']))->toBe(['approval_status' => 'need_revision', 'rejection_reason' => 'Say what you do.']);
});

// --- A business un-features itself when it is not approved ---

test('saving a featured business without approval un-features it', function (?string $status, bool $featured) {
    $business = Business::factory()->for(User::factory())->approved()->featured()->create();

    $business->approval_status = $status;
    $business->save();

    expect($business->is_featured)->toBe($featured)
        ->and($business->fresh()->is_featured)->toBe($featured);
})->with([
    'approved' => ['approved', true],
    'pending' => ['pending', false],
    'rejected' => ['rejected', false],
    'need revision' => ['need_revision', false],
]);

test('a business created as featured without approval is stored un-featured', function () {
    $business = Business::factory()->for(User::factory())->featured()->create(['approval_status' => 'pending']);

    expect($business->fresh()->is_featured)->toBeFalse();
});

// --- Status labels and badges ---

test('the status badge shows the label, colour and icon of each status on the admin lists and on My businesses', function (string $status, array $pill) {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    aprBusiness($owner, $status);
    aprCompany($owner, $status);

    expect(aprPills($this->actingAs($admin)->get(route('businesses.admin'))->assertOk()->getContent()))->toBe([$pill])
        ->and(aprPills($this->actingAs($admin)->get(route('businesses.admin', ['type' => 'intrapreneur']))->assertOk()->getContent()))->toBe([$pill])
        ->and(aprPills($this->actingAs($owner)->get(route('businesses.my'))->assertOk()->getContent()))->toBe([$pill, $pill]);
})->with([
    'approved' => ['approved', ['badge-success', 'bi-check-circle', 'Approved']],
    'pending' => ['pending', ['badge-warning', 'bi-hourglass-split', 'Pending approval']],
    'rejected' => ['rejected', ['badge-danger', 'bi-x-circle', 'Rejected']],
    'need revision' => ['need_revision', ['badge-warning', 'bi-hourglass-split', 'Needs revision']],
]);

test('My businesses shows the featured badge only next to an approved status', function () {
    $owner = User::factory()->create();
    Business::factory()->for($owner)->approved()->featured()->create(['name' => 'Starred Venture']);

    expect(aprPills($this->actingAs($owner)->get(route('businesses.my'))->getContent()))->toBe([
        ['badge-success', 'bi-check-circle', 'Approved'],
        ['badge-info', 'bi-star', 'Featured on the home page'],
    ]);
});

test('My businesses shows the admin reason under a rejected or needs-revision item only', function () {
    $owner = User::factory()->create();
    aprBusiness($owner, 'rejected');
    aprCompany($owner, 'need_revision');

    $html = $this->actingAs($owner)->get(route('businesses.my'))->assertOk()->getContent();

    expect($html)->toContain('<div class="border-red-300 bg-red-50 rounded-md border p-3">')
        ->toContain('<p class="text-red-900 text-sm font-semibold">Why it was rejected</p>')
        ->toContain('<p class="text-red-900 mt-1 text-base">Add clearer photos.</p>')
        ->toContain('<div class="border-amber-300 bg-amber-50 rounded-md border p-3">')
        ->toContain('<p class="text-amber-900 text-sm font-semibold">What to change</p>')
        ->toContain('<p class="text-amber-900 mt-1 text-base">Say what you do.</p>');

    $approvedOwner = User::factory()->create();
    aprBusiness($approvedOwner, 'approved', ['rejection_reason' => 'Old note']);
    aprBusiness($approvedOwner, 'pending', ['name' => 'Waiting Venture', 'rejection_reason' => 'Old note']);
    $this->actingAs($approvedOwner)->get(route('businesses.my'))->assertDontSee('Old note')->assertDontSee('Why it was rejected')->assertDontSee('What to change');
});

test('the admin business list shows the listing badge and hands the modal the status and reason', function () {
    $admin = User::factory()->admin()->create();
    $business = aprBusiness(User::factory()->create(), 'need_revision');

    $html = $this->actingAs($admin)->get(route('businesses.admin'))->assertOk()->getContent();

    preg_match('/data-status-modal="([^"]+)"/', $html, $m);
    expect(json_decode(html_entity_decode($m[1]), true))->toBe([
        'name' => 'Apr Venture',
        'status' => 'need_revision',
        'reason' => 'Add clearer photos.',
        'url' => route('businesses.update-status', $business, false),
    ])->and($html)->toContain('<span class="badge badge-neutral">Hidden</span>');
});

test('current behaviour: the admin work profile list calls a pending work profile Visible', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create();

    $this->actingAs($student)->post(route('intrapreneurs.store'), ['name' => 'Waiting Employer', 'category_id' => jasaCategory()->id, 'position' => 'Staff', 'job_description' => 'Mengelola data penjualan.']);

    $html = $this->actingAs($admin)->get(route('businesses.admin', ['type' => 'intrapreneur']))->assertOk()->getContent();

    expect(aprPills($html))->toBe([['badge-warning', 'bi-hourglass-split', 'Pending approval']])
        ->and($html)->toContain('<span class="badge badge-success">Visible</span>')
        ->not->toContain('badge-neutral">Hidden</span>');
});

test('the admin list counts needs revision together with rejected', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    aprBusiness($owner, 'rejected', ['name' => 'One']);
    aprBusiness($owner, 'need_revision', ['name' => 'Two']);
    aprBusiness($owner, 'pending', ['name' => 'Three']);
    aprCompany($owner, 'need_revision');

    $businesses = $this->actingAs($admin)->get(route('businesses.admin'));
    $companies = $this->actingAs($admin)->get(route('businesses.admin', ['type' => 'intrapreneur']));

    expect([$businesses->viewData('approvedBusinesses'), $businesses->viewData('pendingBusinesses'), $businesses->viewData('rejectedBusinesses')])->toBe([0, 1, 2])
        ->and([$companies->viewData('approvedBusinesses'), $companies->viewData('pendingBusinesses'), $companies->viewData('rejectedBusinesses')])->toBe([0, 0, 1]);
});

// --- Review notice on the business and work profile pages ---

test('people who manage a business read a notice for each state that keeps it from visitors', function (string $status, bool $visible, array $notice) {
    $owner = User::factory()->create();
    $business = aprBusiness($owner, $status, ['is_visible' => $visible]);

    expect(aprNotice($this->actingAs($owner)->get(route('businesses.show', $business))->assertOk()->getContent()))->toBe($notice)
        ->and(aprNotice($this->actingAs(User::factory()->admin()->create())->get(route('businesses.show', $business))->assertOk()->getContent()))->toBe($notice);

    auth()->logout();
    $this->get(route('businesses.show', $business))->assertNotFound();
})->with([
    'pending' => ['pending', false, ['border-amber-300 bg-amber-50 rounded-lg border p-4 mb-8', 'Waiting for approval Only you and the admin team can see this business. It appears in the directory once the admin team approves it.']],
    'need revision' => ['need_revision', false, ['border-amber-300 bg-amber-50 rounded-lg border p-4 mb-8', 'Changes requested The admin team asked for changes. Edit the business and save it to send it back for review. Message from the admin team: Add clearer photos.']],
    'rejected' => ['rejected', false, ['border-red-300 bg-red-50 rounded-lg border p-4 mb-8', 'Not approved The admin team did not approve this business, so only you and the admin team can see it. Message from the admin team: Add clearer photos.']],
    'approved but hidden' => ['approved', false, ['border-line bg-white rounded-lg border p-4 mb-8', 'Hidden from visitors Only you and the admin team can see this business right now.']],
]);

test('an approved visible business shows no notice to its owner', function () {
    $owner = User::factory()->create();
    $business = aprBusiness($owner, 'approved');

    expect(aprNotice($this->actingAs($owner)->get(route('businesses.show', $business))->assertOk()->getContent()))->toBeNull();
});

test('people who manage a work profile read the notice with the work profile wording', function (string $status, array $notice) {
    $owner = User::factory()->create();
    $company = aprCompany($owner, $status);

    expect(aprNotice($this->actingAs($owner)->get('/business/'.$company->slug)->assertOk()->getContent()))->toBe($notice);

    auth()->logout();
    $this->get('/business/'.$company->slug)->assertNotFound();
})->with([
    'pending' => ['pending', ['border-amber-300 bg-amber-50 rounded-lg border p-4 mb-8', 'Waiting for approval Only you and the admin team can see this work profile. It appears in the directory once the admin team approves it.']],
    'need revision' => ['need_revision', ['border-amber-300 bg-amber-50 rounded-lg border p-4 mb-8', 'Changes requested The admin team asked for changes. Edit the work profile and save it to send it back for review. Message from the admin team: Say what you do.']],
    'rejected' => ['rejected', ['border-red-300 bg-red-50 rounded-lg border p-4 mb-8', 'Not approved The admin team did not approve this work profile, so only you and the admin team can see it. Message from the admin team: Say what you do.']],
]);

// --- Status filter, reasons, colours and unknown statuses ---

function aprStatusFilter(string $html): array
{
    $start = strpos($html, 'aria-label="Status"');
    $select = substr($html, $start, strpos($html, '</select>', $start) - $start);
    preg_match_all('/<option value="([^"]*)"\s*(selected)?\s*>([^<]*)<\/option>/', $select, $matches, PREG_SET_ORDER);

    return array_map(fn (array $m) => [$m[1], $m[2] === 'selected', $m[3]], $matches);
}

test('the admin status filter offers every status with its label in a fixed order and selects only the one asked for', function (?string $chosen) {
    $admin = User::factory()->admin()->create();
    $options = fn (?string $selected) => [
        ['', false, 'All statuses'],
        ['pending', $selected === 'pending', 'Pending approval'],
        ['approved', $selected === 'approved', 'Approved'],
        ['rejected', $selected === 'rejected', 'Rejected'],
        ['need_revision', $selected === 'need_revision', 'Needs revision'],
    ];

    foreach ([[], ['type' => 'intrapreneur']] as $query) {
        $html = $this->actingAs($admin)->get(route('businesses.admin', $query + ($chosen === null ? [] : ['status' => $chosen])))->assertOk()->getContent();

        expect(aprStatusFilter($html))->toBe($options($chosen));
    }
})->with([
    'nothing chosen' => [null],
    'pending' => ['pending'],
    'approved' => ['approved'],
    'rejected' => ['rejected'],
    'need revision' => ['need_revision'],
    'unknown value' => ['archived'],
]);

test('moving an item to pending or approved needs no reason from the admin', function (string $status) {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $business = aprBusiness($owner, 'rejected');
    $company = aprCompany($owner, 'rejected');

    $this->actingAs($admin)->post(route('businesses.update-status', $business), ['status' => $status])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Business status updated to '.ucfirst($status));
    $this->actingAs($admin)->post(route('intrapreneurs.update-status', $company), ['status' => $status])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Company status updated to '.ucfirst($status));

    expect($business->fresh()->only(['approval_status', 'rejection_reason']))->toBe(['approval_status' => $status, 'rejection_reason' => null])
        ->and($company->fresh()->only(['approval_status', 'rejection_reason']))->toBe(['approval_status' => $status, 'rejection_reason' => null]);
})->with(['pending', 'approved']);

test('the review notice writes its title and text in the colour of its state', function (string $status, string $textClass) {
    $owner = User::factory()->create();
    $business = aprBusiness($owner, $status, ['is_visible' => false]);

    $html = $this->actingAs($owner)->get(route('businesses.show', $business))->assertOk()->getContent();
    preg_match('/<div class="[^"]*rounded-lg border p-4[^"]*" role="status">(.*?)<\/div>/s', $html, $notice);
    preg_match_all('/<p class="([^"]+)">/', $notice[1], $paragraphs);

    $expected = [$textClass.' text-base font-semibold', $textClass.' mt-1 text-base'];
    if (in_array($status, ['rejected', 'need_revision'])) {
        $expected[] = $textClass.' mt-3 text-base';
    }
    expect($paragraphs[1])->toBe($expected);
})->with([
    'pending' => ['pending', 'text-amber-900'],
    'need revision' => ['need_revision', 'text-amber-900'],
    'rejected' => ['rejected', 'text-red-900'],
    'approved but hidden' => ['approved', 'text-gray-900'],
]);

test('the review notice leaves out an old admin message once the item is pending or approved again', function (string $status) {
    $owner = User::factory()->create();
    $business = aprBusiness($owner, $status, ['is_visible' => false, 'rejection_reason' => 'Old note']);

    $html = $this->actingAs($owner)->get(route('businesses.show', $business))->assertOk()->getContent();

    expect(aprNotice($html)[1])->not->toContain('Old note')->not->toContain('Message from the admin team');
})->with(['pending', 'approved']);

test('a work profile with a status the site does not know reads as pending approval in its badge and as hidden in its notice', function () {
    $owner = User::factory()->create();
    $company = aprCompany($owner, 'archived');

    expect(aprPills($this->actingAs($owner)->get(route('businesses.my'))->assertOk()->getContent()))->toBe([['badge-warning', 'bi-hourglass-split', 'Pending approval']])
        ->and(aprNotice($this->actingAs($owner)->get('/business/'.$company->slug)->assertOk()->getContent()))
        ->toBe(['border-line bg-white rounded-lg border p-4 mb-8', 'Hidden from visitors Only you and the admin team can see this work profile right now.']);
});
