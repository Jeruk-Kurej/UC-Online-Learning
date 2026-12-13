<?php

use App\Models\Business;
use App\Models\Collab;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// --- World ---

function offeringWorld(string $mode = 'both'): array
{
    Storage::fake('public');

    $owner = User::factory()->create();
    $business = Business::create([
        'user_id' => $owner->id,
        'name' => 'Offering Venture',
        'offering_type' => $mode,
        'approval_status' => 'approved',
        'is_visible' => true,
    ]);
    $product = Product::create(['business_id' => $business->id, 'type' => 'product', 'name' => 'Kopi', 'description' => 'Kopi susu']);
    $service = Product::create(['business_id' => $business->id, 'type' => 'service', 'name' => 'Desain', 'description' => 'Desain logo']);

    return compact('owner', 'business', 'product', 'service');
}

function offeringPayload(array $overrides = []): array
{
    return $overrides + ['name' => 'Baru', 'description' => 'Deskripsi baru', 'price_type' => 'fixed', 'price' => 15000];
}

// --- Mode checks ---

test('create form redirects with an error when the business does not offer that type', function (string $mode, string $route, string $error) {
    ['owner' => $owner, 'business' => $business] = offeringWorld($mode);

    $this->actingAs($owner)->get(route($route, $business))
        ->assertRedirect(route('businesses.show', $business))
        ->assertSessionHasErrors(['business_mode' => $error]);
})->with([
    'product form on a service business' => ['service', 'businesses.products.create', 'This business is not in Product mode.'],
    'service form on a product business' => ['product', 'businesses.services.create', 'This business is not in Service mode.'],
]);

test('create forms open when the business offers that type', function () {
    ['owner' => $owner, 'business' => $business] = offeringWorld('both');

    $this->actingAs($owner)->get(route('businesses.products.create', $business))->assertOk()->assertViewIs('offerings.form')->assertViewHas('type', 'product')->assertSee('Add a product');
    $this->actingAs($owner)->get(route('businesses.services.create', $business))->assertOk()->assertViewIs('offerings.form')->assertViewHas('type', 'service')->assertSee('Add a service');
});

// --- Edit views ---

test('edit forms receive the offering under its own variable name', function () {
    ['owner' => $owner, 'business' => $business, 'product' => $product, 'service' => $service] = offeringWorld();

    $this->actingAs($owner)->get(route('businesses.products.edit', [$business, $product]))
        ->assertOk()->assertViewIs('offerings.form')->assertViewHas('offering', fn ($p) => $p->is($product));
    $this->actingAs($owner)->get(route('businesses.services.edit', [$business, $service]))
        ->assertOk()->assertViewIs('offerings.form')->assertViewHas('offering', fn ($s) => $s->is($service));
});

// --- Type and ownership guards ---

test('a product cannot be reached through the service routes and the other way round', function () {
    ['owner' => $owner, 'business' => $business, 'product' => $product, 'service' => $service] = offeringWorld();

    $this->actingAs($owner)->get(route('businesses.services.edit', [$business, $product]))->assertNotFound();
    $this->actingAs($owner)->put(route('businesses.services.update', [$business, $product]), offeringPayload())->assertNotFound();
    $this->actingAs($owner)->delete(route('businesses.services.destroy', [$business, $product]))->assertNotFound();
    $this->actingAs($owner)->get(route('businesses.products.edit', [$business, $service]))->assertNotFound();
    $this->actingAs($owner)->put(route('businesses.products.update', [$business, $service]), offeringPayload())->assertNotFound();
    $this->actingAs($owner)->delete(route('businesses.products.destroy', [$business, $service]))->assertNotFound();
});

test('an offering of another business answers 404 for its owner', function () {
    ['owner' => $owner, 'business' => $business] = offeringWorld();
    $other = offeringWorld();

    $this->actingAs($owner)->get(route('businesses.products.edit', [$business, $other['product']]))->assertNotFound();
});

test('a non-owner gets 403 before validation or type checks', function () {
    ['business' => $business, 'product' => $product, 'service' => $service] = offeringWorld();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->post(route('businesses.products.store', $business), [])->assertForbidden();
    $this->actingAs($stranger)->put(route('businesses.services.update', [$business, $product]), [])->assertForbidden();
    $this->actingAs($stranger)->get(route('businesses.products.edit', [$business, $service]))->assertForbidden();
});

test('a team member and an admin can manage offerings', function () {
    ['business' => $business, 'product' => $product] = offeringWorld();
    $member = User::factory()->create();
    $business->members()->attach($member->id);
    $admin = User::factory()->admin()->create();

    $this->actingAs($member)->get(route('businesses.products.edit', [$business, $product]))->assertOk();
    $this->actingAs($admin)->get(route('businesses.products.edit', [$business, $product]))->assertOk();
});

// --- Validation ---

test('a service needs a photo when created, a product does not', function () {
    ['owner' => $owner, 'business' => $business] = offeringWorld();

    $this->actingAs($owner)->post(route('businesses.services.store', $business), offeringPayload())
        ->assertSessionHasErrors('photo');
    $this->actingAs($owner)->post(route('businesses.products.store', $business), offeringPayload())
        ->assertSessionHasNoErrors();
});

test('updating a service does not require a new photo', function () {
    ['owner' => $owner, 'business' => $business, 'service' => $service] = offeringWorld();

    $this->actingAs($owner)->put(route('businesses.services.update', [$business, $service]), offeringPayload(['name' => 'Desain Ulang']))
        ->assertSessionHasNoErrors();
    expect($service->fresh()->name)->toBe('Desain Ulang');
});

test('validation rules are the same for both types', function (string $store) {
    ['owner' => $owner, 'business' => $business] = offeringWorld();
    $photo = UploadedFile::fake()->image('a.jpg');

    $this->actingAs($owner)->post(route($store, $business), ['photo' => $photo])
        ->assertSessionHasErrors(['name', 'description', 'price_type']);
    $this->actingAs($owner)->post(route($store, $business), offeringPayload(['price' => null, 'photo' => $photo]))
        ->assertSessionHasErrors('price');
    $this->actingAs($owner)->post(route($store, $business), offeringPayload(['price_type' => 'negotiable', 'price' => -1, 'photo' => $photo]))
        ->assertSessionHasErrors('price');
    $this->actingAs($owner)->post(route($store, $business), offeringPayload(['price_type' => 'customize', 'price' => null, 'photo' => $photo]))
        ->assertSessionHasNoErrors();
    $this->actingAs($owner)->post(route($store, $business), offeringPayload(['price_type' => 'free', 'photo' => $photo]))
        ->assertSessionHasErrors('price_type');
})->with(['businesses.products.store', 'businesses.services.store']);

// --- Results ---

test('store saves the type, the photo folder and shows the right message', function (string $route, string $type, string $folder, string $word) {
    ['owner' => $owner, 'business' => $business] = offeringWorld();

    $this->actingAs($owner)->post(route($route, $business), offeringPayload([
        'name' => 'Item Baru',
        'photo' => UploadedFile::fake()->image('item.jpg'),
        'photo_caption' => 'Caption',
    ]))
        ->assertRedirect(route('businesses.show', $business))
        ->assertSessionHas('success', "Success! The {$word} 'Item Baru' has been added.");

    $saved = Product::where('name', 'Item Baru')->firstOrFail();
    expect($saved->type)->toBe($type)
        ->and($saved->business_id)->toBe($business->id)
        ->and($saved->photo_caption)->toBe('Caption')
        ->and($saved->getRawOriginal('photo_url'))->toStartWith('/storage/'.$folder.'/');
    Storage::disk('public')->assertExists(Str::after($saved->getRawOriginal('photo_url'), '/storage/'));
})->with([
    'product' => ['businesses.products.store', 'product', 'products', 'product'],
    'service' => ['businesses.services.store', 'service', 'services', 'service'],
]);

test('update and destroy show the right messages', function (string $kind) {
    $world = offeringWorld();
    $item = $world[$kind];
    $base = $kind === 'product' ? 'businesses.products' : 'businesses.services';

    $this->actingAs($world['owner'])->put(route("{$base}.update", [$world['business'], $item]), offeringPayload(['name' => 'Ganti']))
        ->assertSessionHas('success', "Success! The {$kind} 'Ganti' has been updated.");
    $this->actingAs($world['owner'])->delete(route("{$base}.destroy", [$world['business'], $item]))
        ->assertRedirect(route('businesses.show', $world['business']))
        ->assertSessionHas('success', "Success! The {$kind} 'Ganti' has been removed.");
    expect(Product::find($item->id))->toBeNull();
})->with(['product', 'service']);

test('a new photo replaces the stored path on update', function (string $kind, string $folder) {
    $world = offeringWorld();
    $base = $kind === 'product' ? 'businesses.products' : 'businesses.services';

    $this->actingAs($world['owner'])->put(route("{$base}.update", [$world['business'], $world[$kind]]), offeringPayload([
        'photo' => UploadedFile::fake()->image('new.jpg'),
    ]))->assertSessionHasNoErrors();

    expect($world[$kind]->fresh()->getRawOriginal('photo_url'))->toStartWith('/storage/'.$folder.'/');
})->with([['product', 'products'], ['service', 'services']]);

// --- Price shown on the business page ---

test('an offering shows a number only for fixed or negotiable prices', function () {
    $price = fn (array $attributes) => new Product($attributes);

    expect($price(['price' => '15000', 'price_type' => 'fixed']))
        ->shows_price->toBeTrue()
        ->formatted_price->toBe('15.000')
        ->price_type_label->toBe('Fixed price');
    expect($price(['price' => '2500000', 'price_type' => 'negotiable']))
        ->formatted_price->toBe('2.500.000')
        ->price_type_label->toBe('Negotiable');
    expect($price(['price' => '15000', 'price_type' => 'customize']))
        ->shows_price->toBeFalse()
        ->formatted_price->toBeNull()
        ->price_text->toBe('Price depends on the order')
        ->price_type_label->toBeNull();
    expect($price(['price' => null, 'price_type' => 'unspecified']))
        ->shows_price->toBeFalse()
        ->price_text->toBe('Ask for the price')
        ->has_photo->toBeFalse();
});

test('detailPayload builds the dialog fields with and without photo, price and WhatsApp', function () {
    $owner = User::factory()->create();
    $withWhatsapp = Business::factory()->for($owner)->approved()->create(['whatsapp' => '08123456789']);
    $withoutWhatsapp = Business::factory()->for($owner)->approved()->create(['whatsapp' => null]);

    $product = Product::create([
        'business_id' => $withWhatsapp->id,
        'type' => 'product',
        'name' => 'Kopi Susu',
        'description' => 'Fresh brew',
        'price' => 25000,
        'price_type' => 'fixed',
        'photo_url' => 'https://example.test/kopi.jpg',
        'photo_caption' => 'Iced cup',
    ]);

    $service = Product::create([
        'business_id' => $withoutWhatsapp->id,
        'type' => 'service',
        'name' => 'Branding',
        'description' => 'Logo & identity',
        'price' => null,
        'price_type' => 'customize',
        'photo_url' => null,
        'photo_caption' => null,
    ]);

    expect($product->detailPayload($withWhatsapp))->toBe([
        'name' => 'Kopi Susu',
        'description' => 'Fresh brew',
        'price' => $product->price,
        'price_type' => 'fixed',
        'photo_url' => 'https://example.test/kopi.jpg',
        'photo_caption' => 'Iced cup',
        'formatted_price' => '25.000',
        'price_text' => 'Ask for the price',
        'price_type_label' => 'Fixed price',
        'whatsapp_link' => $withWhatsapp->whatsappLinkFor($product),
        'type' => 'product',
    ]);

    expect($service->detailPayload($withoutWhatsapp))->toBe([
        'name' => 'Branding',
        'description' => 'Logo & identity',
        'price' => null,
        'price_type' => 'customize',
        'photo_url' => null,
        'photo_caption' => null,
        'formatted_price' => null,
        'price_text' => 'Price depends on the order',
        'price_type_label' => null,
        'whatsapp_link' => null,
        'type' => 'service',
    ]);
});

test('an offering links to the WhatsApp of the owner only for people who may see their contact details', function () {
    $owner = User::factory()->create(['whatsapp' => '0812777', 'show_contact_details' => false]);
    $partner = User::factory()->create();
    Collab::create(['sender_id' => $partner->id, 'recipient_id' => $owner->id, 'status' => 'accepted']);
    $business = Business::factory()->for($owner)->approved()->create(['whatsapp' => null]);
    foreach (['Kopi', 'Teh'] as $name) {
        Product::create(['business_id' => $business->id, 'type' => 'product', 'name' => $name, 'description' => 'Fresh']);
    }
    $page = route('businesses.show', $business);

    $this->get($page)->assertOk()->assertSee('Kopi')->assertDontSee('62812777');
    $this->actingAs(User::factory()->create())->get($page)->assertOk()->assertDontSee('62812777');
    $this->actingAs($partner)->get($page)->assertOk()->assertDontSee('62812777');
    $this->actingAs(User::factory()->admin()->create())->get($page)->assertOk()->assertSee('62812777');

    $owner->update(['show_contact_details' => true]);
    auth()->logout();
    $this->get($page)->assertOk()->assertSee('62812777');
});
