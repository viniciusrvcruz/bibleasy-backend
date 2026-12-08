<?php

declare(strict_types=1);

namespace App\Services\Chapter\DTOs;

use App\Enums\VerseTitlePositionEnum;
use App\Enums\VerseTitleTypeEnum;

readonly class VerseTitleDTO
{
    public function __construct(
        public string $text,
        public VerseTitleTypeEnum $type,
        public VerseTitlePositionEnum $position = VerseTitlePositionEnum::START,
        public ?string $slug = null,
    ) {}
}
