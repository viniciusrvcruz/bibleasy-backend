<?php

declare(strict_types=1);

namespace App\Services\Version\DTOs;

use Illuminate\Support\Collection;

readonly class VerseDTO
{
    /**
     * @param  Collection<int, VerseReferenceDTO>  $references
     */
    public function __construct(
        public int $number,
        public string $text,
        public Collection $references = new Collection,
    ) {}
}
