<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Support\Audit\Concerns\Auditable;
use App\Support\Tenancy\Concerns\BelongsToTenant;
use App\Support\Tenancy\Contracts\TenantScoped;
use Database\Factories\StudentDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student document (certificate / photo / form) (Slice 2).
 *
 * @property int $school_id
 * @property int $student_id
 * @property string $document_type
 */
class StudentDocument extends Model implements TenantScoped
{
    use Auditable;
    use BelongsToTenant;

    /** @use HasFactory<StudentDocumentFactory> */
    use HasFactory;

    protected $fillable = [
        'school_id',
        'student_id',
        'document_type',
        'file_path',
        'caption',
        'issued_on',
        'is_verified',
        'legacy_document_id',
    ];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'is_verified' => 'boolean',
            'legacy_document_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    protected static function newFactory(): StudentDocumentFactory
    {
        return StudentDocumentFactory::new();
    }
}
