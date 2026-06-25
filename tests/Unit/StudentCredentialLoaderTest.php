<?php

declare(strict_types=1);

use App\Domain\Identity\Etl\StudentCredentialLoader;
use Illuminate\Support\Facades\Hash;

/*
| The student-credential hasher is built in Slice 1 (the load itself is gated to
| Slice 2). These tests pin the security behaviour: plaintext is hashed, a reset
| is forced, and no plaintext survives.
*/

beforeEach(function () {
    $this->loader = new StudentCredentialLoader;
});

it('hashes the plaintext password and forces a first-login reset', function () {
    $staged = $this->loader->stage([
        'student_id' => 'S100',
        'login_name' => 'ravi',
        'password' => 'plain-secret',
        'parent_password' => 'parent-secret',
        'txtYear' => '202526',
    ]);

    expect($staged['must_reset'])->toBeTrue()
        ->and($staged['password'])->not->toBe('plain-secret')
        ->and(Hash::check('plain-secret', $staged['password']))->toBeTrue()
        ->and(Hash::check('parent-secret', $staged['parent_password']))->toBeTrue()
        ->and($staged['login_name'])->toBe('ravi');
});

it('never leaks plaintext into the staged record', function () {
    $staged = $this->loader->stage(['login_name' => 'x', 'password' => 'topsecret', 'student_id' => 'S1']);

    expect(json_encode($staged))->not->toContain('topsecret');
});

it('renders a blank password unusable rather than empty', function () {
    $staged = $this->loader->stage(['login_name' => 'x', 'password' => '', 'student_id' => 'S1']);

    expect($staged['password'])->not->toBe('')
        ->and(Hash::check('', $staged['password']))->toBeFalse()
        ->and($staged['parent_password'])->toBeNull();
});
