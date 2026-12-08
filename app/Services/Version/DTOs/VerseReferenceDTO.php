<?php

declare(strict_types=1);

namespace App\Services\Version\DTOs;

class VerseReferenceDTO
{
    public function __construct(
        public readonly string $slug,
        public readonly string $text,
    ) {}
}
