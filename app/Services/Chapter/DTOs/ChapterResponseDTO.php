<?php

declare(strict_types=1);

namespace App\Services\Chapter\DTOs;

use App\Enums\BookAbbreviationEnum;
use Illuminate\Support\Collection;

readonly class ChapterResponseDTO
{
    /**
     * @param  Collection<int, VerseResponseDTO>  $verses
     */
    public function __construct(
        public int $number,
        public string $bookName,
        public BookAbbreviationEnum $bookAbbreviation,
        public Collection $verses,
        public ?ChapterTrackingDTO $tracking = null,
    ) {}
}
