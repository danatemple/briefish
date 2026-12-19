<?php

declare(strict_types=1);

namespace App\Enums;

enum MemberKind: string
{
    case Person = 'person';
    case Superuser = 'superuser';
}
