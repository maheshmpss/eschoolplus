<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Support\Audit\Concerns\Auditable;
use App\Support\Tenancy\Concerns\BelongsToTenant;
use App\Support\Tenancy\Contracts\TenantScoped;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The canonical student identity (ADR-010, ADR-011). One row per student per
 * school, tenant-scoped by `school_id` (B.1#9 — never duplicated per year).
 *
 * @property int $id
 * @property int $school_id
 * @property string|null $gr_number
 * @property string $full_name
 * @property string $status
 */
class Student extends Model implements TenantScoped
{
    use Auditable;
    use BelongsToTenant;

    /** @use HasFactory<StudentFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'school_id',
        'gr_number',
        'admission_number',
        'enrollment_code',
        'full_name',
        'first_name',
        'middle_name',
        'last_name',
        'gender',
        'date_of_birth',
        'birth_place',
        'nationality',
        'mother_tongue',
        'religion',
        'category',
        'caste',
        'blood_group',
        'aadhaar_number',
        'status',
        'left_on',
        'left_reason',
        'photo_path',
        'legacy_student_id',
        'legacy_gr_number',
        'legacy_school_code',
        'legacy_row_id',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'left_on' => 'date',
            'legacy_student_id' => 'integer',
            'legacy_gr_number' => 'integer',
            'legacy_school_code' => 'integer',
            'legacy_row_id' => 'integer',
        ];
    }

    /** @return HasMany<StudentEnrolment, $this> */
    public function enrolments(): HasMany
    {
        return $this->hasMany(StudentEnrolment::class);
    }

    /** @return HasMany<StudentGuardian, $this> */
    public function guardians(): HasMany
    {
        return $this->hasMany(StudentGuardian::class);
    }

    /** @return HasMany<StudentContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(StudentContact::class);
    }

    /** @return HasMany<StudentAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(StudentAddress::class);
    }

    /** @return HasMany<StudentDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class);
    }

    /** @return HasOne<StudentMedical, $this> */
    public function medical(): HasOne
    {
        return $this->hasOne(StudentMedical::class);
    }

    /** @return HasMany<StudentTransportAssignment, $this> */
    public function transportAssignments(): HasMany
    {
        return $this->hasMany(StudentTransportAssignment::class);
    }

    /** @return HasOne<StudentCredential, $this> */
    public function credential(): HasOne
    {
        return $this->hasOne(StudentCredential::class);
    }

    protected static function newFactory(): StudentFactory
    {
        return StudentFactory::new();
    }
}
