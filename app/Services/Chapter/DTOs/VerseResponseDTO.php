<?php

declare(strict_types=1);

namespace App\Services\Chapter\DTOs;

use Illuminate\Support\Collection;

readonly class VerseResponseDTO
{
    /**
     * @param  Collection<int, VerseTitleDTO>  $titles
     * @param  Collection<int, VerseReferenceResponseDTO>  $references
     */
    public function __construct(
        public int $number,
        public string $text,
        public Collection $titles,
        public Collection $references,
    ) {}
}
