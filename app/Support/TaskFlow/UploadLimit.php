<?php

namespace App\Support\TaskFlow;

/**
 * The largest upload this install accepts: the app's own limit, lowered to
 * PHP's upload_max_filesize and post_max_size when the host sets them lower.
 * Shared hosts often allow only 2 MB, and the form says so up front instead
 * of failing after the upload.
 */
class UploadLimit
{
    public static function kilobytes(): int
    {
        $limits = [(int) config('starter.uploads.max_kilobytes')];
        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $bytes = self::bytes((string) ini_get($key));
            if ($bytes > 0) {
                $limits[] = intdiv($bytes, 1024);
            }
        }

        return max(1, min($limits));
    }

    public static function label(): string
    {
        $kb = self::kilobytes();

        return $kb >= 1024 ? rtrim(rtrim(number_format($kb / 1024, 1), '0'), '.').' MB' : $kb.' KB';
    }

    /** "2M" → 2097152. 0 or empty means no limit. */
    public static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '0' || $value === '-1') {
            return 0;
        }
        $number = (float) $value;

        return (int) match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
