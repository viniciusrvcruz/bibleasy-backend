<?php

declare(strict_types=1);

namespace App\Services\VerseImage\DTOs;

readonly class VerseImageDTO
{
    public function __construct(
        public string $id,
        public string $passageId,
        public string $thumbUrl,
        public string $cardUrl,
        public string $fullUrl,
        public int $width,
        public int $height,
        public float $aspectRatio,
        public ?string $attribution = null,
    ) {}
}
