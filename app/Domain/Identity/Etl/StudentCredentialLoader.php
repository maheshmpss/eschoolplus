<?php

declare(strict_types=1);

namespace App\Domain\Identity\Etl;

use Illuminate\Support\Facades\Hash;

/**
 * Hashes the legacy `username_password_student` plaintext credentials into the
 * new credential shape, forcing a first-login reset (B.1#1 / S-1 — plaintext
 * passwords are a Critical; they are hashed on load and never trusted).
 *
 * Slice boundary (OQ / dictionary §9): the credential *hashing* is a Slice 1
 * security concern, but the student/parent *identities* the credentials belong
 * to are loaded in **Slice 2**. This class is therefore built and unit-tested
 * now, but {@see stage()} only transforms — it does not write — and the
 * `identity:load-student-credentials` command hard-stops until the Slice 2
 * `students` table exists. No plaintext is ever stored or logged.
 */
final class StudentCredentialLoader
{
    /**
     * Transform one legacy credential row into the staged, hashed target shape.
     * Both the student and parent passwords are hashed; the plaintext is dropped.
     * `must_reset` is always true on migration so the legacy plaintext can never
     * be used to authenticate after cutover.
     *
     * @param  array<string, mixed>  $row
     * @return array{legacy_student_id: string, login_name: string, password: string, parent_password: string|null, must_reset: bool, legacy_year: string}
     */
    public function stage(array $row): array
    {
        $studentPlain = (string) ($row['password'] ?? '');
        $parentPlain = (string) ($row['parent_password'] ?? '');

        return [
            'legacy_student_id' => trim((string) ($row['student_id'] ?? '')),
            'login_name' => trim((string) ($row['login_name'] ?? '')),
            'password' => $this->hash($studentPlain),
            'parent_password' => $parentPlain === '' ? null : $this->hash($parentPlain),
            'must_reset' => true,
            'legacy_year' => trim((string) ($row['txtYear'] ?? '')),
        ];
    }

    /**
     * Hash a plaintext credential with the app's configured hasher (bcrypt by
     * default). A blank legacy password becomes an unusable random hash so the
     * account exists but cannot be logged into until reset.
     */
    public function hash(string $plaintext): string
    {
        if ($plaintext === '') {
            $plaintext = bin2hex(random_bytes(16));
        }

        return Hash::make($plaintext);
    }
}
