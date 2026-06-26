<?php

declare(strict_types=1);

namespace App\Domain\Identity\Access;

use Illuminate\Support\Facades\DB;

/**
 * Read-only analysis of the deferred `externaluser_master` grant load (Slice 2,
 * HALT-b "build + present for review"). It writes NOTHING — it computes exactly
 * what a load WOULD grant and, crucially, which NEW permissions would have to be
 * minted, so the privilege expansion can be reviewed before anything is wired
 * (halt-point 1: privilege-affecting wiring).
 *
 * For each `externaluser_master` row it resolves the owner (user_id →
 * users.legacy_user_id) and maps (submenu_id, button_name) → permissions via
 * {@see LegacyGrantMapper}, partitioning each permission into:
 *  - **catalogued** — already in {@see PermissionCatalogue::all()} (loadable now);
 *  - **to-mint** — a CRUD/action permission not yet minted (the review subject).
 *
 * Deny-direction: rows whose user does not resolve to a loaded user are reported
 * as unresolved (quarantine candidates), never guessed.
 */
final class ExternalGrantAnalyzer
{
    public const SOURCE_TABLE = 'externaluser_master';

    public function __construct(private readonly LegacyGrantMapper $mapper) {}

    /**
     * @return array<string, mixed>
     */
    public function analyze(string $connection = 'legacy'): array
    {
        $legacy = DB::connection($connection);
        $catalogue = array_fill_keys(PermissionCatalogue::all(), true);

        // legacy user_id => app users.id
        $userMap = DB::table('users')->whereNotNull('legacy_user_id')->pluck('id', 'legacy_user_id')->all();

        $rows = 0;
        $resolvedRows = 0;
        $unresolvedUsers = [];
        $resolvedUsers = [];
        $toMint = [];        // permission => true
        $catalogued = [];    // permission => true
        $grantsPerUser = []; // app user id => set of permissions

        foreach ($legacy->table(self::SOURCE_TABLE)->orderBy('id')->cursor() as $raw) {
            $row = (array) $raw;
            $rows++;
            $legacyUserId = (int) $row['user_id'];

            if (! isset($userMap[$legacyUserId])) {
                $unresolvedUsers[$legacyUserId] = true;

                continue;
            }
            $resolvedRows++;
            $appUserId = (int) $userMap[$legacyUserId];
            $resolvedUsers[$appUserId] = true;

            foreach ($this->mapper->fromExternalGrant((int) $row['submenu_id'], (string) $row['button_name']) as $perm) {
                $grantsPerUser[$appUserId][$perm] = true;
                if (isset($catalogue[$perm])) {
                    $catalogued[$perm] = true;
                } else {
                    $toMint[$perm] = true;
                }
            }
        }

        $toMintList = array_keys($toMint);
        sort($toMintList);
        $cataloguedList = array_keys($catalogued);
        sort($cataloguedList);

        return [
            'source_rows' => $rows,
            'resolved_rows' => $resolvedRows,
            'unresolved_rows' => $rows - $resolvedRows,
            'resolved_users' => count($resolvedUsers),
            'unresolved_users' => count($unresolvedUsers),
            'permissions_catalogued' => count($cataloguedList),
            'permissions_to_mint' => count($toMintList),
            'to_mint' => $toMintList,
            'to_mint_by_action' => $this->groupByAction($toMintList),
            'max_grants_for_one_user' => $grantsPerUser === [] ? 0 : max(array_map('count', $grantsPerUser)),
        ];
    }

    /**
     * @param  list<string>  $permissions
     * @return array<string, int> action slug => count of new permissions
     */
    private function groupByAction(array $permissions): array
    {
        $byAction = [];
        foreach ($permissions as $perm) {
            $action = substr((string) strrchr($perm, '.'), 1);
            $byAction[$action] = ($byAction[$action] ?? 0) + 1;
        }
        ksort($byAction);

        return $byAction;
    }
}
