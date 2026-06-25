<?php

declare(strict_types=1);

namespace App\Domain\Identity\Access;

use App\Support\Rbac\Roles;

/**
 * Slice 1 domain role → permission grants, layered additively on top of the
 * platform grants in `App\Support\Rbac\Permissions::defaultGrants()`.
 *
 * Design (deny-direction — §4a):
 *  - Super Admin holds everything via the Gate::before check, so it needs no
 *    explicit rows.
 *  - School Admin is the school super-user: the full domain surface, kept inside
 *    its own school by the tenant scope. This is what every legacy master/location
 *    admin derives to (OQ-2) and is the set the privilege-drift proof checks
 *    `user 4`'s legacy grants against.
 *  - Teacher / Academic Coordinator / Store Manager get curated subsets.
 *  - Accounts/Cashier and Admission Clerk are seeded EMPTY of domain grants
 *    (OQ-5 — no source users; awaiting stakeholder definition).
 *  - Staff (constrained / quarantine landing, OQ-4) and External User (grants
 *    deferred to Slice 2, OQ-3) hold no domain permissions yet.
 */
final class RolePermissionMap
{
    /**
     * Teaching resources a class teacher needs day to day. Deliberately excludes
     * sensitive/administrative screens (student credentials, bulk edit, admission
     * enquiry approval, bus-stop assignment).
     *
     * @var list<string>
     */
    private const TEACHER_STUDENT_RESOURCES = [
        'studentmaster', 'attendance', 'homework', 'announcements', 'idcardprinting',
    ];

    /**
     * Exam resources a teacher operates (mark entry, remarks, result/report
     * printing, analysis) — not exam authoring/grading-system setup.
     *
     * @var list<string>
     */
    private const TEACHER_EXAM_RESOURCES = [
        'entryofmarks', 'entryofdescriptiveremarks', 'printresultstatement',
        'printreportcard', 'viewresults', 'assessmentsheet', 'internalmarks',
        'consolidatedreport',
    ];

    /**
     * Role → list of domain permission strings. Roles absent from the map (or
     * mapped to an empty list) receive no Slice 1 domain grants.
     *
     * @return array<string, list<string>>
     */
    public static function grants(): array
    {
        return [
            Roles::SCHOOL_ADMIN => PermissionCatalogue::all(),

            Roles::STORE_MANAGER => PermissionCatalogue::forArea('ecomm'),

            Roles::ACADEMIC_COORDINATOR => self::merge(
                PermissionCatalogue::forArea('exams'),
                PermissionCatalogue::forArea('reports'),
                PermissionCatalogue::forResources(self::TEACHER_STUDENT_RESOURCES),
            ),

            Roles::TEACHER => self::merge(
                PermissionCatalogue::forResources(self::TEACHER_STUDENT_RESOURCES),
                PermissionCatalogue::forResources(self::TEACHER_EXAM_RESOURCES),
            ),

            // OQ-5: roles exist but carry no domain grants (no source users).
            Roles::ACCOUNTS_CASHIER => [],
            Roles::ADMISSION_CLERK => [],

            // OQ-4 / OQ-3: constrained landing + external population (deferred).
            Roles::STAFF => [],
            Roles::EXTERNAL_USER => [],
        ];
    }

    /**
     * @param  list<string>  ...$lists
     * @return list<string>
     */
    private static function merge(array ...$lists): array
    {
        $set = [];

        foreach ($lists as $list) {
            foreach ($list as $permission) {
                $set[$permission] = true;
            }
        }

        $keys = array_keys($set);
        sort($keys);

        return $keys;
    }
}
