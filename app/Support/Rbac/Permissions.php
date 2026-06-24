<?php

declare(strict_types=1);

namespace App\Support\Rbac;

/**
 * The platform-level permission vocabulary seeded by Slice 0. Business slices
 * register their own domain permissions (e.g. `fees.receipt.create`) on top of
 * these. Permission strings are `<area>.<thing>.<action>`.
 *
 * Authorisation is deny-by-default: an action is allowed only if the actor's
 * role explicitly holds the corresponding permission (Gate grants super-admin
 * everything via a global before-check).
 */
final class Permissions
{
    public const SYSTEM_DASHBOARD_VIEW = 'platform.dashboard.view';

    public const AUDIT_VIEW = 'platform.audit.view';

    public const AUTH_EVENTS_VIEW = 'platform.auth_events.view';

    public const ETL_RUN = 'platform.etl.run';

    public const NOTIFICATIONS_SEND = 'platform.notifications.send';

    public const SCHOOLS_MANAGE = 'platform.schools.manage';

    public const USERS_MANAGE = 'platform.users.manage';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::SYSTEM_DASHBOARD_VIEW,
            self::AUDIT_VIEW,
            self::AUTH_EVENTS_VIEW,
            self::ETL_RUN,
            self::NOTIFICATIONS_SEND,
            self::SCHOOLS_MANAGE,
            self::USERS_MANAGE,
        ];
    }

    /**
     * Default role → permission grants for the platform layer. Domain slices
     * extend these for their own roles/permissions.
     *
     * @return array<string, list<string>>
     */
    public static function defaultGrants(): array
    {
        return [
            // Super Admin is granted everything by the Gate::before check, so it
            // needs no explicit rows — listing none keeps intent clear.
            Roles::SUPER_ADMIN => [],

            Roles::SCHOOL_ADMIN => [
                self::SYSTEM_DASHBOARD_VIEW,
                self::AUDIT_VIEW,
                self::AUTH_EVENTS_VIEW,
                self::USERS_MANAGE,
                // Manage their own school's record; the tenant scope keeps this
                // confined to their school_id (creating new schools is reserved
                // for the super-admin via the Gate before-check).
                self::SCHOOLS_MANAGE,
            ],

            Roles::ACCOUNTS_CASHIER => [
                self::SYSTEM_DASHBOARD_VIEW,
            ],

            Roles::ACADEMIC_COORDINATOR => [
                self::SYSTEM_DASHBOARD_VIEW,
            ],

            Roles::TEACHER => [
                self::SYSTEM_DASHBOARD_VIEW,
            ],

            Roles::ADMISSION_CLERK => [
                self::SYSTEM_DASHBOARD_VIEW,
            ],

            Roles::STORE_MANAGER => [
                self::SYSTEM_DASHBOARD_VIEW,
            ],

            Roles::PARENT => [],
            Roles::STUDENT => [],
        ];
    }
}
