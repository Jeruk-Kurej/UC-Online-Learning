<?php

namespace App\Traits;

/**
 * wa.me chat link built from the model's whatsapp number (digits only), or null without a number.
 */
trait HasWhatsAppLink
{
    public function getWhatsappLinkAttribute(): ?string
    {
        $first = preg_split('~[/,;\r\n]~', $this->whatsapp ?? '', 2)[0];
        $digits = preg_replace('/\D/', '', $first);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (! str_starts_with(trim($first), '+')) {
            $digits = preg_replace('/^0?8/', '628', $digits);
        }

        $digits = preg_replace('/^6208/', '628', $digits);

        return $digits === '' ? null : 'https://wa.me/'.$digits;
    }
}
