<?php

declare(strict_types=1);

namespace App\Enums\Auth;

enum UserAuthProvider: string
{
    case GOOGLE = 'google';
}
