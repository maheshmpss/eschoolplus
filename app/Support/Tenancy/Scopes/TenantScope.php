<?php

declare(strict_types=1);

namespace App\Support\Tenancy\Scopes;

use App\Support\Tenancy\Concerns\BelongsToTenant;
use App\Support\Tenancy\Contracts\TenantScoped;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global query scope that constrains tenant-owned models to the active school.
 *
 * Applied automatically to any model using {@see BelongsToTenant}.
 * It is a no-op when the current {@see TenantContext} spans all tenants
 * (super-admin / console), so privileged actors are not silently blinded — they
 * are deliberately unscoped. Deny-by-default still governs *authorisation*; this
 * scope governs *visibility*.
 */
final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if (! $context->shouldScope() || ! $model instanceof TenantScoped) {
            return;
        }

        $builder->where(
            $model->qualifyColumn($model->tenantColumn()),
            $context->schoolId()
        );
    }
}
