<?php

declare(strict_types=1);

namespace App\Services\Chapter\DTOs;

use App\Enums\ChapterTrackingProviderEnum;

readonly class ChapterTrackingDTO
{
    public function __construct(
        public ChapterTrackingProviderEnum $provider,
        public string $token,
    ) {}
}
