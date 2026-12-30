<?php

declare(strict_types=1);

namespace App\Services\Version\Adapters\Usfm;

use App\Exceptions\Version\VersionImportException;

/**
 * Regex replacements that fail the import when the regex engine gives up,
 * instead of returning null like the native functions
 */
class UsfmRegex
{
    public static function replace(string $pattern, string $replacement, string $text): string
    {
        return preg_replace($pattern, $replacement, $text) ?? self::fail();
    }

    /**
     * @param  callable(array<array-key, string>): string  $callback
     */
    public static function replaceCallback(string $pattern, callable $callback, string $text): string
    {
        return preg_replace_callback($pattern, $callback, $text) ?? self::fail();
    }

    private static function fail(): never
    {
        throw new VersionImportException('invalid_usfm_text', 'Could not process USFM text: '.preg_last_error_msg());
    }
}
