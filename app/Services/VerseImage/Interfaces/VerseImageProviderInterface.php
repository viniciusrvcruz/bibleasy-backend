<?php

declare(strict_types=1);

namespace App\Services\VerseImage\Interfaces;

use App\Enums\VersionLanguageEnum;
use App\Services\VerseImage\DTOs\VerseImagesResponseDTO;

interface VerseImageProviderInterface
{
    public function getImages(string $passage, VersionLanguageEnum $language): VerseImagesResponseDTO;
}
