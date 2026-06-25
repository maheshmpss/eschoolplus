<?php

declare(strict_types=1);

use App\Domain\Identity\Access\GrantReconciler;
use App\Support\Rbac\Roles;
use Illuminate\Support\Facades\DB;

/*
| The Slice 1 acceptance proof (A.2 Gate 5): a dry-run reconciliation of the
| legacy permission schemes against the new RBAC model, read-only against the
| real `legacy` database. It proves no privilege drift — no auto Super Admin, no
| privilege loss, no silent drop — with orphaned/deferred buckets enumerated.
|
| No RefreshDatabase: the new side is computed in memory from the catalogue and
| role map; the legacy side is read-only. The test is skipped if the legacy DB is
| unreachable in this environment.
*/

beforeEach(function () {
    try {
        DB::connection('legacy')->getPdo();
        DB::connection('legacy')->table('users')->limit(1)->count();
    } catch (Throwable $e) {
        $this->markTestSkipped('legacy database not reachable: '.$e->getMessage());
    }

    $this->report = (new GrantReconciler('legacy'))->reconcile();
});

it('never auto-promotes anyone to Super Admin (OQ-2, deny-direction)', function () {
    expect($this->report['super_admin_count'])->toBe(0);
});

it('loses no privilege — every legacy grant survives in the derived role', function () {
    $loss = collect($this->report['drift'])->sum(fn (array $row): int => count($row['missing']));

    expect($loss)->toBe(0);
});

it('grants no uncatalogued (dangling) permission', function () {
    expect($this->report['catalogue_integrity']['dangling_role_permissions'])->toBe([]);
});

it('buckets every live user — none silently dropped', function () {
    $bucketed = collect($this->report['role_distribution'])
        ->flatMap(fn (array $byStatus): array => array_values($byStatus))
        ->sum();

    expect($bucketed)->toBe($this->report['live_user_count']);
});

it('reconciles the one live user_master grant (user 4) with no loss', function () {
    $user4 = collect($this->report['drift'])->firstWhere('user_id', 4);

    expect($user4)->not->toBeNull()
        ->and($user4['role'])->toBe(Roles::SCHOOL_ADMIN)
        ->and($user4['missing'])->toBe([])
        ->and($user4['new_permission_count'])->toBeGreaterThanOrEqual($user4['legacy_permission_count']);
});

it('enumerates the orphaned user_master grants instead of dropping them', function () {
    $um = $this->report['user_master'];

    expect($um['live'] + $um['orphaned'])->toBe($um['total'])
        ->and($um['orphaned'])->toBeGreaterThan(0);
});

it('defers externaluser_master to Slice 2 and proves its mapping carries the deferred CRUD', function () {
    $ext = $this->report['externaluser_master'];

    expect($ext['status'])->toBe('deferred-slice-2')
        ->and($ext['sample_mapping'])->not->toBeNull()
        // The mapping logic is reconciled now; View/Create/Update/Delete map to
        // permissions outside the current catalogue — deferred, not lost (OQ-8).
        ->and($ext['sample_mapping']['deferred_crud'])->not->toBe([]);
});

it('lists quarantined users with reasons (no silent drop)', function () {
    expect($this->report['quarantined'])->not->toBe([]);

    foreach ($this->report['quarantined'] as $row) {
        expect($row['reason'])->toBeString()->not->toBe('');
    }
});
