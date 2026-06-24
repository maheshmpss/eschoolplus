<?php

declare(strict_types=1);

namespace App\Support\Tenancy\Contracts;

/**
 * Implemented (via the BelongsToTenant trait) by every tenant-owned model. Lets
 * the global TenantScope resolve the tenant column without reflection.
 */
interface TenantScoped
{
    public function tenantColumn(): string;
}
