<?php

declare(strict_types=1);

namespace App\Support\Rbac\Policies;

use App\Models\User;
use App\Support\Rbac\Permissions;
use App\Support\Tenancy\Models\School;

/**
 * Worked example of a deny-by-default domain policy. Used by Slice 0 to
 * demonstrate the Acceptance criterion "an authorized action writes an audit
 * diff": only a holder of platform.schools.manage may update a school, and the
 * update is captured by the audit subsystem.
 */
class SchoolPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->permits($user, Permissions::SCHOOLS_MANAGE);
    }

    public function view(User $user, School $school): bool
    {
        return $this->permits($user, Permissions::SCHOOLS_MANAGE);
    }

    public function create(User $user): bool
    {
        return $this->permits($user, Permissions::SCHOOLS_MANAGE);
    }

    public function update(User $user, School $school): bool
    {
        return $this->permits($user, Permissions::SCHOOLS_MANAGE);
    }

    public function delete(User $user, School $school): bool
    {
        return $this->permits($user, Permissions::SCHOOLS_MANAGE);
    }
}
