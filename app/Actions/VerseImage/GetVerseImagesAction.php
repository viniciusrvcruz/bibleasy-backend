<?php

declare(strict_types=1);

namespace App\Actions\VerseImage;

use App\Enums\VersionLanguageEnum;
use App\Services\VerseImage\DTOs\VerseImagesResponseDTO;
use App\Services\VerseImage\Interfaces\VerseImageProviderInterface;

class GetVerseImagesAction
{
    public function __construct(
        private readonly VerseImageProviderInterface $provider,
    ) {}

    public function execute(string $passage, VersionLanguageEnum $language): VerseImagesResponseDTO
    {
        return $this->provider->getImages($passage, $language);
    }
}
