<?php

declare(strict_types=1);

namespace App\Enums\Support;

enum SupportTypeEnum: string
{
    case BUG = 'bug';
    case FEATURE = 'feature';
    case QUESTION = 'question';
    case OTHER = 'other';
}
