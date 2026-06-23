<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Audit\Models\AuditLog;
use App\Support\Tenancy\Models\School;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->actor = User::factory()->create(['name' => 'Acting Admin']);
});

it('records a create with the new values', function () {
    $this->actingAs($this->actor);

    $school = School::create(['name' => 'New School', 'code' => 'NEW01']);

    $log = AuditLog::where('auditable_type', School::class)->where('auditable_id', $school->id)->where('action', 'created')->first();

    expect($log)->not->toBeNull()
        ->and($log->new_values['name'])->toBe('New School')
        ->and($log->actor_id)->toBe($this->actor->id)
        ->and($log->actor_label)->toBe('Acting Admin');
});

it('records an update with an old → new diff of only the changed fields', function () {
    $this->actingAs($this->actor);
    $school = School::create(['name' => 'Old Name', 'code' => 'SCH01']);

    $school->update(['name' => 'New Name']);

    $log = AuditLog::where('auditable_id', $school->id)->where('action', 'updated')->latest('id')->first();

    expect($log)->not->toBeNull()
        ->and($log->old_values)->toBe(['name' => 'Old Name'])
        ->and($log->new_values)->toBe(['name' => 'New Name'])
        ->and($log->old_values)->not->toHaveKey('code'); // unchanged field excluded
});

it('records a delete with the old values', function () {
    $this->actingAs($this->actor);
    $school = School::create(['name' => 'Doomed', 'code' => 'DEL01']);

    $school->delete();

    $log = AuditLog::where('auditable_id', $school->id)->where('action', 'deleted')->first();

    expect($log)->not->toBeNull()
        ->and($log->old_values['name'])->toBe('Doomed');
});

it('never writes credential material into the audit diff', function () {
    $this->actingAs($this->actor);

    $user = User::factory()->create();
    // Change a real field alongside the password; the diff must record the name
    // change but never the credential.
    $user->update(['name' => 'Renamed', 'password' => 'brand-new-secret']);

    $log = AuditLog::where('auditable_type', User::class)->where('auditable_id', $user->id)->where('action', 'updated')->first();

    expect($log)->not->toBeNull()
        ->and($log->new_values)->toHaveKey('name')
        ->and($log->new_values)->not->toHaveKey('password')
        ->and($log->new_values)->not->toHaveKey('remember_token');
});

it('skips the audit entirely when only excluded fields change', function () {
    $this->actingAs($this->actor);
    $user = User::factory()->create();

    $user->update(['password' => 'rotated-secret']);

    // Password is excluded and was the only change → nothing meaningful to audit.
    expect(AuditLog::where('auditable_type', User::class)->where('auditable_id', $user->id)->where('action', 'updated')->exists())
        ->toBeFalse();
});
