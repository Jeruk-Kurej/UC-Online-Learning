<?php

namespace App\Support;

/**
 * Smaller copy of a stored picture, for display only: never save the result, because deleting a picture reads the file name from the original address.
 */
final class SizedImage
{
    public static function url(?string $url, int $width): ?string
    {
        if (! $url) {
            return $url;
        }

        if (parse_url($url, PHP_URL_HOST) === 'res.cloudinary.com' && str_contains($url, '/image/upload/')) {
            return self::cloudinary($url, $width);
        }

        if (str_contains($url, 'drive.google.com/thumbnail')) {
            return preg_replace('/([?&])sz=[^&]*/', '${1}sz=w'.$width, $url, 1);
        }

        return $url;
    }

    private static function cloudinary(string $url, int $width): string
    {
        [$head, $tail] = explode('/image/upload/', $url, 2);

        // A first segment made of key_value pairs (c_fill,w_100) is a transformation already.
        $isTransformed = preg_match('/^[a-z]{1,3}_[^\/,]+(?:,[a-z]{1,3}_[^\/,]+)*\//', $tail);

        if ($isTransformed || preg_match('/\.svg(?:\?|$)/i', $url)) {
            return $url;
        }

        return "{$head}/image/upload/c_limit,w_{$width},f_auto,q_auto/{$tail}";
    }
}
