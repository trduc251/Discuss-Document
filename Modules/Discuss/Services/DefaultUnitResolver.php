<?php

namespace Modules\Discuss\Services;

use App\Models\User;
use Modules\Discuss\Contracts\DiscussUnitResolver;

final class DefaultUnitResolver implements DiscussUnitResolver
{
    public function resolveUnitKey(int $userId): ?string
    {
        $user = User::query()->find($userId);
        if (! $user) {
            return null;
        }
        $unit = $user->getAttribute('unit_key');

        return is_string($unit) && trim($unit) !== '' ? trim($unit) : null;
    }
}
