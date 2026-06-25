<?php

declare(strict_types=1);

namespace App\Domain\Identity\Access;

use App\Support\Rbac\Roles;

/**
 * Derives the target RBAC role for a legacy `users` row from the four legacy
 * signals (`user_type`, `master_admin`, `location_admin`, `staff_designation`),
 * implementing the stakeholder-confirmed rules in
 * `docs/eSchoolPlus_Slice1_Permission_Catalogue.md` §4a (OQ-1…OQ-7).
 *
 * The bias is deny-direction: there is **no** automatic Super Admin (OQ-2), the
 * e-commerce domain signal beats the admin flag (OQ-6), and anything the rules
 * cannot place cleanly is quarantined onto a constrained / no-permission role
 * rather than guessed (E.2 "ambiguity halts"). Legacy `role_id` is never used to
 * pick a role (no `roles` table exists, F-A) but is carried through for trace.
 */
final class RoleDerivation
{
    /** Designations that map to the Teacher role. */
    private const TEACHER_DESIGNATIONS = ['CLASS TEACHER', 'TEACHER', 'ASST. TEACHER'];

    /** Designations that map to Academic Coordinator (OQ-4). */
    private const COORDINATOR_DESIGNATIONS = ['CO-ORDINATOR'];

    /**
     * Derive the role for one legacy users row.
     *
     * @param  array<string, mixed>  $row  keys: user_type, master_admin, location_admin, staff_designation, role_id
     */
    public function derive(array $row): DerivedRole
    {
        $userType = self::str($row['user_type'] ?? null);
        $master = self::flag($row['master_admin'] ?? null);
        $location = self::flag($row['location_admin'] ?? null);
        $designation = strtoupper(self::str($row['staff_designation'] ?? null));
        $legacyRoleId = isset($row['role_id']) && $row['role_id'] !== ''
            ? (int) $row['role_id']
            : null;

        // OQ-1: a stray role_id never selects a role (it is unmappable — no roles
        // table), but it must be surfaced. Note it; derivation continues by flags.
        $roleIdNote = $legacyRoleId !== null
            ? " [legacy role_id={$legacyRoleId} unmapped — quarantined for trace]"
            : '';

        // OQ-6: the e-commerce domain signal beats the admin flag.
        if ($userType === 'ecomm') {
            return new DerivedRole(
                Roles::STORE_MANAGER,
                DerivedRole::STATUS_ASSIGNED,
                'user_type=ecomm → Store Manager (domain signal over admin flag)'.$roleIdNote,
                $legacyRoleId,
            );
        }

        // OQ-2: any admin flag → School Admin (school-scoped). Never auto Super
        // Admin — that is a manual, school-confirmed shortlist (default: none).
        if ($master || $location) {
            return new DerivedRole(
                Roles::SCHOOL_ADMIN,
                DerivedRole::STATUS_ASSIGNED,
                sprintf(
                    'master_admin=%d/location_admin=%d → School Admin (no automatic Super Admin)%s',
                    (int) $master,
                    (int) $location,
                    $roleIdNote,
                ),
                $legacyRoleId,
            );
        }

        // Staff / internal users derive by designation.
        if ($userType === 'staff' || $userType === 'internal') {
            if (in_array($designation, self::TEACHER_DESIGNATIONS, true)) {
                return new DerivedRole(
                    Roles::TEACHER,
                    DerivedRole::STATUS_ASSIGNED,
                    "designation '{$designation}' → Teacher".$roleIdNote,
                    $legacyRoleId,
                );
            }

            if (in_array($designation, self::COORDINATOR_DESIGNATIONS, true)) {
                return new DerivedRole(
                    Roles::ACADEMIC_COORDINATOR,
                    DerivedRole::STATUS_ASSIGNED,
                    "designation '{$designation}' → Academic Coordinator (OQ-4)".$roleIdNote,
                    $legacyRoleId,
                );
            }

            if ($designation === '') {
                // OQ-4: blank/NULL designation → quarantine onto a no-permission
                // Staff role pending review (never silently dropped).
                return new DerivedRole(
                    Roles::STAFF,
                    DerivedRole::STATUS_QUARANTINED,
                    "user_type={$userType} with blank designation → Staff (no permissions, quarantined for review)".$roleIdNote,
                    $legacyRoleId,
                );
            }

            // OQ-4: clerical/accounts and any other unmapped designation → a
            // constrained Staff role, flagged (not guessed into a richer role).
            return new DerivedRole(
                Roles::STAFF,
                DerivedRole::STATUS_FLAGGED,
                "designation '{$designation}' does not map cleanly → constrained Staff (flagged for review)".$roleIdNote,
                $legacyRoleId,
            );
        }

        // OQ-7: no usable signal at all (e.g. user_type NULL) → quarantine with no role.
        return new DerivedRole(
            null,
            DerivedRole::STATUS_QUARANTINED,
            sprintf(
                'no classifying signal (user_type=%s) → no role assigned, quarantined for review%s',
                $userType === '' ? 'NULL' : $userType,
                $roleIdNote,
            ),
            $legacyRoleId,
        );
    }

    private static function str(mixed $value): string
    {
        return trim((string) ($value ?? ''));
    }

    private static function flag(mixed $value): bool
    {
        return (int) ($value ?? 0) === 1;
    }
}
