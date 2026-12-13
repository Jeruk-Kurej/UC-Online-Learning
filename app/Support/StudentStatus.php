<?php

namespace App\Support;

final class StudentStatus
{
    public const LABELS = [
        'active' => 'Student, active',
        'inactive' => 'Student, inactive',
        'cuti' => 'Student, on leave',
        'alumni' => 'Alumni',
    ];

    private const LEGACY = [
        'student aktif' => 'active',
        'student non aktif' => 'inactive',
        'student cuti' => 'cuti',
        'alumni aktif' => 'alumni',
        'alumni non aktif' => 'alumni',
        'alumni cuti' => 'alumni',
    ];

    public static function canonical(?string $stored): ?string
    {
        return self::LEGACY[$stored] ?? $stored;
    }

    public static function storedValues(string $value): array
    {
        return [$value, ...array_keys(self::LEGACY, $value, true)];
    }

    public static function label(?string $stored): string
    {
        return self::LABELS[self::canonical($stored)] ?? '';
    }
}
