<?php

use App\Models\Business;
use App\Models\Collab;
use App\Models\Company;
use App\Models\Message;
use App\Models\User;

// --- What people read: why a page is not public, who someone is, how to reach them ---

function textBusiness(User $owner, string $status = 'approved', array $extra = []): Business
{
    return Business::factory()->for($owner)->create($extra + [
        'name' => 'Text Venture',
        'description' => 'Sells things.',
        'category_id' => jasaCategory()->id,
        'offering_type' => 'both',
        'is_visible' => $status === 'approved',
        'approval_status' => $status,
        'rejection_reason' => $status === 'need_revision' ? 'Add photos of your products.' : null,
    ]);
}

test('the owner reads why a business or work profile is not public yet; visitors never see the note', function () {
    $owner = User::factory()->create();

    $this->actingAs($owner)->get(route('businesses.show', textBusiness($owner, 'pending')))
        ->assertSee('Waiting for approval')->assertSee('Only you and the admin team can see this business.');
    $this->actingAs($owner)->get(route('businesses.show', textBusiness($owner, 'need_revision')))
        ->assertSee('Changes requested')->assertSee('Message from the admin team:')->assertSee('Add photos of your products.');

    $approved = textBusiness($owner);
    $this->actingAs($owner)->get(route('businesses.show', $approved))->assertDontSee('Waiting for approval')->assertDontSee('Only you and the admin team');
    auth()->logout();
    $this->get(route('businesses.show', $approved))->assertDontSee('Only you and the admin team');

    $company = Company::create(['user_id' => $owner->id, 'name' => 'Waiting Corp', 'position' => 'Lead', 'job_description' => 'Leads the team.', 'approval_status' => 'pending', 'is_visible' => true]);
    $this->actingAs($owner)->get('/business/'.$company->slug)->assertSee('Only you and the admin team can see this work profile.');
});

test('a business page says Business, people read Student or Alumni, company sizes read in English', function () {
    $owner = User::factory()->create(['student_status' => 'student aktif']);
    $legacy = textBusiness($owner, extra: ['type' => 'intrapreneur']);

    $this->get(route('businesses.show', $legacy))->assertSee('>Business</span>', false)->assertDontSee('Intrapreneur</span>', false)->assertSee('Student')->assertDontSee('Student aktif');
    $this->get('/'.$owner->slug)->assertSee('Status')->assertDontSee('Focus');

    $alumni = User::factory()->create(['student_status' => 'alumni']);
    $company = Company::factory()->for($alumni)->approved()->create(['name' => 'Size Corp', 'position' => 'Lead', 'job_description' => 'Leads the team.', 'company_scale' => 'Perusahaan swasta nasional']);
    $this->get('/business/'.$company->slug)->assertSee('Private company, national')->assertDontSee('Perusahaan swasta nasional')->assertSee('Alumni');
});

test('accepted connections see each other\'s contact details; others are told how to get them', function () {
    $private = User::factory()->create(['whatsapp' => '0812555', 'show_contact_details' => false]);
    $friend = User::factory()->create();
    $stranger = User::factory()->create();
    Collab::create(['sender_id' => $friend->id, 'recipient_id' => $private->id, 'status' => 'accepted']);

    $this->actingAs($friend)->get('/'.$private->slug)->assertSee('0812555');
    $this->actingAs($stranger)->get('/'.$private->slug)->assertDontSee('0812555')->assertSee('Once they accept a collab request from you, you can see them.');
    auth()->logout();
    $this->get('/'.$private->slug)->assertDontSee('0812555')->assertDontSee('Once they accept a collab request');
});

test('a collab request says what accepting shares and no longer shows the sender\'s email', function () {
    $sender = User::factory()->create(['name' => 'Sender Person', 'email' => 'sender@example.test']);
    $recipient = User::factory()->create();

    $this->actingAs($sender)->post(route('collabs.store', $recipient));
    $message = Message::where('recipient_id', $recipient->id)->firstOrFail();

    expect($message->subject)->toBe('Collab request from '.$sender->name);
    $this->actingAs($recipient)->get(route('inbox.show', $message))
        ->assertSeeText('If you accept, you and '.$sender->name.' can see each other\'s WhatsApp, email and LinkedIn.', false)
        ->assertDontSee('sender@example.test');
});

test('an owner whose business has no contact details is asked to add them; visitors are not', function () {
    $owner = User::factory()->create();
    $business = textBusiness($owner);

    $this->actingAs($owner)->get(route('businesses.show', $business))->assertSee('No contact details yet')->assertSee('Add contact details');
    auth()->logout();
    $this->get(route('businesses.show', $business))->assertDontSee('No contact details yet');

    $business->update(['whatsapp' => '0812999']);
    $this->actingAs($owner)->get(route('businesses.show', $business))->assertDontSee('No contact details yet');
});

test('a person with private contacts is told so on their own page instead of seeing them as if public', function () {
    $person = User::factory()->create(['whatsapp' => '0812777', 'show_contact_details' => false]);

    $this->actingAs($person)->get('/'.$person->slug)->assertDontSee('0812777')->assertSee('Your contact details are private')->assertSee('Change this in My profile');
});

test('a connection card shows the partner\'s contacts and links only a public business', function () {
    $me = User::factory()->create();
    $partner = User::factory()->create(['whatsapp' => '0812333', 'show_contact_details' => false, 'personal_email' => 'partner@example.test']);
    Collab::create(['sender_id' => $partner->id, 'recipient_id' => $me->id, 'status' => 'accepted']);
    textBusiness($partner, 'pending', ['name' => 'Waiting Venture']);

    $this->actingAs($me)->get(route('inbox.index'))
        ->assertSee('wa.me/62812333', false)->assertSee('mailto:partner@example.test', false)
        ->assertDontSee('Waiting Venture')->assertDontSee('keeps their contact details private');

    textBusiness($partner, 'approved', ['name' => 'Open Venture']);
    $this->actingAs($me)->get(route('inbox.index'))->assertSee('Open Venture');
});

test('profiles link the account email while accepted connections link the personal email', function () {
    $me = User::factory()->create();
    $partner = User::factory()->create([
        'email' => 'account@example.test',
        'personal_email' => 'personal@example.test',
        'show_contact_details' => false,
    ]);
    Collab::create(['sender_id' => $me->id, 'recipient_id' => $partner->id, 'status' => 'accepted']);

    $this->actingAs($me)->get(route('users.show', $partner))->assertOk()
        ->assertSee('mailto:account@example.test', false)
        ->assertDontSee('mailto:personal@example.test', false);
    $this->get(route('inbox.index'))->assertOk()
        ->assertSee('mailto:personal@example.test', false)
        ->assertDontSee('mailto:account@example.test', false);
});
