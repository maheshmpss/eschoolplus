<?php

declare(strict_types=1);

namespace App\Support\Tenancy\Middleware;

use App\Models\User;
use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\Models\School;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds the per-request {@see TenantContext} from the authenticated user.
 *
 * - Super-admins span all tenants (no school scope).
 * - Other users are scoped to their `school_id`.
 * - The academic year defaults to the single current year, overridable per
 *   request (e.g. a year picker) in later slices via session.
 *
 * Guests get a cleared context (the tenant scope simply does not constrain,
 * but guests reach no tenant-owned data because auth middleware gates routes).
 */
final class BindTenantContext
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $this->context->clear()->withAcademicYear(AcademicYear::current());

        if ($user instanceof User) {
            if ($user->isSuperAdmin()) {
                $this->context->spanAllTenants();
            } elseif ($user->school instanceof School) {
                $this->context->forSchool($user->school);
            }
        }

        return $next($request);
    }
}
