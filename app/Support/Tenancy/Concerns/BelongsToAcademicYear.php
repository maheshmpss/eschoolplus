<?php

declare(strict_types=1);

namespace App\Support\Tenancy\Concerns;

use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mixin for year-scoped facts (attendance, marks, receipts, …). Adds the
 * `academic_year_id` relationship and auto-stamps it from the active
 * {@see TenantContext} on create. Master identities (students, users, schools)
 * do NOT use this — they are single, not duplicated per year (invariant B.1#9).
 *
 * @property int|null $academic_year_id
 */
trait BelongsToAcademicYear
{
    public static function bootBelongsToAcademicYear(): void
    {
        static::creating(function ($model): void {
            if ($model->getAttribute('academic_year_id') === null) {
                $yearId = app(TenantContext::class)->academicYearId();

                if ($yearId !== null) {
                    $model->setAttribute('academic_year_id', $yearId);
                }
            }
        });
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function scopeForYear(Builder $query, int $academicYearId): Builder
    {
        return $query->where('academic_year_id', $academicYearId);
    }
}
