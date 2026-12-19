<?php

declare(strict_types=1);

namespace App\Tenancy;

interface TenantDatabaseCreator
{
    public function exists(string $database): bool;

    public function create(string $database): void;

    public function drop(string $database): void;
}
