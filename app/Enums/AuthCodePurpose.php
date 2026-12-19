<?php

declare(strict_types=1);

namespace App\Enums;

enum AuthCodePurpose: string
{
    case Login = 'login';
    case PasswordReset = 'password_reset';
    case Signup = 'signup';
}
