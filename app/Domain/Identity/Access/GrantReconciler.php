<?php

declare(strict_types=1);

namespace App\Domain\Identity\Access;

use App\Support\Rbac\Permissions;
use App\Support\Rbac\Roles;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Dry-run reconciliation of the legacy permission schemes against the new
 * role/permission model. Reads the legacy database **read-only** and writes
 * nothing — this is the evidence produced before the second HALT (the real
 * grant load), proving the migration carries no privilege drift.
 *
 * It establishes, for the reconcilable population:
 *  - every live user maps to a derived role or is explicitly quarantined
 *    (no silent drop);
 *  - no user is auto-promoted to Super Admin (deny-direction, OQ-2);
 *  - for users carrying explicit legacy grants, the derived role's permissions
 *    are a superset of the legacy grants (no privilege loss);
 *  - the orphaned and deferred buckets are enumerated with counts.
 */
final class GrantReconciler
{
    public function __construct(
        private readonly string $connection = 'legacy',
        private readonly RoleDerivation $derivation = new RoleDerivation,
        private readonly LegacyGrantMapper $mapper = new LegacyGrantMapper,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function reconcile(): array
    {
        $db = DB::connection($this->connection);

        $users = $db->table('users')
            ->select(['user_id', 'username', 'user_type', 'master_admin', 'location_admin', 'staff_designation', 'role_id'])
            ->get();

        /** @var array<int, DerivedRole> $derived */
        $derived = [];
        $roleDistribution = [];
        $quarantined = [];
        $superAdminCount = 0;

        foreach ($users as $user) {
            $row = (array) $user;
            $result = $this->derivation->derive($row);
            $derived[(int) $user->user_id] = $result;

            $roleKey = $result->role ?? '<none>';
            $roleDistribution[$roleKey][$result->status] = ($roleDistribution[$roleKey][$result->status] ?? 0) + 1;

            if ($result->role === Roles::SUPER_ADMIN) {
                $superAdminCount++;
            }

            if ($result->needsReview()) {
                $quarantined[] = [
                    'user_id' => (int) $user->user_id,
                    'status' => $result->status,
                    'role' => $result->role,
                    'reason' => $result->reason,
                ];
            }
        }

        return [
            'connection' => $this->connection,
            'live_user_count' => $users->count(),
            'role_distribution' => $roleDistribution,
            'super_admin_count' => $superAdminCount,
            'quarantined' => $quarantined,
            'drift' => $this->reconcileUserMaster($db, $derived),
            'user_master' => $this->summariseUserMaster($db),
            'externaluser_master' => $this->summariseExternalUsers($db),
            'user_authorisations' => $this->summariseAuthorisations($db),
            'catalogue_integrity' => $this->catalogueIntegrity(),
        ];
    }

    /**
     * Per-user drift for live users carrying explicit `user_master` grants:
     * legacy screen-access permissions vs. the derived role's permission set.
     *
     * @param  array<int, DerivedRole>  $derived
     * @return list<array<string, mixed>>
     */
    private function reconcileUserMaster(Connection $db, array $derived): array
    {
        if (! $this->hasTable($db, 'user_master')) {
            return [];
        }

        $drift = [];

        $rows = $db->table('user_master')->select(['user_id', 'submenu_master'])->get();

        foreach ($rows as $row) {
            $userId = (int) $row->user_id;
            $result = $derived[$userId] ?? null;

            if ($result === null) {
                continue; // orphaned legacy grant — summarised separately, not silently dropped
            }

            $legacy = $this->mapper->fromUserMasterSubmenus($row->submenu_master);
            $new = $this->permissionsForRole($result->role);
            $missing = array_values(array_diff($legacy, $new));

            $drift[] = [
                'user_id' => $userId,
                'role' => $result->role,
                'legacy_permission_count' => count($legacy),
                'new_permission_count' => count($new),
                'missing' => $missing, // privilege LOSS — must be empty
            ];
        }

        return $drift;
    }

    /**
     * @return array<string, mixed>
     */
    private function summariseUserMaster(Connection $db): array
    {
        if (! $this->hasTable($db, 'user_master')) {
            return ['total' => 0, 'live' => 0, 'orphaned' => 0, 'orphaned_user_ids' => []];
        }

        $total = $db->table('user_master')->count();
        $live = $db->table('user_master as um')
            ->join('users as u', 'u.user_id', '=', 'um.user_id')
            ->count();
        $orphaned = $db->table('user_master as um')
            ->leftJoin('users as u', 'u.user_id', '=', 'um.user_id')
            ->whereNull('u.user_id')
            ->pluck('um.user_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return [
            'total' => $total,
            'live' => $live,
            'orphaned' => count($orphaned),
            'orphaned_user_ids' => $orphaned,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summariseExternalUsers(Connection $db): array
    {
        if (! $this->hasTable($db, 'externaluser_master')) {
            return ['rows' => 0, 'status' => 'deferred-slice-2'];
        }

        $rows = $db->table('externaluser_master')->count();
        $distinctUsers = $db->table('externaluser_master')->distinct()->count('user_id');
        $liveUsers = $db->table('externaluser_master as em')
            ->join('users as u', 'u.user_id', '=', 'em.user_id')
            ->distinct()
            ->count('em.user_id');

        // Reconcile the mapping LOGIC on a sample row (OQ-3: prove translation
        // works now; the load itself is deferred to Slice 2).
        $sampleRow = $db->table('externaluser_master')
            ->whereNotNull('button_name')
            ->where('button_name', '<>', '')
            ->orderBy('id')
            ->first();

        $sample = null;
        if ($sampleRow !== null) {
            $mapped = $this->mapper->fromExternalGrant((int) $sampleRow->submenu_id, $sampleRow->button_name);
            $catalogued = array_values(array_intersect($mapped, PermissionCatalogue::all()));
            $deferredCrud = array_values(array_diff($mapped, PermissionCatalogue::all()));
            $sample = [
                'submenu_id' => (int) $sampleRow->submenu_id,
                'button_name' => $sampleRow->button_name,
                'mapped_permissions' => $mapped,
                'catalogued_now' => $catalogued,
                'deferred_crud' => $deferredCrud,
            ];
        }

        return [
            'rows' => $rows,
            'distinct_users' => $distinctUsers,
            'live_users' => $liveUsers,
            'orphaned_users' => $distinctUsers - $liveUsers,
            'status' => 'deferred-slice-2',
            'sample_mapping' => $sample,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summariseAuthorisations(Connection $db): array
    {
        if (! $this->hasTable($db, 'user_authorisations')) {
            return ['rows' => 0, 'distinct_usernames' => 0, 'resolved_live' => 0, 'status' => 'deferred'];
        }

        $rows = $db->table('user_authorisations')->count();
        $distinct = $db->table('user_authorisations')->distinct()->count('txtUserName');
        $resolved = $db->table('user_authorisations as ua')
            ->join('users as u', 'u.username', '=', 'ua.txtUserName')
            ->distinct()
            ->count('u.user_id');

        return [
            'rows' => $rows,
            'distinct_usernames' => $distinct,
            'resolved_live' => $resolved,
            'status' => 'deferred',
        ];
    }

    /**
     * Every permission referenced by the domain role map must exist in the
     * catalogue — guards against typos / dangling grants.
     *
     * @return array<string, mixed>
     */
    private function catalogueIntegrity(): array
    {
        $catalogue = array_flip(PermissionCatalogue::all());
        $dangling = [];

        foreach (RolePermissionMap::grants() as $role => $permissions) {
            foreach ($permissions as $permission) {
                if (! isset($catalogue[$permission])) {
                    $dangling[] = ['role' => $role, 'permission' => $permission];
                }
            }
        }

        return [
            'catalogue_permission_count' => count($catalogue),
            'dangling_role_permissions' => $dangling, // must be empty
        ];
    }

    /**
     * The full permission set a derived role grants = domain grants + platform
     * grants. Super Admin (everything via Gate::before) and a null role yield no
     * explicit rows.
     *
     * @return list<string>
     */
    private function permissionsForRole(?string $role): array
    {
        if ($role === null) {
            return [];
        }

        $domain = RolePermissionMap::grants()[$role] ?? [];
        $platform = Permissions::defaultGrants()[$role] ?? [];

        $set = [];
        foreach ([...$domain, ...$platform] as $permission) {
            $set[$permission] = true;
        }

        $keys = array_keys($set);
        sort($keys);

        return $keys;
    }

    private function hasTable(Connection $db, string $table): bool
    {
        return $db->getSchemaBuilder()->hasTable($table);
    }
}
