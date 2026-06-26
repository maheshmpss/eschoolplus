<?php

declare(strict_types=1);

namespace App\Domain\Students\Access;

use App\Domain\Students\Models\StudentFieldPermission;
use App\Domain\Students\Policies\StudentPolicy;
use App\Models\User;
use App\Support\Tenancy\Models\AcademicYear;

/**
 * Field-level view/edit enforcement for the student record (Slice 2), ported from
 * the legacy `student_fields_user_validation` feature.
 *
 * This is a REFINEMENT layered on RBAC, never a replacement (B.1#2): the caller
 * must already have passed the {@see StudentPolicy}
 * check (`students.studentmaster.*`). This gate then narrows WHICH fields the
 * user may see or edit within that authorised action.
 *
 * Default-open semantics (matching legacy): a user with NO field-permission row
 * for the active year has no field-level restriction — RBAC alone governs. A row
 * that lists fields restricts to exactly those. This is intentional: field
 * permissions are an opt-in tightening, applied per school+user+year.
 */
final class StudentFieldGate
{
    /**
     * The student fields that field-level permissions can govern. This is the
     * curated, allow-listed surface (not every column) — credentials, lineage,
     * audit and tenant keys are never field-governed here.
     *
     * @var list<string>
     */
    public const GOVERNABLE_FIELDS = [
        'gr_number', 'admission_number', 'enrollment_code',
        'full_name', 'first_name', 'middle_name', 'last_name',
        'gender', 'date_of_birth', 'birth_place', 'nationality',
        'mother_tongue', 'religion', 'category', 'caste', 'blood_group',
        'aadhaar_number', 'status', 'left_on', 'left_reason', 'photo_path',
    ];

    /**
     * Resolve the user's effective field permissions for a year.
     *
     * @return array{view: list<string>, edit: list<string>, restricted: bool}
     */
    public function permissionsFor(User $user, ?AcademicYear $year = null): array
    {
        $yearId = $year?->id;
        if ($yearId === null) {
            $yearId = AcademicYear::current()?->id;
        }

        $row = $yearId === null ? null : StudentFieldPermission::query()
            ->where('user_id', $user->id)
            ->where('academic_year_id', $yearId)
            ->first();

        if ($row === null) {
            // No row → no field-level restriction (RBAC governs alone).
            return [
                'view' => self::GOVERNABLE_FIELDS,
                'edit' => self::GOVERNABLE_FIELDS,
                'restricted' => false,
            ];
        }

        return [
            'view' => $this->sanitise($row->fields_allowed_to_view),
            'edit' => $this->sanitise($row->fields_allowed_to_edit),
            'restricted' => true,
        ];
    }

    /** May this user view the given student field in the active/given year? */
    public function canView(User $user, string $field, ?AcademicYear $year = null): bool
    {
        return in_array($field, $this->permissionsFor($user, $year)['view'], true);
    }

    /** May this user edit the given student field in the active/given year? */
    public function canEdit(User $user, string $field, ?AcademicYear $year = null): bool
    {
        return in_array($field, $this->permissionsFor($user, $year)['edit'], true);
    }

    /**
     * Reduce an intended-changes set to only the fields the user may edit,
     * dropping (never silently applying) the rest. The caller decides whether a
     * dropped field is an error or a no-op.
     *
     * @param  array<string, mixed>  $changes
     * @return array{allowed: array<string, mixed>, denied: list<string>}
     */
    public function filterEditable(User $user, array $changes, ?AcademicYear $year = null): array
    {
        $editable = $this->permissionsFor($user, $year)['edit'];
        $allowed = [];
        $denied = [];

        foreach ($changes as $field => $value) {
            if (in_array($field, $editable, true)) {
                $allowed[$field] = $value;
            } else {
                $denied[] = $field;
            }
        }

        return ['allowed' => $allowed, 'denied' => $denied];
    }

    /**
     * @return list<string>
     */
    private function sanitise(mixed $fields): array
    {
        if (! is_array($fields)) {
            return [];
        }

        return array_values(array_intersect(self::GOVERNABLE_FIELDS, $fields));
    }
}
