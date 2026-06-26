<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Support\Audit\Concerns\Auditable;
use App\Support\Tenancy\Concerns\BelongsToTenant;
use App\Support\Tenancy\Contracts\TenantScoped;
use Database\Factories\StudentContactFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student contact point (mobile/residence/email/emergency) (Slice 2).
 *
 * @property int $school_id
 * @property int $student_id
 * @property string $type
 * @property string $value
 */
class StudentContact extends Model implements TenantScoped
{
    use Auditable;
    use BelongsToTenant;

    /** @use HasFactory<StudentContactFactory> */
    use HasFactory;

    protected $fillable = [
        'school_id',
        'student_id',
        'type',
        'value',
        'label',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    protected static function newFactory(): StudentContactFactory
    {
        return StudentContactFactory::new();
    }
}
