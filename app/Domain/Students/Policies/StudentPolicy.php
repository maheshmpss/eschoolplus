<?php

declare(strict_types=1);

namespace App\Domain\Students\Policies;

use App\Domain\Students\Access\StudentFieldGate;
use App\Domain\Students\Models\Student;
use App\Models\User;
use App\Support\Rbac\Policies\BasePolicy;

/**
 * Authorisation for the student record (Slice 2). Deny-by-default; every ability
 * maps to a permission that already exists in the reviewed Slice 1 catalogue
 * (`database/data/slice1_permission_catalogue.php`, submenus 47 / 60) — this
 * slice mints NO new permissions (privilege-affecting wiring is a halt point).
 *
 * Field-level edit narrowing is a separate refinement layered on `update`; see
 * {@see StudentFieldGate}.
 *
 * Permission strings (catalogue):
 *  - students.studentmaster.view      — view student details (submenu 47)
 *  - students.studentmaster.transfer  — transfer/school-leave a student
 *  - students.studentmaster.print     — print a student record
 *  - students.studentmaster.export    — export student lists
 *  - students.grno.edit               — edit student details (Bulk Edit, submenu 60)
 */
final class StudentPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->permits($user, 'students.studentmaster.view');
    }

    public function view(User $user, Student $student): bool
    {
        return $this->permits($user, 'students.studentmaster.view');
    }

    public function update(User $user, Student $student): bool
    {
        return $this->permits($user, 'students.grno.edit');
    }

    public function transfer(User $user, Student $student): bool
    {
        return $this->permits($user, 'students.studentmaster.transfer');
    }

    public function print(User $user, Student $student): bool
    {
        return $this->permits($user, 'students.studentmaster.print');
    }

    public function export(User $user): bool
    {
        return $this->permits($user, 'students.studentmaster.export');
    }
}
