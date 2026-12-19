<?php

declare(strict_types=1);

use App\Models\User;
use Spatie\Multitenancy\Models\Concerns\UsesLandlordConnection;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/** @return list<class-string> */
function appModels(): array
{
    return array_map(
        fn (string $path): string => 'App\\Models\\'.basename($path, '.php'),
        glob(app_path('Models/*.php')) ?: [],
    );
}

it('C1: every model declares the landlord or the tenant connection', function () {
    expect(appModels())->not->toBeEmpty();

    foreach (appModels() as $model) {
        $traits = class_uses_recursive($model);

        expect(isset($traits[UsesLandlordConnection::class]) || isset($traits[UsesTenantConnection::class]))
            ->toBeTrue("{$model} must use UsesLandlordConnection or UsesTenantConnection");
    }
});

it('keeps tenant models from referring to the landlord User', function () {
    $tenantModels = array_values(array_filter(
        appModels(),
        fn (string $model): bool => isset(class_uses_recursive($model)[UsesTenantConnection::class]),
    ));

    expect($tenantModels)->not->toBeEmpty()
        ->and($tenantModels)->not->toUse(User::class);
});
