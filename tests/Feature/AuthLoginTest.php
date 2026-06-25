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

it('lets the seeded super admin log in by email (DoD)', function () {
    Livewire::test(Login::class)
        ->set('credential', $this->email)
        ->set('password', $this->password)
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticated();
});

it('lets a user log in by username', function () {
    User::factory()->create([
        'username' => 'jdoe',
        'password' => 'secret-123',
        'is_active' => true,
    ]);

    Livewire::test(Login::class)
        ->set('credential', 'jdoe')
        ->set('password', 'secret-123')
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticated();
});

it('records a structured login auth event', function () {
    Livewire::test(Login::class)
        ->set('credential', $this->email)
        ->set('password', $this->password)
        ->call('authenticate');

    expect(AuthEvent::where('event_type', AuthEvent::LOGIN)->exists())->toBeTrue();
});

it('rejects a wrong password and records a failed auth event', function () {
    Livewire::test(Login::class)
        ->set('credential', $this->email)
        ->set('password', 'wrong-password')
        ->call('authenticate')
        ->assertHasErrors('credential');

    $this->assertGuest();
    expect(AuthEvent::where('event_type', AuthEvent::FAILED)->exists())->toBeTrue();
});

it('refuses login for an inactive user', function () {
    $user = User::factory()->create(['is_active' => false, 'password' => bcrypt('secret')]);

    Livewire::test(Login::class)
        ->set('credential', $user->email)
        ->set('password', 'secret')
        ->call('authenticate')
        ->assertHasErrors('credential');

    $this->assertGuest();
});

it('redirects guests away from the dashboard', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('sends the root route to login for guests and the dashboard for authenticated users', function () {
    $this->get('/')->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())->get('/')->assertRedirect(route('dashboard'));
});
