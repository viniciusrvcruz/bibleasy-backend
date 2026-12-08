<?php

declare(strict_types=1);

namespace App\Services\Version\DTOs;

readonly class FileDTO
{
    public function __construct(
        public string $content,
        public string $fileName,
        public string $extension,
    ) {}
}
