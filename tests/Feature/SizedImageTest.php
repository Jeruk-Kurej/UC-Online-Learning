<?php

use App\Models\Business;
use App\Models\Product;
use App\Support\SizedImage;
use Illuminate\Support\Facades\Blade;

it('adds a width limit to Cloudinary addresses', function (string $url, string $expected) {
    expect(SizedImage::url($url, 240))->toBe($expected);
})->with([
    'with version' => ['https://res.cloudinary.com/demo/image/upload/v1/uco/logo.png', 'https://res.cloudinary.com/demo/image/upload/c_limit,w_240,f_auto,q_auto/v1/uco/logo.png'],
    'without version' => ['https://res.cloudinary.com/demo/image/upload/p.jpg', 'https://res.cloudinary.com/demo/image/upload/c_limit,w_240,f_auto,q_auto/p.jpg'],
]);

it('sets the size of Google Drive thumbnails', function () {
    expect(SizedImage::url('https://drive.google.com/thumbnail?id=abc&sz=w1000', 240))->toBe('https://drive.google.com/thumbnail?id=abc&sz=w240')
        ->and(SizedImage::url('https://drive.google.com/thumbnail?sz=w1000&id=abc', 800))->toBe('https://drive.google.com/thumbnail?sz=w800&id=abc');
});

it('leaves every other address as it is', function (?string $url) {
    expect(SizedImage::url($url, 240))->toBe($url);
})->with([
    'empty' => [null],
    'blank' => [''],
    'svg' => ['https://res.cloudinary.com/demo/image/upload/v1/logo.svg'],
    'data' => ['data:image/png;base64,AAAA'],
    'local' => ['/storage/uco/logo.png'],
    'other site' => ['https://example.com/logo.png'],
    'other site with an upload path' => ['https://example.com/image/upload/logo.png'],
    'already transformed' => ['https://res.cloudinary.com/demo/image/upload/c_fill,w_100/v1/logo.png'],
    'drive file' => ['https://drive.google.com/uc?export=view&id=abc'],
]);

it('shows small pictures on a business page but keeps the original in the detail dialog data', function () {
    $original = 'https://res.cloudinary.com/demo/image/upload/v1/uco/logo.png';
    $photo = 'https://res.cloudinary.com/demo/image/upload/v1/uco/kopi.jpg';
    $business = Business::factory()->approved()->create(['logo_url' => $original]);
    Product::create(['business_id' => $business->id, 'type' => 'product', 'name' => 'Kopi', 'price_type' => 'fixed', 'price' => 1000, 'photo_url' => $photo]);

    $html = test()->get(route('businesses.show', $business))->assertOk()->getContent();

    expect($html)->toContain('image/upload/c_limit,w_240,f_auto,q_auto/v1/uco/logo.png')
        ->and($html)->toContain('image/upload/c_limit,w_800,f_auto,q_auto/v1/uco/kopi.jpg')
        ->and(str_replace(['\\u0022', '\\'], ['"', ''], $html))->toContain('"photo_url":"'.$photo.'"');
});

it('shows a logo at 240 pixels', function () {
    $html = Blade::render('<x-ui.thumb src="https://res.cloudinary.com/demo/image/upload/v1/uco/logo.png" name="Budi" />');

    expect($html)->toContain('image/upload/c_limit,w_240,f_auto,q_auto/v1/uco/logo.png');
});
