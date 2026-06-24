<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\Models\School;

/**
 * The centralised, request-scoped tenant + academic-year context.
 *
 * This is the ONE place that answers "which school and year am I operating in?"
 * — the global {@see Scopes\TenantScope} and the audit/sequence subsystems all
 * read from here rather than re-deriving the tenant per query. Resolving Open-Q2
 * (single-DB multi-tenant vs schema-per-tenant) only changes this class, never
 * its callers.
 *
 * Registered as a singleton (see PlatformServiceProvider). Bound per request by
 * {@see Middleware\BindTenantContext}; in console/queue it is set explicitly.
 */
final class TenantContext
{
    private ?School $school = null;

    private ?AcademicYear $academicYear = null;

    /**
     * When true (super-admins, console, system jobs) the tenant scope is NOT
     * applied — the actor may read/write across all schools.
     */
    private bool $spansAllTenants = false;

    public function forSchool(School $school): self
    {
        $this->school = $school;
        $this->spansAllTenants = false;

        return $this;
    }

    public function withAcademicYear(?AcademicYear $year): self
    {
        $this->academicYear = $year;

        return $this;
    }

    /** Operate across every tenant (super-admin / system context). */
    public function spanAllTenants(): self
    {
        $this->spansAllTenants = true;
        $this->school = null;

        return $this;
    }

    public function clear(): self
    {
        $this->school = null;
        $this->academicYear = null;
        $this->spansAllTenants = false;

        return $this;
    }

    public function school(): ?School
    {
        return $this->school;
    }

    public function schoolId(): ?int
    {
        return $this->school?->id;
    }

    public function academicYear(): ?AcademicYear
    {
        return $this->academicYear;
    }

    public function academicYearId(): ?int
    {
        return $this->academicYear?->id;
    }

    public function spansAllTenants(): bool
    {
        return $this->spansAllTenants;
    }

    /** Whether the global tenant scope should constrain queries right now. */
    public function shouldScope(): bool
    {
        return ! $this->spansAllTenants && $this->school !== null;
    }
}
