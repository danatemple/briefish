<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A request that is well formed but breaks a business rule, such as removing the last Tenant Admin.
 * The message is safe to show to the person who asked.
 */
final class ActionRefused extends RuntimeException {}
