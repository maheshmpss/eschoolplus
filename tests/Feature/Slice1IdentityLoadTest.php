<?php

declare(strict_types=1);

use App\Domain\Identity\Etl\PostLoadVerifier;
use App\Models\User;
use App\Support\Rbac\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| End-to-end integration of the idempotent Slice 1 identity load against the real
| legacy database (read-only), loading into the fresh test database. Verifies the
| load reproduces the approved derivation with zero drift and is re-runnable.
| Skipped where the legacy DB is unreachable.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    try {
        DB::connection('legacy')->table('users')->limit(1)->count();
    } catch (Throwable $e) {
        $this->markTestSkipped('legacy database not reachable: '.$e->getMessage());
    }

    Artisan::call('identity:load-slice1');
});

it('loads all 252 legacy users with org structure', function () {
    expect(User::whereNotNull('legacy_user_id')->count())->toBe(252)
        ->and(DB::table('schools')->whereNotNull('legacy_school_code')->count())->toBe(7)
        ->and(DB::table('boards')->count())->toBe(2)
        ->and(DB::table('staff_profiles')->count())->toBe(249);
});

it('assigns roles exactly as the approved derivation (zero drift)', function () {
    $verification = (new PostLoadVerifier)->verify();

    expect($verification['total'])->toBe(252)
        ->and($verification['matched'])->toBe(252)
        ->and($verification['mismatches'])->toBe([]);
});

it('reproduces the reviewed role distribution', function () {
    $count = fn (string $role): int => DB::table('model_has_roles as mhr')
        ->join('roles as r', 'r.id', '=', 'mhr.role_id')
        ->join('users as u', 'u.id', '=', 'mhr.model_id')
        ->whereNotNull('u.legacy_user_id')
        ->where('r.name', $role)
        ->count();

    expect($count(Roles::TEACHER))->toBe(185)
        ->and($count(Roles::SCHOOL_ADMIN))->toBe(32)
        ->and($count(Roles::STORE_MANAGER))->toBe(2)
        ->and($count(Roles::ACADEMIC_COORDINATOR))->toBe(6)
        ->and($count(Roles::STAFF))->toBe(26);
});

it('carries bcrypt verbatim, drops password_text, never auto-promotes Super Admin', function () {
    $admin = User::where('legacy_user_id', 4)->first();

    expect($admin->password)->toStartWith('$2y$')           // bcrypt carried as-is
        ->and($admin->legacy_role_id)->toBe(8)              // OQ-1 trace retained
        ->and($admin->hasRole(Roles::SCHOOL_ADMIN))->toBeTrue()
        ->and(Schema::hasColumn('users', 'password_text'))->toBeFalse();

    expect(DB::table('model_has_roles as mhr')
        ->join('roles as r', 'r.id', '=', 'mhr.role_id')
        ->where('r.name', Roles::SUPER_ADMIN)
        ->whereIn('mhr.model_id', User::whereNotNull('legacy_user_id')->pluck('id'))
        ->count())->toBe(0);
});

it('is idempotent — a second load changes no counts', function () {
    Artisan::call('identity:load-slice1');

    expect(User::whereNotNull('legacy_user_id')->count())->toBe(252)
        ->and(DB::table('staff_profiles')->count())->toBe(249)
        ->and((new PostLoadVerifier)->verify()['mismatches'])->toBe([]);
});
