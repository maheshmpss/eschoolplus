<?php

declare(strict_types=1);

namespace App\Support\Tenancy\Models;

use Database\Factories\AcademicYearFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $label
 * @property int $year_start
 * @property bool $is_current
 */
class AcademicYear extends Model
{
    /** @use HasFactory<AcademicYearFactory> */
    use HasFactory;

    protected $fillable = [
        'label',
        'year_start',
        'starts_on',
        'ends_on',
        'is_current',
        'is_visible',
        'legacy_id',
    ];

    protected function casts(): array
    {
        return [
            'year_start' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_current' => 'boolean',
            'is_visible' => 'boolean',
        ];
    }

    /**
     * The single source of truth for "the current academic year".
     * Nothing in the codebase should look for `current_year = 1` anywhere else.
     */
    public static function current(): ?self
    {
        return static::query()->where('is_current', true)->first();
    }

    protected static function newFactory(): AcademicYearFactory
    {
        return AcademicYearFactory::new();
    }
}
