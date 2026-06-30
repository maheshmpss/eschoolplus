<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Support\Audit\Concerns\Auditable;
use App\Support\Tenancy\Concerns\BelongsToTenant;
use App\Support\Tenancy\Contracts\TenantScoped;
use Database\Factories\StudentGuardianFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A guardian (father/mother/guardian) of a student (Slice 2).
 *
 * @property int $school_id
 * @property int $student_id
 * @property string $relation
 */
class StudentGuardian extends Model implements TenantScoped
{
    use Auditable;
    use BelongsToTenant;

    /** @use HasFactory<StudentGuardianFactory> */
    use HasFactory;

    protected $table = 'student_guardians';

    protected $fillable = [
        'school_id',
        'student_id',
        'relation',
        'name',
        'occupation',
        'education',
        'organisation',
        'office_address',
        'office_phone',
        'mobile',
        'email',
        'annual_income',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'annual_income' => 'decimal:2',
            'is_primary' => 'boolean',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    protected static function newFactory(): StudentGuardianFactory
    {
        return StudentGuardianFactory::new();
    }
}
