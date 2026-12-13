<?php

namespace App\Traits;

use Illuminate\Support\Arr;

/**
 * wa.me chat link built from the first number in the model's whatsapp field, or null without a number.
 * Local numbers get the country code 62; a number written with + or 00 keeps its own.
 */
trait HasWhatsAppLink
{
    public function getWhatsappLinkAttribute(): ?string
    {
        $number = Arr::first(preg_split('~[/,;\r\n]~', $this->whatsapp ?? ''), fn (string $part) => preg_match('/\d/', $part));
        if ($number === null) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $number);
        $hasCountryCode = str_contains($number, '+') || str_starts_with($digits, '00');
        $digits = preg_replace('/^00/', '', $digits);

        return 'https://wa.me/'.preg_replace($hasCountryCode ? '/^(62)?08/' : '/^(62)?0?8/', '628', $digits);
    }
}
