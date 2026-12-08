<?php

declare(strict_types=1);

namespace App\Services\Support\DTOs;

use App\Enums\Support\SupportTypeEnum;
use Illuminate\Http\UploadedFile;

readonly class SendSupportDTO
{
    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function __construct(
        public SupportTypeEnum $type,
        public string $description,
        public array $files,
        public string $userAgent,
        public string $ip,
        public ?string $email = null,
    ) {}
}
