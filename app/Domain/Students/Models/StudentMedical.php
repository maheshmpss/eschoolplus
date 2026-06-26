<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Support\Audit\Concerns\Auditable;
use App\Support\Tenancy\Concerns\BelongsToTenant;
use App\Support\Tenancy\Contracts\TenantScoped;
use Database\Factories\StudentMedicalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's medical extension (1:1) (Slice 2).
 *
 * @property int $school_id
 * @property int $student_id
 */
class StudentMedical extends Model implements TenantScoped
{
    use Auditable;
    use BelongsToTenant;

    /** @use HasFactory<StudentMedicalFactory> */
    use HasFactory;

    protected $table = 'student_medical';

    protected $fillable = [
        'school_id',
        'student_id',
        'height_cm',
        'weight_kg',
        'blood_group',
        'is_disabled',
        'disability',
        'medical_history',
        'family_doctor',
        'doctor_phone',
        'uniform_shirt_size',
        'uniform_pant_size',
    ];

    protected function casts(): array
    {
        return [
            'height_cm' => 'decimal:2',
            'weight_kg' => 'decimal:2',
            'is_disabled' => 'boolean',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    protected static function newFactory(): StudentMedicalFactory
    {
        return StudentMedicalFactory::new();
    }
}
