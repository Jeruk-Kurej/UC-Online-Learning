<?php

namespace App\Support;

class UserFiles
{
    /**
     * Activity imports can still contain delimited links. Their original keys survive until display or save.
     */
    public static function activities(?string $value): array
    {
        if (! $value) {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : self::splitLinks($value);
    }

    public static function splitLinks(?string $value): array
    {
        return $value ? array_filter(array_map('trim', preg_split('/[;,]+/', $value))) : [];
    }

    public static function editable(array $urls): array
    {
        return array_map(self::describeUploadedFile(...), array_values($urls));
    }

    // --- A stored file as the upload lists of the profile forms show it: its address, an image preview when there is one, and its name ---

    private static function describeUploadedFile(string $url): array
    {
        $name = basename(parse_url($url, PHP_URL_PATH) ?? $url);
        $previewUrl = null;

        if (GoogleDrive::isDriveUrl($url)) {
            $id = GoogleDrive::fileId($url);
            $previewUrl = $id ? GoogleDrive::thumbnailUrl($id, 'w400') : null;
        } elseif (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
            $previewUrl = $url;
        }

        return ['url' => $url, 'previewUrl' => $previewUrl, 'name' => $name];
    }

    public static function gallery(array $urls): array
    {
        return collect($urls)->map(function ($url) {
            $id = GoogleDrive::isDriveUrl($url) ? GoogleDrive::fileId($url) : null;

            return $id ? GoogleDrive::viewUrl($id) : $url;
        })->values()->all();
    }

    // --- How a certification link is previewed: Drive and PDF files as documents, Cloudinary PDFs as their JPG rendering ---

    public static function certificate(string $url): array
    {
        $file = ['originalUrl' => $url, 'previewUrl' => $url, 'isPdf' => false, 'isImage' => false, 'isGoogleDrive' => false, 'driveId' => null];

        if (GoogleDrive::isDriveUrl($url)) {
            $file['isGoogleDrive'] = true;
            if ($id = GoogleDrive::fileId($url)) {
                $file['driveId'] = $id;
                $file['previewUrl'] = GoogleDrive::previewUrl($id);
            }
            $file['isPdf'] = true;

            return $file;
        }

        $extension = strtolower(pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        if ($extension === 'pdf') {
            $file['isPdf'] = true;
        } elseif (in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'])) {
            $file['isImage'] = true;
        } elseif (str_contains(strtolower($url), '.pdf')) {
            $file['isPdf'] = true;
        } else {
            $file['isImage'] = true;
        }

        if ($file['isPdf'] && str_contains($url, 'cloudinary.com')) {
            $file['isPdf'] = false;
            $file['isImage'] = true;
            $file['previewUrl'] = preg_replace('/\.pdf$/i', '.jpg', $url);
        }

        return $file;
    }
}
