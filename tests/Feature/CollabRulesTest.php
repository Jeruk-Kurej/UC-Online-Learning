<?php

use App\Models\Business;
use App\Models\Collab;
use App\Models\Message;
use App\Models\User;

function rulesPair(): array
{
    $a = User::factory()->create(['name' => 'Rules Anna']);
    $b = User::factory()->create(['name' => 'Rules Budi']);

    return [$a, $b, collabPayload($a), collabPayload($b)];
}

test('a request needs one of the sender\'s own businesses', function () {
    [$a, $b] = rulesPair();
    $foreign = collabPayload($b);

    $this->actingAs($a)->post(route('collabs.store', $b), [])->assertSessionHasErrors('business_id');
    $this->actingAs($a)->post(route('collabs.store', $b), $foreign)->assertSessionHasErrors('business_id');
    expect(Collab::count())->toBe(0);
});

test('the request keeps the business and the optional message', function () {
    [$a, $b, $pay] = rulesPair();

    $this->actingAs($a)->post(route('collabs.store', $b), $pay + ['message' => 'Let us team up'])->assertSessionHas('success');

    expect(Collab::sole()->only(['business_id', 'message']))->toBe(['business_id' => $pay['business_id'], 'message' => 'Let us team up']);
    $this->actingAs($b)->get(route('inbox.show', Message::sole()))->assertSee('Let us team up')->assertSee($pay['business_id'] ? 'Business:' : '');
});

test('entrepreneurs and intrapreneurs can ask each other', function () {
    $a = User::factory()->create(['current_status' => 'entrepreneur']);
    $b = User::factory()->create(['current_status' => 'intrapreneur']);

    $this->actingAs($b)->post(route('collabs.store', $a), collabPayload($b))->assertSessionHas('success');
});

test('declining stores the reason and tells the sender, who waits 1, 3 and 7 days and then cannot ask again', function () {
    [$a, $b, $payA] = rulesPair();
    $this->actingAs($a)->post(route('collabs.store', $b), $payA);
    $collab = Collab::sole();

    $this->actingAs($b)->post(route('collabs.reject', $collab), ['reject_reason' => 'bad_timing', 'reject_note' => 'Next month'])->assertSessionHas('success');

    $note = Message::where('type', 'collab_rejected')->sole();
    expect($note->recipient_id)->toBe($a->id)
        ->and($note->body)->toContain('The timing is not right')->toContain('Next month')
        ->and($collab->fresh()->reject_count)->toBe(1);

    foreach ([[1, 'success'], [3, 'success'], [7, 'success']] as $i => [$days]) {
        $this->actingAs($a)->post(route('collabs.store', $b), $payA)->assertSessionHas('error');
        $this->travel($days)->days();
        $this->actingAs($a)->post(route('collabs.store', $b), $payA)->assertSessionHas('success');
        if ($i < 2) {
            $this->actingAs($b)->post(route('collabs.reject', Collab::sole()), ['reject_reason' => 'other']);
        }
    }

    $this->actingAs($b)->post(route('collabs.reject', Collab::sole()));
    $this->travel(30)->days();
    expect(Collab::sole()->reject_count)->toBe(4);
    $this->actingAs($a)->post(route('collabs.store', $b), $payA)->assertSessionHas('error');
});

test('an unknown decline reason is refused', function () {
    [$a, $b, $payA] = rulesPair();
    $this->actingAs($a)->post(route('collabs.store', $b), $payA);

    $this->actingAs($b)->post(route('collabs.reject', Collab::sole()), ['reject_reason' => 'nope'])->assertSessionHasErrors('reject_reason');
    expect(Collab::sole()->status)->toBe('pending');
});

test('the person who declined can ask back at once and the count starts over', function () {
    [$a, $b, $payA, $payB] = rulesPair();
    $this->actingAs($a)->post(route('collabs.store', $b), $payA);
    $this->actingAs($b)->post(route('collabs.reject', Collab::sole()));

    $this->actingAs($b)->post(route('collabs.store', $a), $payB)->assertSessionHas('success');

    expect(Collab::sole()->only(['sender_id', 'status', 'reject_count']))->toBe(['sender_id' => $b->id, 'status' => 'pending', 'reject_count' => 0]);
});

test('only the sender cancels, and only while pending; cancelling frees a new request', function () {
    [$a, $b, $payA] = rulesPair();
    $this->actingAs($a)->post(route('collabs.store', $b), $payA);
    $collab = Collab::sole();

    $this->actingAs($b)->post(route('collabs.cancel', $collab))->assertForbidden();
    $this->actingAs($a)->post(route('collabs.cancel', $collab))->assertSessionHas('success');
    expect($collab->fresh()->status)->toBe('cancelled');

    $this->actingAs($a)->post(route('collabs.cancel', $collab))->assertSessionHas('error');
    $this->travel(2)->days();
    $this->actingAs($a)->post(route('collabs.store', $b), $payA)->assertSessionHas('success');
});

test('either side ends a collaboration, the other is told, and asking again starts from zero', function () {
    [$a, $b, $payA] = rulesPair();
    $this->actingAs($a)->post(route('collabs.store', $b), $payA);
    $collab = Collab::sole();
    $this->actingAs($b)->post(route('collabs.accept', $collab));

    $stranger = User::factory()->create();
    $this->actingAs($stranger)->post(route('collabs.end', $collab))->assertForbidden();

    $this->actingAs($b)->post(route('collabs.end', $collab))->assertSessionHas('success');
    expect($collab->fresh()->status)->toBe('ended')
        ->and(Message::where('type', 'collab_ended')->sole()->recipient_id)->toBe($a->id);

    $this->actingAs($a)->post(route('collabs.end', $collab))->assertSessionHas('error');
    $this->actingAs($a)->post(route('collabs.store', $b), $payA)->assertSessionHas('success');
    expect($collab->fresh()->reject_count)->toBe(0);
});

test('a person without a public business can still ask, and a pending business cannot be put forward', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();

    $this->actingAs($a)->post(route('collabs.store', $b))->assertSessionHas('success');
    expect(Collab::sole()->business_id)->toBeNull();

    Collab::query()->delete();
    $pending = Business::factory()->for($a)->create(['approval_status' => 'pending']);
    $this->actingAs($a)->post(route('collabs.store', $b), ['business_id' => $pending->id])->assertSessionHasErrors('business_id');
});

test('a co-owner puts forward the shared business', function () {
    $owner = User::factory()->create();
    $co = User::factory()->create();
    $b = User::factory()->create();
    $shared = Business::factory()->for($owner)->approved()->create();
    $shared->members()->attach($co->id);

    $this->actingAs($co)->post(route('collabs.store', $b), [])->assertSessionHasErrors('business_id');
    $this->actingAs($co)->post(route('collabs.store', $b), ['business_id' => $shared->id])->assertSessionHas('success');
});

test('sending and cancelling over and over is held back for a day', function () {
    [$a, $b, $payA] = rulesPair();
    $this->actingAs($a)->post(route('collabs.store', $b), $payA)->assertSessionHas('success');
    $this->actingAs($a)->post(route('collabs.cancel', Collab::sole()));

    $this->actingAs($a)->post(route('collabs.store', $b), $payA)->assertSessionHas('error');
    expect(Message::where('type', 'collab_invite')->count())->toBe(1);

    $this->travel(2)->days();
    $this->actingAs($a)->post(route('collabs.store', $b), $payA)->assertSessionHas('success');
});

test('the decline message names the date the sender may ask again, not a relative time', function () {
    [$a, $b, $payA] = rulesPair();
    $this->actingAs($a)->post(route('collabs.store', $b), $payA);
    $this->actingAs($b)->post(route('collabs.reject', Collab::sole()));

    expect(Message::where('type', 'collab_rejected')->sole()->body)->toContain('You can ask again from '.now()->addDay()->setTimezone('Asia/Jakarta')->format('j M Y'))->toContain(' WIB');
});
