<?php

declare(strict_types=1);

namespace App\Domain\Identity\Access;

/**
 * The Slice 2 PRODUCT action-permission vocabulary, loaded from the reviewed,
 * frozen list (`database/data/slice2_product_permissions.php`).
 *
 * These are the `create`/`update`/`delete` (+ e-comm `fulfill`) permissions the
 * new product needs to manage its resources. They are minted as a deliberate
 * product decision under ADR-014 (Path B / ADR-009) — NOT a replay of the legacy
 * per-user `externaluser_master` grants. They are kept separate from
 * {@see PermissionCatalogue} because that Slice-1 catalogue is intentionally
 * view-only (OQ-8: no speculative CRUD); this is the later, deliberate CRUD set.
 */
final class ProductPermissionCatalogue
{
    /** @var list<string>|null */
    private static ?array $data = null;

    /**
     * Every product action permission, sorted and de-duplicated.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        if (self::$data === null) {
            /** @var list<string> $loaded */
            $loaded = require self::path();

            $set = [];
            foreach ($loaded as $permission) {
                $set[$permission] = true;
            }

            $keys = array_keys($set);
            sort($keys);
            self::$data = $keys;
        }

        return self::$data;
    }

    private static function path(): string
    {
        return database_path('data/slice2_product_permissions.php');
    }
}
