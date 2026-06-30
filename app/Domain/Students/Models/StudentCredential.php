<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Domain\Identity\Etl\StudentCredentialLoader;
use App\Support\Audit\Concerns\Auditable;
use App\Support\Tenancy\Concerns\BelongsToTenant;
use App\Support\Tenancy\Contracts\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Student / parent portal credentials (Slice 2). Holds hashes only — never
 * plaintext (B.1#1). The hashes are produced by
 * {@see StudentCredentialLoader} on migration, and by
 * `Hash::make()` on any in-app reset. `must_reset` forces a first-login reset
 * for every migrated credential.
 *
 * Not Auditable on the password columns — they are excluded from the diff.
 *
 * @property int $school_id
 * @property int $student_id
 * @property string $username
 * @property bool $must_reset
 */
class StudentCredential extends Model implements TenantScoped
{
    use Auditable;
    use BelongsToTenant;

    protected $fillable = [
        'school_id',
        'student_id',
        'username',
        'password',
        'parent_password',
        'must_reset',
        'legacy_student_id',
        'legacy_year',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'parent_password',
    ];

    /** Never write password material into the audit trail. */
    protected array $auditExclude = [
        'password',
        'parent_password',
    ];

    protected function casts(): array
    {
        return [
            'must_reset' => 'boolean',
            'legacy_student_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
