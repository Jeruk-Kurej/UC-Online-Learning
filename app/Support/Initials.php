<?php

namespace App\Support;

class Initials
{
    public static function first(?string $name, string $fallback = ''): string
    {
        $letter = mb_strtoupper(mb_substr(trim((string) $name), 0, 1));

        return $letter !== '' ? $letter : $fallback;
    }

    public static function pair(?string $name): string
    {
        $words = preg_split('/\s+/u', trim((string) $name), 3) ?: [];

        return self::first($words[0] ?? '').self::first($words[1] ?? '');
    }
}
