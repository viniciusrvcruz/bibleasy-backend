<?php

declare(strict_types=1);

namespace App\Services\Chapter\DTOs;

readonly class VerseReferenceResponseDTO
{
    public function __construct(
        public string $slug,
        public string $text,
    ) {}
}
