<?php

declare(strict_types=1);

use Spatie\Multitenancy\Models\Concerns\UsesLandlordConnection;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

it('C1: every model declares the landlord or the tenant connection', function () {
    $models = collect(glob(app_path('Models/*.php')) ?: [])
        ->map(fn (string $path): string => 'App\\Models\\'.basename($path, '.php'));

    expect($models)->not->toBeEmpty();

    foreach ($models as $model) {
        $traits = class_uses_recursive($model);

        expect(isset($traits[UsesLandlordConnection::class]) || isset($traits[UsesTenantConnection::class]))
            ->toBeTrue("{$model} must use UsesLandlordConnection or UsesTenantConnection");
    }
});
