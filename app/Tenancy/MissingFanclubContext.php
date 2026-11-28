<?php

namespace App\Tenancy;

use LogicException;

/**
 * Thrown when tenant-scoped data is accessed without a fanclub context,
 * or when a write would cross fanclub boundaries. Fail closed by design.
 */
class MissingFanclubContext extends LogicException {}
