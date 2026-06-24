<?php

declare(strict_types=1);

use App\Support\Tenancy\Concerns\BelongsToTenant;
use App\Support\Tenancy\Contracts\TenantScoped;
use App\Support\Tenancy\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A throwaway model over an existing tenant-shaped table, used only to prove the
 * BelongsToTenant trait's global scope + auto-stamping in isolation.
 */
class ScopedThing extends Model implements TenantScoped
{
    use BelongsToTenant;

    protected $table = 'notification_dispatches';

    public $timestamps = true;

    protected $guarded = [];
}

beforeEach(function () {
    $this->schoolA = School::factory()->create();
    $this->schoolB = School::factory()->create();
    $this->context = app(TenantContext::class);
});

it('auto-stamps school_id from the active tenant context on create', function () {
    $this->context->forSchool($this->schoolA);

    $thing = ScopedThing::create(['channel' => 'database', 'recipient' => 'a@x.test', 'status' => 'queued']);

    expect($thing->school_id)->toBe($this->schoolA->id);
});

it('constrains reads to the active school', function () {
    $this->context->forSchool($this->schoolA);
    ScopedThing::create(['channel' => 'database', 'recipient' => 'a@x.test', 'status' => 'queued']);

    $this->context->forSchool($this->schoolB);
    ScopedThing::create(['channel' => 'database', 'recipient' => 'b@x.test', 'status' => 'queued']);

    // Context is school B → only B's row is visible.
    expect(ScopedThing::count())->toBe(1)
        ->and(ScopedThing::first()->recipient)->toBe('b@x.test');

    // The deliberate escape hatch sees across tenants.
    expect(ScopedThing::acrossAllTenants()->count())->toBe(2);
});

it('does not constrain when spanning all tenants', function () {
    $this->context->forSchool($this->schoolA);
    ScopedThing::create(['channel' => 'database', 'recipient' => 'a@x.test', 'status' => 'queued']);
    ScopedThing::create(['channel' => 'database', 'recipient' => 'a2@x.test', 'status' => 'queued']);

    $this->context->spanAllTenants();

    expect(ScopedThing::count())->toBe(2);
});
