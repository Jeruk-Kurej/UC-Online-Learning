<?php

use App\Models\Business;
use App\Models\Collab;
use App\Models\Message;
use App\Models\User;

// --- World ---

function colWorld(): array
{
    $alice = User::factory()->create(['name' => 'Col Alice', 'whatsapp' => '0812111', 'show_contact_details' => false]);
    $bob = User::factory()->create(['name' => 'Col Bob', 'whatsapp' => '0812222', 'show_contact_details' => false]);
    $carol = User::factory()->create(['name' => 'Col Carol']);

    // --- A request needs one of the sender's businesses; a pending one stays off public pages ---
    foreach ([$alice, $bob, $carol] as $person) {
        Business::factory()->for($person)->create(['approval_status' => 'pending']);
    }

    return compact('alice', 'bob', 'carol');
}

function colInvite(User $from, User $to, array $attributes = []): Message
{
    return Message::create(array_merge([
        'sender_id' => $from->id,
        'recipient_id' => $to->id,
        'subject' => 'Collab request from '.$from->name,
        'body' => $from->name.' would like to collaborate with you.',
        'type' => 'collab_invite',
    ], $attributes));
}

function colListItem(string $html, string $opening, string $needle): string
{
    $items = array_map(fn ($part) => strstr($part, '</li>', true) ?: $part, array_slice(explode($opening, $html), 1));
    $matches = array_values(array_filter($items, fn ($item) => str_contains($item, $needle)));
    expect($matches)->toHaveCount(1);

    return $matches[0];
}

// --- Sending a request ---

test('current behaviour: the person who declined can send a request back, which turns the same row around', function () {
    $w = colWorld();
    $collab = Collab::create(['sender_id' => $w['alice']->id, 'recipient_id' => $w['bob']->id, 'status' => 'rejected']);

    $this->actingAs($w['bob'])->post(route('collabs.store', $w['alice']), collabPayload($w['bob']))->assertSessionHas('success', 'Collab request sent successfully!');

    expect(Collab::sole()->only(['id', 'sender_id', 'recipient_id', 'status']))->toBe(['id' => $collab->id, 'sender_id' => $w['bob']->id, 'recipient_id' => $w['alice']->id, 'status' => 'pending'])
        ->and(Message::sole()->only(['sender_id', 'recipient_id', 'subject', 'type']))->toBe([
            'sender_id' => $w['bob']->id,
            'recipient_id' => $w['alice']->id,
            'subject' => 'Collab request from Col Bob',
            'type' => 'collab_invite',
        ]);
});

test('a hidden person is refused with 403 before an old declined request is looked at, in both directions', function () {
    $w = colWorld();
    $collab = Collab::create(['sender_id' => $w['alice']->id, 'recipient_id' => $w['bob']->id, 'status' => 'rejected']);
    $w['bob']->update(['is_visible' => false]);

    $this->actingAs($w['alice'])->post(route('collabs.store', $w['bob']))->assertForbidden();
    $this->actingAs($w['bob'])->post(route('collabs.store', $w['alice']))->assertForbidden();

    expect($collab->fresh()->status)->toBe('rejected')->and(Message::count())->toBe(0);
});

test('a request to a user that does not exist answers 404', function () {
    $w = colWorld();

    $this->actingAs($w['alice'])->post('/collabs/no-such-person')->assertNotFound();

    expect(Collab::count())->toBe(0);
});

// --- Answering a request ---

test('a stranger asking about a request that is no longer pending still gets 403, not the pending message', function () {
    $w = colWorld();
    $collab = Collab::create(['sender_id' => $w['alice']->id, 'recipient_id' => $w['bob']->id, 'status' => 'accepted']);

    $this->actingAs($w['carol'])->post(route('collabs.accept', $collab))->assertForbidden()->assertSessionMissing('error');
    $this->actingAs($w['alice'])->post(route('collabs.reject', $collab))->assertForbidden();

    expect($collab->fresh()->status)->toBe('accepted');
});

test('current behaviour: a person who became an admin can still accept a request they received before', function () {
    $w = colWorld();
    $collab = Collab::create(['sender_id' => $w['alice']->id, 'recipient_id' => $w['bob']->id, 'status' => 'pending']);
    $w['bob']->update(['role' => 'admin']);

    $this->actingAs($w['bob'])->post(route('collabs.accept', $collab))->assertSessionHas('success', 'You are now connected with Col Alice!');

    expect($collab->fresh()->status)->toBe('accepted');
});

// --- Inbox list ---

test('the inbox lists only messages sent to the reader, newest first, and listing marks nothing read', function () {
    $w = colWorld();
    $this->travelTo('2026-12-01 09:00:00');
    $old = colInvite($w['alice'], $w['bob'], ['subject' => 'Old subject']);
    $this->travelTo('2026-12-02 09:00:00');
    $new = colInvite($w['carol'], $w['bob'], ['subject' => 'New subject']);
    colInvite($w['bob'], $w['alice'], ['subject' => 'Sent by Bob']);
    colInvite($w['alice'], $w['carol'], ['subject' => 'Not for Bob']);

    $this->actingAs($w['bob'])->get(route('inbox.index'))
        ->assertOk()->assertViewIs('inbox.index')
        ->assertViewHas('messages', fn ($messages) => $messages->pluck('id')->all() === [$new->id, $old->id] && $messages->total() === 2)
        ->assertSeeInOrder(['New subject', 'From Col Carol', 'Old subject', 'From Col Alice'])
        ->assertDontSee('Sent by Bob')->assertDontSee('Not for Bob');

    expect(Message::whereNotNull('read_at')->count())->toBe(0);
});

test('an unread message carries the New badge and a read one does not', function () {
    $w = colWorld();
    colInvite($w['alice'], $w['bob'], ['subject' => 'Unread one']);
    colInvite($w['carol'], $w['bob'], ['subject' => 'Read one', 'read_at' => '2026-12-01 10:00:00']);

    $html = $this->actingAs($w['bob'])->get(route('inbox.index'))->assertOk()->getContent();
    $badge = '<span class="badge badge-info mr-1">New</span>';

    expect(colListItem($html, '<li>', 'Unread one'))->toContain($badge)->toContain('border-l-4 border-l-brand-600')
        ->and(colListItem($html, '<li>', 'Read one'))->not->toContain($badge)->not->toContain('border-l-4 border-l-brand-600');
});

test('the inbox pages messages fifteen at a time', function () {
    $w = colWorld();
    foreach (range(1, 16) as $i) {
        colInvite($w['alice'], $w['bob'], ['subject' => "Message {$i}"]);
    }

    $this->actingAs($w['bob'])->get(route('inbox.index'))
        ->assertViewHas('messages', fn ($messages) => $messages->count() === 15 && $messages->total() === 16 && $messages->perPage() === 15);
    $this->actingAs($w['bob'])->get(route('inbox.index', ['page' => 2]))
        ->assertViewHas('messages', fn ($messages) => $messages->count() === 1);
});

test('requests I sent lists only the reader\'s own requests with a label per status', function () {
    $w = colWorld();
    $dave = User::factory()->create(['name' => 'Col Dave']);
    Collab::create(['sender_id' => $w['alice']->id, 'recipient_id' => $w['bob']->id, 'status' => 'pending']);
    Collab::create(['sender_id' => $w['alice']->id, 'recipient_id' => $w['carol']->id, 'status' => 'accepted']);
    Collab::create(['sender_id' => $w['alice']->id, 'recipient_id' => $dave->id, 'status' => 'rejected']);
    $received = Collab::create(['sender_id' => User::factory()->create(['name' => 'Col Eve'])->id, 'recipient_id' => $w['alice']->id, 'status' => 'pending']);

    $html = $this->actingAs($w['alice'])->get(route('inbox.index'))
        ->assertOk()
        ->assertViewHas('sentCollabs', fn ($sent) => $sent->count() === 3 && ! $sent->contains('id', $received->id))
        ->assertDontSee('Col Eve')
        ->getContent();
    $sentItem = '<li class="card flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">';

    foreach (['Col Bob' => 'Waiting for an answer', 'Col Carol' => 'Collaborating', 'Col Dave' => 'Declined'] as $name => $label) {
        $item = colListItem($html, $sentItem, '>'.$name.'</a>');
        expect($item)->toContain('</i> '.$label.'</span>');
        foreach (array_diff(['Waiting for an answer', 'Collaborating', 'Declined'], [$label]) as $other) {
            expect($item)->not->toContain('</i> '.$other.'</span>');
        }
    }
});

test('connections hold accepted requests in either direction and show the other person', function () {
    $w = colWorld();
    $w['bob']->update(['show_contact_details' => true]);
    $sent = Collab::create(['sender_id' => $w['alice']->id, 'recipient_id' => $w['bob']->id, 'status' => 'accepted']);
    $received = Collab::create(['sender_id' => $w['carol']->id, 'recipient_id' => $w['alice']->id, 'status' => 'accepted']);
    Collab::create(['sender_id' => User::factory()->create()->id, 'recipient_id' => $w['alice']->id, 'status' => 'pending']);
    Collab::create(['sender_id' => $w['alice']->id, 'recipient_id' => User::factory()->create()->id, 'status' => 'rejected']);

    $this->actingAs($w['alice'])->get(route('inbox.index'))
        ->assertOk()
        ->assertViewHas('connections', fn ($connections) => $connections->pluck('id')->sort()->values()->all() === [$sent->id, $received->id])
        ->assertSee('wa.me/62812222', false)
        ->assertSee(route('users.show', $w['bob']), false)->assertSee(route('users.show', $w['carol']), false);
});

test('an empty inbox shows the three empty states', function () {
    $w = colWorld();

    $this->actingAs($w['alice'])->get(route('inbox.index'))
        ->assertOk()
        ->assertSee('No messages yet')->assertSee('When someone sends you a collab request, it shows up here.')
        ->assertSee('You have not sent any requests')->assertSee('Find someone in the directory and send them a collab request.')
        ->assertSee('No connections yet')->assertSee('You are connected with someone once they accept your collab request.');
});

test('the bell and the account menu count only the reader\'s unread messages, and opening one lowers the count', function () {
    $w = colWorld();
    $first = colInvite($w['alice'], $w['bob']);
    colInvite($w['carol'], $w['bob']);
    colInvite($w['alice'], $w['bob'], ['read_at' => '2026-12-01 10:00:00']);
    colInvite($w['bob'], $w['alice']);

    $this->actingAs($w['bob'])->get(route('home'))->assertSee('aria-label="Inbox, 2 unread"', false)->assertSee('Inbox (2 new)');

    $this->actingAs($w['bob'])->get(route('inbox.show', $first))->assertOk();

    $this->actingAs($w['bob'])->get(route('home'))->assertSee('aria-label="Inbox, 1 unread"', false)->assertSee('Inbox (1 new)');
    $this->actingAs($w['carol'])->get(route('home'))->assertSee('aria-label="Inbox"', false)->assertDontSee('unread"', false);
});

// --- Opening a message ---

test('an invite shows accept and decline while pending, the connected line once accepted, and the declined line once rejected', function () {
    $w = colWorld();
    $collab = Collab::create(['sender_id' => $w['alice']->id, 'recipient_id' => $w['bob']->id, 'status' => 'pending']);
    $message = colInvite($w['alice'], $w['bob']);

    $this->actingAs($w['bob'])->get(route('inbox.show', $message))
        ->assertOk()
        ->assertSee('Col Alice would like to collaborate with you.')
        ->assertSee('action="'.route('collabs.accept', $collab).'"', false)->assertSee('Accept request')
        ->assertSee('action="'.route('collabs.reject', $collab).'"', false)->assertSee('Decline')
        ->assertDontSee('You are collaborating with');

    $collab->update(['status' => 'accepted']);
    $w['alice']->update(['show_contact_details' => true]);
    $this->actingAs($w['bob'])->get(route('inbox.show', $message))
        ->assertSee('You are collaborating with Col Alice.')
        ->assertSee('Message on WhatsApp')->assertSee('https://wa.me/62812111', false)
        ->assertDontSee('Accept request');

    $collab->update(['status' => 'rejected']);
    $this->actingAs($w['bob'])->get(route('inbox.show', $message))
        ->assertSee('You declined this request.')
        ->assertDontSee('Accept request')->assertDontSee('Message on WhatsApp');
});

test('an invite whose request now runs the other way reads as no longer active', function () {
    $w = colWorld();
    $message = colInvite($w['alice'], $w['bob']);
    Collab::create(['sender_id' => $w['bob']->id, 'recipient_id' => $w['alice']->id, 'status' => 'pending']);

    $this->actingAs($w['bob'])->get(route('inbox.show', $message))
        ->assertOk()->assertViewHas('collab', null)
        ->assertSee('This request is no longer active.')->assertDontSee('Accept request');
});

test('an accepted invite links only a public business of the sender', function () {
    $w = colWorld();
    Collab::create(['sender_id' => $w['alice']->id, 'recipient_id' => $w['bob']->id, 'status' => 'accepted']);
    $message = colInvite($w['alice'], $w['bob']);
    Business::factory()->for($w['alice'])->create(['name' => 'Col Waiting', 'approval_status' => 'pending']);

    $this->actingAs($w['bob'])->get(route('inbox.show', $message))
        ->assertViewHas('senderBusiness', null)->assertDontSee('View their business');

    $public = Business::factory()->for($w['alice'])->approved()->create(['name' => 'Col Public']);
    $this->actingAs($w['bob'])->get(route('inbox.show', $message))
        ->assertViewHas('senderBusiness', fn ($found) => $found->is($public))
        ->assertSee('View their business')->assertSee(route('businesses.show', $public), false);
});

test('a message without a sender reads as a system message with no collab box', function () {
    $w = colWorld();
    $message = Message::create(['sender_id' => null, 'recipient_id' => $w['bob']->id, 'subject' => 'System notice', 'body' => "Line one\nLine two", 'type' => 'general']);

    $this->actingAs($w['bob'])->get(route('inbox.index'))->assertSee('System notice')->assertDontSee('From ');

    $this->actingAs($w['bob'])->get(route('inbox.show', $message))
        ->assertOk()
        ->assertViewHas('collab', null)->assertViewHas('senderBusiness', null)
        ->assertSee('System message')->assertSee('Line one<br />', false)
        ->assertDontSee('Collab request</h2>', false);

    expect($message->fresh()->read_at)->not->toBeNull();
});

// --- Collab button on the profile page ---

test('the profile page button reads by collab status', function (?string $status, string $direction, string $shown, array $hidden) {
    $w = colWorld();
    if ($status) {
        [$from, $to] = $direction === 'viewer sent' ? [$w['alice'], $w['bob']] : [$w['bob'], $w['alice']];
        Collab::create(['sender_id' => $from->id, 'recipient_id' => $to->id, 'status' => $status]);
    }

    $page = $this->actingAs($w['alice'])->get(route('users.show', $w['bob']))->assertOk()->assertViewHas('collabStatus', $status)->assertSee($shown);
    foreach ($hidden as $text) {
        $page->assertDontSee($text);
    }
})->with([
    'no request' => [null, '', 'Send a collab request', ['Collab request sent', '> Collaborating</span>']],
    'request sent' => ['pending', 'viewer sent', 'Collab request sent', ['Send a collab request']],
    'current behaviour: request received also reads as sent' => ['pending', 'viewer received', 'Collab request sent', ['Send a collab request']],
    'connected' => ['accepted', 'viewer sent', 'Collaborating', ['Send a collab request', 'Collab request sent']],
    'declined, seen by the sender' => ['rejected', 'viewer sent', 'Send a collab request', ['Collab request sent']],
    'declined, seen by the one who declined' => ['rejected', 'viewer received', 'Send a collab request', ['Collab request sent']],
]);

test('the profile page has no collab button for a guest, on your own page, or when the viewer is hidden', function () {
    $w = colWorld();

    $this->get(route('users.show', $w['bob']))->assertOk()->assertViewHas('collabStatus', null)->assertDontSee('Send a collab request');
    $this->actingAs($w['bob'])->get(route('users.show', $w['bob']))->assertOk()->assertViewHas('collabStatus', null)->assertDontSee('Send a collab request');

    $w['alice']->update(['is_visible' => false]);
    $this->actingAs($w['alice'])->get(route('users.show', $w['bob']))->assertOk()->assertViewHas('collabStatus', null)->assertDontSee('Send a collab request');
});

// --- Collab button on the business page ---

test('the business page button reads by collab status with the owner', function (?string $status, string $direction, string $shown, array $hidden) {
    $w = colWorld();
    $business = Business::factory()->for($w['bob'])->approved()->create(['name' => 'Col Venture']);
    if ($status) {
        [$from, $to] = $direction === 'viewer sent' ? [$w['alice'], $w['bob']] : [$w['bob'], $w['alice']];
        Collab::create(['sender_id' => $from->id, 'recipient_id' => $to->id, 'status' => $status]);
    }

    $page = $this->actingAs($w['alice'])->get(route('businesses.show', $business))->assertOk()->assertViewHas('collabStatus', $status)->assertSee($shown);
    foreach ($hidden as $text) {
        $page->assertDontSee($text);
    }
})->with([
    'no request' => [null, '', 'Collab with the owner', ['Collab request sent', 'Collaborating with the owner']],
    'request sent' => ['pending', 'viewer sent', 'Collab request sent', ['Collab with the owner']],
    'current behaviour: request received also reads as sent' => ['pending', 'viewer received', 'Collab request sent', ['Collab with the owner']],
    'connected' => ['accepted', 'viewer received', 'Collaborating with the owner', ['Collab with the owner', 'Collab request sent']],
    'declined' => ['rejected', 'viewer sent', 'Collab with the owner', ['Collab request sent']],
]);

test('the business page offers no collab to a guest or the owner, and the form posts to the owner', function () {
    $w = colWorld();
    $business = Business::factory()->for($w['bob'])->approved()->create(['name' => 'Col Venture']);

    $this->get(route('businesses.show', $business))->assertOk()->assertViewHas('collabStatus', null)->assertDontSee('Collab with the owner');
    $this->actingAs($w['bob'])->get(route('businesses.show', $business))->assertOk()->assertViewHas('collabStatus', null)->assertDontSee('Collab with the owner');
    $this->actingAs($w['carol'])->get(route('businesses.show', $business))
        ->assertSee('action="'.route('collabs.store', $w['bob']).'"', false)->assertSee('Collab with the owner');
});

test('when the owner is hidden the business page offers a collab with the visible co-owner instead', function () {
    $w = colWorld();
    $business = Business::factory()->for($w['bob'])->approved()->create(['name' => 'Col Shared']);
    $business->members()->attach($w['carol']->id);
    $w['bob']->update(['is_visible' => false]);

    $this->actingAs($w['alice'])->get(route('businesses.show', $business))
        ->assertOk()->assertViewHas('collabStatus', null)
        ->assertSee('action="'.route('collabs.store', $w['carol']).'"', false)->assertSee('Collab with the owner')
        ->assertDontSee(route('collabs.store', $w['bob']), false);

    Collab::create(['sender_id' => $w['alice']->id, 'recipient_id' => $w['carol']->id, 'status' => 'pending']);

    $this->actingAs($w['alice'])->get(route('businesses.show', $business))
        ->assertOk()->assertViewHas('collabStatus', 'pending')->assertSee('Collab request sent')->assertDontSee('Collab with the owner');
});

test('current behaviour: a co-owner on their own shared business is offered a collab with the owner', function () {
    $w = colWorld();
    $business = Business::factory()->for($w['bob'])->approved()->create(['name' => 'Col Shared']);
    $business->members()->attach($w['carol']->id);

    $this->actingAs($w['carol'])->get(route('businesses.show', $business))
        ->assertOk()->assertViewHas('collabStatus', null)
        ->assertSee('Edit business')
        ->assertSee('action="'.route('collabs.store', $w['bob']).'"', false)->assertSee('Collab with the owner');
});

// --- Contact details and the collab ---

test('contact details follow what each person chose to share, whatever the collab status', function (string $status, bool $shared) {
    $w = colWorld();
    $w['bob']->update(['show_contact_details' => $shared]);
    $w['alice']->update(['show_contact_details' => $shared]);
    Collab::create(['sender_id' => $w['bob']->id, 'recipient_id' => $w['alice']->id, 'status' => $status]);

    $toAlice = $this->actingAs($w['alice'])->get(route('users.show', $w['bob']))->assertOk();
    $toBob = $this->actingAs($w['bob'])->get(route('users.show', $w['alice']))->assertOk();

    if ($shared) {
        $toAlice->assertSee('0812222')->assertDontSee('This person keeps their contact details private.');
        $toBob->assertSee('0812111');
    } else {
        $toAlice->assertDontSee('0812222')->assertSee('This person keeps their contact details private.');
        $toBob->assertDontSee('0812111');
    }
})->with([
    'pending, shared' => ['pending', true],
    'accepted, shared' => ['accepted', true],
    'accepted, private' => ['accepted', false],
    'declined, private' => ['rejected', false],
]);

test('accepting a request does not open private contact details', function () {
    $w = colWorld();
    $this->actingAs($w['alice'])->post(route('collabs.store', $w['bob']), collabPayload($w['alice']));

    $this->actingAs($w['bob'])->post(route('collabs.accept', Collab::sole()));

    $this->actingAs($w['alice'])->get(route('users.show', $w['bob']))->assertDontSee('0812222')->assertSee('Collaborating');
    expect(Message::where('recipient_id', $w['alice']->id)->sole()->body)
        ->toBe('Col Bob accepted your collab request. You are now collaborating.');
});

// --- Requests sent again ---

test('an earlier invitation follows a resend in the same direction and only invitations show the request', function () {
    $w = colWorld();
    $send = route('collabs.store', $w['bob']);
    $this->actingAs($w['alice'])->post($send, collabPayload($w['alice']))->assertSessionHas('success');

    $collab = Collab::sole();
    $first = Message::sole();
    expect($first->body)->toBe('Col Alice would like to collaborate with you.');

    $this->actingAs($w['bob'])->post(route('collabs.reject', $collab))->assertSessionHas('success');
    expect(Message::count())->toBe(2)->and(Message::where('type', 'collab_rejected')->count())->toBe(1);

    $this->actingAs($w['alice'])->post($send, collabPayload($w['alice']))->assertSessionHas('error');
    $collab->update(['rejected_at' => now()->subDays(2)]);
    $this->actingAs($w['alice'])->post($send, collabPayload($w['alice']))->assertSessionHas('success');
    expect(Collab::sole()->id)->toBe($collab->id)
        ->and(Message::where('type', 'collab_invite')->count())->toBe(2);

    $this->actingAs($w['bob'])->get(route('inbox.show', $first))->assertOk()->assertSee('Accept request');
    $this->post(route('collabs.accept', $collab))->assertSessionHas('success');
    $this->get(route('inbox.show', $first))->assertOk()->assertSee('You are collaborating with Col Alice.');

    $receipt = Message::where('type', 'collab_accepted')->sole();
    expect($receipt->subject)->toBe('Collab request accepted');
    $this->actingAs($w['alice'])->get(route('inbox.show', $receipt))->assertOk()
        ->assertViewHas('collab', null)->assertDontSee('This request is no longer active.');
});

// --- Profile and business request forms ---

test('both collab forms post to the same person and only the profile uses the small button', function () {
    $w = colWorld();
    $business = Business::factory()->for($w['bob'])->approved()->create();
    $this->actingAs($w['alice']);

    foreach ([
        [route('users.show', $w['bob']), 'btn btn-primary btn-sm', 'Send a collab request'],
        [route('businesses.show', $business), 'btn btn-primary', 'Collab with the owner'],
    ] as [$url, $classes, $label]) {
        $html = $this->get($url)->assertOk()->getContent();
        $form = '<form action="'.route('collabs.store', $w['bob']).'" method="POST" x-show="open" x-cloak class="space-y-3">';
        expect(substr_count($html, $form))->toBe(1);
        $contents = str($html)->after($form)->before('</form>')->toString();
        expect($contents)->toContain('name="_token"', 'Send request')
            ->and($html)->toContain('class="'.$classes.'">')->toContain($label);
    }
});
