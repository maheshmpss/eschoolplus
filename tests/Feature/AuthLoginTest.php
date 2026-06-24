<?php

declare(strict_types=1);

use App\Livewire\Auth\Login;
use App\Models\User;
use App\Support\Audit\Models\AuthEvent;
use App\Support\Rbac\Roles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->email = config('platform.super_admin.email');
    $this->password = config('platform.super_admin.password');
});

it('seeds a super admin with the Super Admin role', function () {
    $admin = User::where('email', $this->email)->first();

    expect($admin)->not->toBeNull()
        ->and($admin->hasRole(Roles::SUPER_ADMIN))->toBeTrue()
        ->and($admin->isSuperAdmin())->toBeTrue();
});

it('lets the seeded super admin log in (DoD)', function () {
    Livewire::test(Login::class)
        ->set('email', $this->email)
        ->set('password', $this->password)
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticated();
});

it('records a structured login auth event', function () {
    Livewire::test(Login::class)
        ->set('email', $this->email)
        ->set('password', $this->password)
        ->call('authenticate');

    expect(AuthEvent::where('event_type', AuthEvent::LOGIN)->exists())->toBeTrue();
});

it('rejects a wrong password and records a failed auth event', function () {
    Livewire::test(Login::class)
        ->set('email', $this->email)
        ->set('password', 'wrong-password')
        ->call('authenticate')
        ->assertHasErrors('email');

    $this->assertGuest();
    expect(AuthEvent::where('event_type', AuthEvent::FAILED)->exists())->toBeTrue();
});

it('refuses login for an inactive user', function () {
    $user = User::factory()->create(['is_active' => false, 'password' => bcrypt('secret')]);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'secret')
        ->call('authenticate')
        ->assertHasErrors('email');

    $this->assertGuest();
});

it('redirects guests away from the dashboard', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});
