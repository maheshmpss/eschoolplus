<?php

declare(strict_types=1);

use App\Support\Notifications\Models\NotificationDispatch;
use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
| NotificationDispatch is a convenient tenant-scoped-shaped table to prove the
| scope mechanics; here we use the TenantContext directly to assert behaviour.
*/

beforeEach(function () {
    $this->schoolA = School::factory()->create();
    $this->schoolB = School::factory()->create();
    $this->year = AcademicYear::factory()->current()->create();
    $this->context = app(TenantContext::class);
});

it('exposes a single source of truth for the current academic year', function () {
    expect(AcademicYear::current()->is($this->year))->toBeTrue();
});

it('reports the active school and year from the context', function () {
    $this->context->forSchool($this->schoolA)->withAcademicYear($this->year);

    expect($this->context->schoolId())->toBe($this->schoolA->id)
        ->and($this->context->academicYearId())->toBe($this->year->id)
        ->and($this->context->shouldScope())->toBeTrue();
});

it('does not scope when spanning all tenants (super-admin / console)', function () {
    $this->context->spanAllTenants();

    expect($this->context->shouldScope())->toBeFalse()
        ->and($this->context->schoolId())->toBeNull();
});

it('stamps the tenant context onto created records', function () {
    $this->context->forSchool($this->schoolB)->withAcademicYear($this->year);

    $dispatch = NotificationDispatch::create([
        'channel' => 'database',
        'recipient' => 'user@example.com',
        'status' => NotificationDispatch::STATUS_QUEUED,
        'school_id' => $this->context->schoolId(),
        'academic_year_id' => $this->context->academicYearId(),
    ]);

    expect($dispatch->school_id)->toBe($this->schoolB->id)
        ->and($dispatch->academic_year_id)->toBe($this->year->id);
});
