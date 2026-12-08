<?php

declare(strict_types=1);

namespace App\Services\Version\DTOs;

readonly class VerseReferenceDTO
{
    public function __construct(
        public string $slug,
        public string $text,
    ) {}
}
