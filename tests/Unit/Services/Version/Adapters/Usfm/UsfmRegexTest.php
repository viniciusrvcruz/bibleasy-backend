<?php

declare(strict_types=1);

use App\Exceptions\Version\VersionImportException;
use App\Services\Version\Adapters\Usfm\UsfmRegex;

describe('UsfmRegex', function () {
    // Invalid UTF-8 with the "u" flag is a deterministic way to make the regex engine fail.
    it('fails the import when a replacement cannot be processed', function () {
        UsfmRegex::replace('/./u', '', "\xFF");
    })->throws(VersionImportException::class, 'Could not process USFM text');

    it('fails the import when a callback replacement cannot be processed', function () {
        UsfmRegex::replaceCallback('/./u', fn (array $match) => $match[0], "\xFF");
    })->throws(VersionImportException::class, 'Could not process USFM text');
});
