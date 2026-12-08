<?php

declare(strict_types=1);

namespace App\Enums;

enum VersionTextSourceEnum: string
{
    case DATABASE = 'database';
    case API_BIBLE = 'api_bible';
}
