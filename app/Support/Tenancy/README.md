# Tenancy & academic-year scoping

Replaces the legacy `numSchoolCode` string and scattered `current_year=1` flags
with real `schools` / `academic_years` tables and one source of truth.

## Usage

```php
// A tenant-owned model:
use App\Support\Tenancy\Concerns\BelongsToTenant;
class Receipt extends Model { use BelongsToTenant; } // auto-scoped + auto-stamped

// A year-scoped fact:
use App\Support\Tenancy\Concerns\BelongsToAcademicYear;
class Mark extends Model { use BelongsToTenant, BelongsToAcademicYear; }

// The current year — the ONLY place to ask:
App\Support\Tenancy\Models\AcademicYear::current();

// The active context (bound per request by BindTenantContext middleware):
app(App\Support\Tenancy\TenantContext::class)->schoolId();

// Deliberate cross-tenant query (super-admin / reports):
Receipt::acrossAllTenants()->get();
```

## Open-Q2 (tenancy model)

Slice 0 implements the recommended **single-DB multi-tenant** model. The scope is
centralised in `TenantScope` + `TenantContext`, so switching to schema-per-tenant
later changes only those two classes, never their callers.

**Files:** `Models/School`, `Models/AcademicYear`, `TenantContext`,
`Scopes/TenantScope`, `Concerns/BelongsToTenant`, `Concerns/BelongsToAcademicYear`,
`Middleware/BindTenantContext`.
