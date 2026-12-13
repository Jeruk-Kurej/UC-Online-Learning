<?php

use App\Models\Business;
use App\Models\Message;
use App\Models\Product;
use App\Models\Province;
use App\Models\User;

// --- Values the views read from the models instead of building them in Blade ---

test('initial and initials trim spaces and handle multibyte letters across models, thumbs and placeholders', function () {
    expect((new User(['name' => 'agus wijaya']))->initial)->toBe('A')
        ->and((new Business(['name' => 'eFishery']))->initial)->toBe('E')
        ->and((new User(['name' => '  élodie   clair  ']))->initial)->toBe('É')
        ->and((new User(['name' => '  élodie   clair  ']))->initials)->toBe('ÉC')
        ->and((new User(['name' => '   ']))->initial)->toBe('')
        ->and((new User(['name' => '   ']))->initials)->toBe('')
        ->and(rawurldecode((new User(['name' => '  élodie']))->profile_photo_url))->toContain('>É</text>')
        ->and(rawurldecode((new User(['name' => '   ']))->profile_photo_url))->toContain('>U</text>')
        ->and((string) $this->blade('<x-ui.thumb name="  élodie " />'))->toContain('>É<');
});

test('whatsapp link keeps only the digits of the number', function () {
    expect((new User(['whatsapp' => '+62 812-3456']))->whatsapp_link)->toBe('https://wa.me/628123456')
        ->and((new User)->whatsapp_link)->toBeNull();
});

test('linkedin url accepts a full link or a handle', function () {
    expect((new User(['linkedin' => 'budi']))->linkedin_url)->toBe('https://linkedin.com/in/budi')
        ->and((new User(['linkedin' => 'https://www.linkedin.com/in/budi']))->linkedin_url)->toBe('https://www.linkedin.com/in/budi');
});

test('contacts show when the person allows it or the viewer is an admin', function () {
    $user = new User(['email' => 'a@b.test', 'show_contact_details' => false]);
    $admin = new User(['role' => 'admin']);

    expect($user->hasContactDetails())->toBeTrue()
        ->and($user->contactsVisibleTo(null))->toBeFalse()
        ->and($user->contactsVisibleTo($admin))->toBeTrue()
        ->and((new User(['linkedin' => 'budi']))->hasContactDetails(withLinkedin: false))->toBeFalse();
});

test('the public status reads Student or Alumni', function () {
    expect((new User(['student_status' => 'alumni']))->display_status)->toBe('Alumni')
        ->and((new User(['student_status' => 'student non aktif']))->display_status)->toBe('Student')
        ->and((new User)->display_status)->toBe('Student');
});

test('business website labels', function () {
    $business = new Business(['website' => 'kopi.id']);

    expect($business->website_url)->toBe('https://kopi.id')
        ->and((new Business(['website' => 'https://kopi.id']))->website_label)->toBe('kopi.id');
});

test('review feedback shows only for rejected or revision items with a reason', function () {
    expect((new Business(['approval_status' => 'rejected', 'rejection_reason' => 'Blurry']))->hasReviewFeedback())->toBeTrue()
        ->and((new Business(['approval_status' => 'need_revision', 'rejection_reason' => null]))->hasReviewFeedback())->toBeFalse()
        ->and((new Business(['approval_status' => 'approved', 'rejection_reason' => 'Old']))->hasReviewFeedback())->toBeFalse();
});

test('message excerpt drops tags and shortens the body', function () {
    expect((new Message(['body' => '<b>Hi</b> '.str_repeat('a', 200)]))->excerpt)->toStartWith('Hi aaa')->toEndWith('...');
});

test('region names read in title case', function () {
    $province = new Province;
    $province->name = 'JAWA TIMUR';

    expect($province->display_name)->toBe('Jawa Timur');
});

test('navigation link marks the active section', function () {
    expect((string) $this->blade('<x-nav.link look="account" href="/inbox" :active="true">Inbox</x-nav.link>'))
        ->toContain('class="bg-brand-50 font-medium text-brand-900 block rounded-md px-3 py-3 text-base"');
    expect((string) $this->blade('<x-nav.link look="dropdown" href="/inbox">Inbox</x-nav.link>'))
        ->toContain('class="block px-4 py-2.5 text-base text-gray-800 hover:bg-brand-50 hover:text-brand-900"');
});

test('WhatsApp links use the first number and preserve the displayed value', function ($number, $digits) {
    $user = new User(['whatsapp' => $number]);
    $business = new Business(['whatsapp' => $number]);
    $link = 'https://wa.me/'.$digits;

    expect($user->whatsapp_link)->toBe($link)
        ->and($business->whatsapp_link)->toBe($link)
        ->and($business->whatsappLinkFor(new Product))->toStartWith($link.'?text=')
        ->and($user->whatsapp)->toBe($number)
        ->and($business->whatsapp)->toBe($number);
})->with([
    ['(0812) 34.5-6 / 999', '628123456'],
    ['812, 999', '62812'],
    ['620812;999', '62812'],
    ["0062812\n999", '62812'],
    ['00651234', '651234'],
    ['00812345', '812345'],
    ['+81 2345', '812345'],
    ['+65 1234', '651234'],
    ['021234', '021234'],
    ['+0812 345', '62812345'],
    ['+62 0812 345', '62812345'],
    ['Budi, 0812345', '62812345'],
    ['- / 0812345', '62812345'],
]);

test('WhatsApp without digits has no link or contact button', function () {
    $person = new User(['whatsapp' => 'none']);
    $business = new Business(['whatsapp' => 'none']);

    expect($person->whatsapp_link)->toBeNull()
        ->and($business->whatsappLinkFor(new Product))->toBeNull();

    $this->blade('<x-people.contact-links :person="$person" email="" />', compact('person'))->assertDontSee('WhatsApp');
});
