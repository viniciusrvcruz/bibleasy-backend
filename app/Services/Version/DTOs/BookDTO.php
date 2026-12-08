<?php

declare(strict_types=1);

namespace App\Services\Version\DTOs;

use App\Enums\BookAbbreviationEnum;
use Illuminate\Support\Collection;

readonly class BookDTO
{
    /**
     * @param  Collection<int, ChapterDTO>  $chapters
     */
    public function __construct(
        public string $name,
        public BookAbbreviationEnum $abbreviation,
        public Collection $chapters,
    ) {}
}
