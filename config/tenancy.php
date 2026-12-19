<?php

declare(strict_types=1);

return [

    // Prepended to every tenant database name, so dev, test processes and e2e lanes
    // can each keep their own set of tenant databases on one Postgres server.
    'database_prefix' => env('TENANT_DATABASE_PREFIX', ''),

    'reserved_subdomains' => [
        'www', 'app', 'api', 'admin', 'mail', 'static', 'assets', 'system', 'template',
    ],

];
