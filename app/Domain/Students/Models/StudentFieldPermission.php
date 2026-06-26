<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Domain\Students\Access\StudentFieldGate;
use App\Models\User;
use App\Support\Audit\Concerns\Auditable;
use App\Support\Tenancy\Concerns\BelongsToAcademicYear;
use App\Support\Tenancy\Concerns\BelongsToTenant;
use App\Support\Tenancy\Contracts\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Field-level view/edit permission for the student record, per user per year
 * (Slice 2 — ported from legacy `student_fields_user_validation`). A REFINEMENT
 * on RBAC, not a replacement (B.1#2): the user must already hold the relevant
 * `students.studentmaster.*` permission; this narrows which fields they may
 * see/edit. See {@see StudentFieldGate}.
 *
 * @property int $school_id
 * @property int $academic_year_id
 * @property int $user_id
 * @property array<int, string>|null $fields_allowed_to_view
 * @property array<int, string>|null $fields_allowed_to_edit
 */
class StudentFieldPermission extends Model implements TenantScoped
{
    use Auditable;
    use BelongsToAcademicYear;
    use BelongsToTenant;

    protected $fillable = [
        'school_id',
        'academic_year_id',
        'user_id',
        'fields_allowed_to_view',
        'fields_allowed_to_edit',
    ];

    protected function casts(): array
    {
        return [
            'fields_allowed_to_view' => 'array',
            'fields_allowed_to_edit' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
