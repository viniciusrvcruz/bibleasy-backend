<?php

declare(strict_types=1);

namespace App\Services\Version\DTOs;

use Illuminate\Support\Collection;

readonly class VersionDTO
{
    /**
     * @param  Collection<int, BookDTO>  $books
     */
    public function __construct(
        public Collection $books,
    ) {}
}
