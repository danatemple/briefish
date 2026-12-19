<?php

declare(strict_types=1);

namespace Tests\Fixtures\Jobs;

use Spatie\Multitenancy\Jobs\NotTenantAware;

class RecordTenantAsLandlord extends RecordTenant implements NotTenantAware {}
