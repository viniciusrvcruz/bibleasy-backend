<?php

declare(strict_types=1);

namespace App\Services\Chapter\DTOs;

class VerseReferenceResponseDTO
{
    public function __construct(
        public readonly string $slug,
        public readonly string $text,
    ) {}
}
