<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Support\Audit\Concerns\Auditable;
use App\Support\Tenancy\Concerns\BelongsToAcademicYear;
use App\Support\Tenancy\Concerns\BelongsToTenant;
use App\Support\Tenancy\Contracts\TenantScoped;
use Database\Factories\StudentEnrolmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's enrolment for one academic year (ADR-010). Year-scoped fact:
 * the per-year duplication that the legacy god table held in identity rows lives
 * here instead (B.1#9).
 *
 * @property int $id
 * @property int $school_id
 * @property int $academic_year_id
 * @property int $student_id
 * @property string|null $standard_label
 * @property string|null $division_label
 * @property int|null $roll_number
 */
class StudentEnrolment extends Model implements TenantScoped
{
    use Auditable;
    use BelongsToAcademicYear;
    use BelongsToTenant;

    /** @use HasFactory<StudentEnrolmentFactory> */
    use HasFactory;

    protected $fillable = [
        'school_id',
        'academic_year_id',
        'student_id',
        'standard_label',
        'division_label',
        'section',
        'roll_number',
        'status',
        'is_new_admission',
        'admitted_on',
        'legacy_row_id',
    ];

    protected function casts(): array
    {
        return [
            'roll_number' => 'integer',
            'is_new_admission' => 'boolean',
            'admitted_on' => 'date',
            'legacy_row_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    protected static function newFactory(): StudentEnrolmentFactory
    {
        return StudentEnrolmentFactory::new();
    }
}
