<?php

declare(strict_types=1);

namespace App\Support\Rbac\Policies;

use App\Models\User;

/**
 * Base class for every domain policy. Authorisation is deny-by-default: a method
 * returns true only when the actor explicitly holds the required permission.
 * The super-admin override lives in a single Gate::before (see
 * PlatformServiceProvider), so it is never re-implemented per policy.
 *
 * Domain policies extend this and express each ability as a permission check,
 * e.g. `return $this->permits($user, Permissions::SCHOOLS_MANAGE);`.
 */
abstract class BasePolicy
{
    /**
     * The only sanctioned way a policy grants access: the user's roles must
     * hold the permission. Returns false for everything else.
     */
    protected function permits(User $user, string $permission): bool
    {
        return $user->is_active && $user->can($permission);
    }
}
