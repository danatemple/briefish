<?php

declare(strict_types=1);

namespace App\Tenancy;

use RuntimeException;

final class NoCurrentTenant extends RuntimeException
{
    public static function forConnection(string $connection): self
    {
        return new self("The [{$connection}] connection was used while no tenant is current.");
    }
}
