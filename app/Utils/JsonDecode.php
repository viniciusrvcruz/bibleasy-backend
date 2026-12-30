<?php

declare(strict_types=1);

namespace App\Utils;

use Illuminate\Support\Str;

/**
 * JSON decode utility with UTF-8 BOM stripping.
 */
class JsonDecode
{
    /**
     * Decode JSON string to array, stripping UTF-8 BOM if present.
     * Returns null when content is not valid JSON.
     *
     * @return array<array-key, mixed>|null
     */
    public static function toArray(string $content): ?array
    {
        $decoded = json_decode(Str::chopStart($content, "\u{FEFF}"), true, 512);

        return is_array($decoded) ? $decoded : null;
    }
}
