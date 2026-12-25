<?php

declare(strict_types=1);

namespace App\Services\Chapter\DTOs;

use Illuminate\Support\Collection;

readonly class VerseResponseDTO
{
    /**
     * @param  Collection<int, VerseTitleDTO>  $titles
     * @param  Collection<int, VerseReferenceResponseDTO>  $references
     * @param  string|null  $prefix  Text shown before the verse number, such as an acrostic letter
     * @param  int|null  $numberEnd  Last verse when the version groups several into one block (e.g. 16 in "5-16")
     */
    public function __construct(
        public int $number,
        public string $text,
        public Collection $titles,
        public Collection $references,
        public ?string $prefix = null,
        public ?int $numberEnd = null,
    ) {}
}
