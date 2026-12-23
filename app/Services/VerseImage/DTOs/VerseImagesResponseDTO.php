<?php

declare(strict_types=1);

namespace App\Services\VerseImage\DTOs;

use Illuminate\Support\Collection;

readonly class VerseImagesResponseDTO
{
    /**
     * @param  Collection<int, VerseImageDTO>  $images
     * @param  int|null  $maxAge  null means the response must not be stored.
     */
    public function __construct(
        public Collection $images,
        public ?int $maxAge = null,
    ) {}

    public static function uncacheableEmpty(): self
    {
        return new self(images: collect());
    }
}
