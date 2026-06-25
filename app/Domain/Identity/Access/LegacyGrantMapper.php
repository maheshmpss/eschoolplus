<?php

declare(strict_types=1);

namespace App\Domain\Identity\Access;

/**
 * Translates the legacy grant schemes into the new permission vocabulary:
 *  - `user_master.submenu_master` — a CSV of legacy `submenu_id`s = screen-level
 *    access; each resolves (via the catalogue) to that screen's permissions.
 *  - `externaluser_master` — a `(submenu_id, button_name)` pair where button_name
 *    is a CSV of action labels (View/Create/Update/Delete + the catalogue extras).
 *
 * This is the menu-code → permission reconciliation logic. Note (OQ-8): the
 * catalogue only mints `*.view` + explicit button actions, so `externaluser_master`
 * Create/Update/Delete labels translate to permission strings that are NOT yet in
 * `PermissionCatalogue::all()`. That is intentional — those grants are deferred to
 * Slice 2 with the external identities (OQ-3); this mapper still emits them so the
 * deferral is auditable, and callers can separate catalogued vs. not-yet-minted.
 */
final class LegacyGrantMapper
{
    /** Legacy button label → permission action slug. */
    private const ACTION_SLUGS = [
        'View' => 'view',
        'Create' => 'create',
        'Update' => 'update',
        'Delete' => 'delete',
        'Export' => 'export',
        'Print' => 'print',
        'Pay Fee' => 'pay',
        'Refund Fee' => 'refund',
        'Transfer' => 'transfer',
        'Approve' => 'approve',
        'Fulfill' => 'fulfill',
        'Move To Receipt' => 'move_to_receipt',
        'Manage Item' => 'manage',
        'Save Details' => 'edit',
        'Save RollNo' => 'assign_rollno',
        'Search' => 'search',
    ];

    /**
     * Permissions implied by a `user_master.submenu_master` CSV (screen access).
     *
     * @return list<string>
     */
    public function fromUserMasterSubmenus(?string $submenuCsv): array
    {
        $perms = [];

        foreach ($this->ids($submenuCsv) as $submenuId) {
            foreach (PermissionCatalogue::forSubmenu($submenuId) as $permission) {
                $perms[$permission] = true;
            }
        }

        return $this->sortedKeys($perms);
    }

    /**
     * Permissions implied by one `externaluser_master` row. Resolves the screen's
     * area+resource from the catalogue, then applies each button label as an
     * action. Returns strings that may fall outside the current catalogue (the
     * deferred CRUD labels) — use {@see PermissionCatalogue::all()} to partition.
     *
     * @return list<string>
     */
    public function fromExternalGrant(int $submenuId, ?string $buttonCsv): array
    {
        $entry = PermissionCatalogue::submenus()[$submenuId] ?? null;

        if ($entry === null) {
            return [];
        }

        $prefix = $entry['area'].'.'.$entry['resource'].'.';
        $perms = [];

        foreach ($this->labels($buttonCsv) as $label) {
            $slug = self::ACTION_SLUGS[$label] ?? null;

            if ($slug !== null) {
                $perms[$prefix.$slug] = true;
            }
        }

        return $this->sortedKeys($perms);
    }

    /**
     * @return list<int>
     */
    private function ids(?string $csv): array
    {
        $ids = [];

        foreach (explode(',', (string) $csv) as $token) {
            $token = trim($token);

            if ($token !== '' && ctype_digit($token)) {
                $ids[] = (int) $token;
            }
        }

        return $ids;
    }

    /**
     * @return list<string>
     */
    private function labels(?string $csv): array
    {
        $labels = [];

        foreach (explode(',', (string) $csv) as $token) {
            $token = trim($token);

            if ($token !== '') {
                $labels[] = $token;
            }
        }

        return $labels;
    }

    /**
     * @param  array<string, true>  $set
     * @return list<string>
     */
    private function sortedKeys(array $set): array
    {
        $keys = array_keys($set);
        sort($keys);

        return $keys;
    }
}
