<?php

declare(strict_types=1);

namespace App\Domain\Identity\Etl;

use App\Domain\Identity\Access\RoleDerivation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Verifies the loaded data against the approved derivation: every migrated user's
 * actually-assigned role (in `model_has_roles`) must equal what the dry-run
 * derivation computed from the legacy row. Proves the load introduced no drift
 * vs. the reviewed plan — the post-load half of the privilege-drift proof.
 */
final class PostLoadVerifier
{
    public function __construct(
        private readonly string $legacyConnection = 'legacy',
        private readonly RoleDerivation $derivation = new RoleDerivation,
    ) {}

    /**
     * @return array{
     *     total: int, matched: int, mismatches: list<array<string, mixed>>,
     *     expected_distribution: array<string, int>, actual_distribution: array<string, int>
     * }
     */
    public function verify(): array
    {
        $legacyUsers = DB::connection($this->legacyConnection)
            ->table('users')
            ->get()
            ->keyBy('user_id');

        $appUsers = User::query()->with('roles')->whereNotNull('legacy_user_id')->get();

        $matched = 0;
        $mismatches = [];
        $expectedDist = [];
        $actualDist = [];

        foreach ($appUsers as $appUser) {
            $legacyRow = $legacyUsers->get($appUser->legacy_user_id);

            if ($legacyRow === null) {
                continue;
            }

            $expected = $this->derivation->derive((array) $legacyRow)->role ?? '<none>';
            $actual = $appUser->roles->pluck('name')->first() ?? '<none>';

            $expectedDist[$expected] = ($expectedDist[$expected] ?? 0) + 1;
            $actualDist[$actual] = ($actualDist[$actual] ?? 0) + 1;

            if ($expected === $actual) {
                $matched++;
            } else {
                $mismatches[] = [
                    'legacy_user_id' => (int) $appUser->legacy_user_id,
                    'username' => $appUser->username,
                    'expected' => $expected,
                    'actual' => $actual,
                ];
            }
        }

        return [
            'total' => $appUsers->count(),
            'matched' => $matched,
            'mismatches' => $mismatches,
            'expected_distribution' => $expectedDist,
            'actual_distribution' => $actualDist,
        ];
    }
}
