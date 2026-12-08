<?php

declare(strict_types=1);

namespace App\Services\Version\DTOs;

use App\Enums\VersionTextSourceEnum;

readonly class VersionImportDTO
{
    /**
     * @param  array<int, FileDTO>  $files
     */
    public function __construct(
        public array $files,
        public string $adapterName,
        public string $versionAbbreviation,
        public string $versionName,
        public string $language,
        public ?string $copyright,
        public VersionTextSourceEnum $textSource,
        public ?string $externalVersionId = null,
        public ?int $cacheTtl = null,
    ) {}
}
