<?php

declare(strict_types=1);

namespace App\Enums;

enum LoginMethod: string
{
    case Code = 'code';
    case Password = 'password';
    case Impersonation = 'impersonation';
}
