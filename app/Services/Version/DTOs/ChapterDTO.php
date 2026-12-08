<?php

declare(strict_types=1);

namespace App\Services\Version\DTOs;

use Illuminate\Support\Collection;

readonly class ChapterDTO
{
    /**
     * @param  Collection<int, VerseDTO>  $verses
     */
    public function __construct(
        public int $number,
        public Collection $verses,
    ) {}
}
