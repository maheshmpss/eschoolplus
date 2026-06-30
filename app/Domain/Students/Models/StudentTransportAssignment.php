<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Support\Audit\Concerns\Auditable;
use App\Support\Tenancy\Concerns\BelongsToAcademicYear;
use App\Support\Tenancy\Concerns\BelongsToTenant;
use App\Support\Tenancy\Contracts\TenantScoped;
use Database\Factories\StudentTransportAssignmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's transport assignment for one academic year (Slice 2). Year-scoped
 * because route/stop change per year (B.1#9). Fee amounts are Slice 5.
 *
 * @property int $school_id
 * @property int $academic_year_id
 * @property int $student_id
 */
class StudentTransportAssignment extends Model implements TenantScoped
{
    use Auditable;
    use BelongsToAcademicYear;
    use BelongsToTenant;

    /** @use HasFactory<StudentTransportAssignmentFactory> */
    use HasFactory;

    protected $fillable = [
        'school_id',
        'academic_year_id',
        'student_id',
        'needs_transport',
        'mode_of_transport',
        'route',
        'bus_stop',
        'pickup_point',
        'bus_number',
        'shift',
        'distance_km',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'needs_transport' => 'boolean',
            'distance_km' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    protected static function newFactory(): StudentTransportAssignmentFactory
    {
        return StudentTransportAssignmentFactory::new();
    }
}
