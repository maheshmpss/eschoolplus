<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Audit\Models\AuthEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::findOrCreate('Teacher', 'web');

    $this->user = User::factory()->create([
        'username' => 'ravi',
        'email' => 'ravi@example.com',
        'password' => 'secret-123',
        'is_active' => true,
    ]);
    $this->user->assignRole('Teacher');
});

function login(array $overrides = []): TestResponse
{
    return test()->postJson('/api/v1/auth/login', array_merge([
        'credential' => 'ravi',
        'password' => 'secret-123',
        'device_name' => 'pixel-7',
    ], $overrides));
}

/**
 * Make a token-authenticated request as a *fresh* request. Within a single test
 * Laravel reuses the resolved Sanctum guard across HTTP calls; flushing it
 * mirrors production, where every request re-resolves the bearer token.
 */
function asFresh(string $token)
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

// --- Token issuance ---------------------------------------------------------

it('issues a per-device token with an expiry on valid credentials', function () {
    $res = login()->assertCreated();

    $res->assertJsonStructure(['token', 'token_type', 'expires_at', 'user' => ['id', 'username', 'roles']])
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('user.roles', ['Teacher']);

    $this->assertDatabaseHas('personal_access_tokens', [
        'tokenable_id' => $this->user->id,
        'name' => 'pixel-7',
    ]);
    expect($this->user->tokens()->first()->expires_at)->not->toBeNull();
});

it('authenticates by email as well as by username', function () {
    login(['credential' => 'ravi'])->assertCreated();            // username
    login(['credential' => 'ravi@example.com'])->assertCreated(); // email
});

it('accepts the issued token on an authenticated route', function () {
    $token = login()->json('token');

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('username', 'ravi');
});

it('replaces a device token on re-login (one live token per device)', function () {
    $first = login()->json('token');
    $second = login()->json('token');

    expect($second)->not->toBe($first);
    asFresh($first)->getJson('/api/v1/auth/me')->assertUnauthorized();
    asFresh($second)->getJson('/api/v1/auth/me')->assertOk();
    expect($this->user->tokens()->where('name', 'pixel-7')->count())->toBe(1);
});

// --- Expiry & refresh -------------------------------------------------------

it('rejects an expired token', function () {
    $plain = $this->user->createToken('pixel-7', ['*'], Carbon::now()->subMinute())->plainTextToken;

    $this->withToken($plain)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('refreshes a token, rotating out the old one', function () {
    $old = login()->json('token');

    $new = $this->withToken($old)->postJson('/api/v1/auth/refresh')
        ->assertOk()
        ->json('token');

    expect($new)->not->toBe($old);
    asFresh($old)->getJson('/api/v1/auth/me')->assertUnauthorized();
    asFresh($new)->getJson('/api/v1/auth/me')->assertOk();
});

// --- Failure modes ----------------------------------------------------------

it('rejects a wrong password with a uniform 401', function () {
    login(['password' => 'wrong'])->assertUnauthorized()
        ->assertJsonPath('message', 'Invalid credentials.');
});

it('rejects an inactive user with the same 401 (no enumeration)', function () {
    $this->user->update(['is_active' => false]);

    login()->assertUnauthorized()->assertJsonPath('message', 'Invalid credentials.');
});

it('logs out by revoking the presented token', function () {
    $token = login()->json('token');

    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
    asFresh($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

// --- Lockout ----------------------------------------------------------------

it('locks out after repeated failures and returns 429 with Retry-After', function () {
    for ($i = 0; $i < 5; $i++) {
        login(['password' => 'wrong'])->assertUnauthorized();
    }

    $locked = login(['password' => 'wrong'])->assertStatus(429);
    expect($locked->headers->get('Retry-After'))->not->toBeNull();

    // Even the correct password is refused while locked.
    login()->assertStatus(429);
});

// --- Structured auth events -------------------------------------------------

it('captures login, failed, logout and lockout as structured auth events', function () {
    $token = login()->json('token');
    expect(AuthEvent::where('event_type', AuthEvent::LOGIN)->where('user_id', $this->user->id)->exists())->toBeTrue();

    $this->withToken($token)->postJson('/api/v1/auth/logout');
    expect(AuthEvent::where('event_type', AuthEvent::LOGOUT)->where('user_id', $this->user->id)->exists())->toBeTrue();

    login(['password' => 'wrong']);
    $failed = AuthEvent::where('event_type', AuthEvent::FAILED)->latest('id')->first();
    expect($failed)->not->toBeNull()
        ->and($failed->email_attempted)->toBe('ravi'); // attempted identifier retained

    for ($i = 0; $i < 5; $i++) {
        login(['password' => 'wrong']);
    }
    login(['password' => 'wrong']); // trips the lockout
    expect(AuthEvent::where('event_type', AuthEvent::LOCKOUT)->exists())->toBeTrue();
});
