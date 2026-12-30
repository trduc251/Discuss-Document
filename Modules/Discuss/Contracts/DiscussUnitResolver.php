<?php

namespace Modules\Discuss\Contracts;

/**
 * Resolves the organizational unit key for a user.
 * Returns null in single-unit deployments (ERP.Core default).
 */
interface DiscussUnitResolver
{
    public function resolveUnitKey(int $userId): ?string;
}
