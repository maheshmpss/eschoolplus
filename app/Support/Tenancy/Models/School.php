<?php

declare(strict_types=1);

namespace App\Support\Tenancy\Models;

use App\Support\Audit\Concerns\Auditable;
use Database\Factories\SchoolFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $code
 * @property bool $is_active
 * @property bool $is_default
 */
class School extends Model
{
    use Auditable;

    /** @use HasFactory<SchoolFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'code_prefix',
        'email',
        'phone',
        'is_active',
        'is_default',
        'legacy_school_code',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'legacy_school_code' => 'integer',
        ];
    }

    protected static function newFactory(): SchoolFactory
    {
        return SchoolFactory::new();
    }
}
