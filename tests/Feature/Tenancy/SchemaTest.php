<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

it('C2: has no tenant_id column in any tenant table', function (string $subdomain) {
    $columns = inTenant($subdomain, fn () => DB::connection('tenant')->select(
        "select table_name from information_schema.columns where table_schema = 'public' and column_name = 'tenant_id'"
    ));

    expect($columns)->toBe([]);
})->with(['acme', 'zenith']);
