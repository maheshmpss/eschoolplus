<?php

declare(strict_types=1);

namespace App\Support\Tenancy\Concerns;

use App\Support\Tenancy\Contracts\TenantScoped;
use App\Support\Tenancy\Models\School;
use App\Support\Tenancy\Scopes\TenantScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mixin for any tenant-owned model: adds the `school_id` relationship, applies
 * the global {@see TenantScope}, and auto-stamps `school_id` from the active
 * {@see TenantContext} on create so callers cannot forget it.
 *
 * Models using this trait must also implement
 * {@see TenantScoped} (the trait supplies the
 * required `tenantColumn()` method):
 *
 *   class Receipt extends Model implements TenantScoped { use BelongsToTenant; }
 *
 * @property int|null $school_id
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function ($model): void {
            if ($model->getAttribute($model->tenantColumn()) === null) {
                $schoolId = app(TenantContext::class)->schoolId();

                if ($schoolId !== null) {
                    $model->setAttribute($model->tenantColumn(), $schoolId);
                }
            }
        });
    }

    public function tenantColumn(): string
    {
        return 'school_id';
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class, $this->tenantColumn());
    }

    /** Escape hatch: query without the tenant constraint (use deliberately). */
    public static function acrossAllTenants(): Builder
    {
        return static::query()->withoutGlobalScope(TenantScope::class);
    }
}
