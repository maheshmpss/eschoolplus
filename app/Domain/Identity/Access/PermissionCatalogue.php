<?php

declare(strict_types=1);

namespace App\Domain\Identity\Access;

/**
 * The Slice 1 domain permission vocabulary, loaded from the reviewed, generated
 * catalogue (`database/data/slice1_permission_catalogue.php`) which mirrors
 * `docs/eSchoolPlus_Slice1_Permission_Catalogue.md`.
 *
 * Each grantable legacy screen (keyed by its legacy `submenu_id`) maps to one or
 * more `<area>.<resource>.<action>` permission strings: a base `*.view` plus the
 * explicit action buttons the legacy menubar exposed (OQ-8 — no speculative
 * CRUD). The catalogue is static so the new app never reaches back into the
 * legacy database at runtime; the legacy `submenu_id` index is retained only so
 * the migration-time reconciler can translate stored grants into permissions.
 */
final class PermissionCatalogue
{
    /** @var array<int, array{area: string, resource: string, screen: string, visibility: bool, permissions: list<string>}>|null */
    private static ?array $data = null;

    /** @return array<int, array{area: string, resource: string, screen: string, visibility: bool, permissions: list<string>}> */
    public static function submenus(): array
    {
        if (self::$data === null) {
            /** @var array<int, array{area: string, resource: string, screen: string, visibility: bool, permissions: list<string>}> $loaded */
            $loaded = require self::path();
            self::$data = $loaded;
        }

        return self::$data;
    }

    /**
     * Every distinct permission string in the catalogue, sorted and de-duplicated.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $perms = [];

        foreach (self::submenus() as $entry) {
            foreach ($entry['permissions'] as $permission) {
                $perms[$permission] = true;
            }
        }

        $keys = array_keys($perms);
        sort($keys);

        return $keys;
    }

    /**
     * The distinct permission areas (e.g. `fees`, `students`, `exams`).
     *
     * @return list<string>
     */
    public static function areas(): array
    {
        $areas = [];

        foreach (self::submenus() as $entry) {
            $areas[$entry['area']] = true;
        }

        $keys = array_keys($areas);
        sort($keys);

        return $keys;
    }

    /**
     * Every permission belonging to the given area.
     *
     * @return list<string>
     */
    public static function forArea(string $area): array
    {
        return self::filter(static fn (array $entry): bool => $entry['area'] === $area);
    }

    /**
     * Every permission for the given resources (controller tokens), across areas.
     *
     * @param  list<string>  $resources
     * @return list<string>
     */
    public static function forResources(array $resources): array
    {
        $set = array_flip($resources);

        return self::filter(static fn (array $entry): bool => isset($set[$entry['resource']]));
    }

    /**
     * The permissions a legacy screen (by `submenu_id`) grants, or an empty list
     * if the submenu is not a catalogued grantable screen (container/orphan).
     *
     * @return list<string>
     */
    public static function forSubmenu(int $submenuId): array
    {
        return self::submenus()[$submenuId]['permissions'] ?? [];
    }

    /**
     * @param  callable(array{area: string, resource: string, screen: string, visibility: bool, permissions: list<string>}): bool  $predicate
     * @return list<string>
     */
    private static function filter(callable $predicate): array
    {
        $perms = [];

        foreach (self::submenus() as $entry) {
            if (! $predicate($entry)) {
                continue;
            }

            foreach ($entry['permissions'] as $permission) {
                $perms[$permission] = true;
            }
        }

        $keys = array_keys($perms);
        sort($keys);

        return $keys;
    }

    private static function path(): string
    {
        return database_path('data/slice1_permission_catalogue.php');
    }
}
