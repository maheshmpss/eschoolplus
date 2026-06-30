<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Support\Audit\Concerns\Auditable;
use App\Support\Tenancy\Concerns\BelongsToTenant;
use App\Support\Tenancy\Contracts\TenantScoped;
use Database\Factories\StudentAddressFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student address (residential/permanent/correspondence/native) (Slice 2).
 *
 * @property int $school_id
 * @property int $student_id
 * @property string $type
 */
class StudentAddress extends Model implements TenantScoped
{
    use Auditable;
    use BelongsToTenant;

    /** @use HasFactory<StudentAddressFactory> */
    use HasFactory;

    protected $table = 'student_addresses';

    protected $fillable = [
        'school_id',
        'student_id',
        'type',
        'line1',
        'line2',
        'city',
        'taluka',
        'district',
        'state',
        'country',
        'pincode',
    ];

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    protected static function newFactory(): StudentAddressFactory
    {
        return StudentAddressFactory::new();
    }
}
