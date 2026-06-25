<?php

declare(strict_types=1);

namespace App\Support\Rbac;

/**
 * The seeded role set (Part C.2). Refined per slice — Slice 1 maps legacy flag
 * combinations onto these. Role *names* are the single vocabulary; menus and UI
 * are derived from the permissions a role holds, never the reverse (B.1#2).
 */
final class Roles
{
    public const SUPER_ADMIN = 'Super Admin';

    public const SCHOOL_ADMIN = 'School Admin';

    public const ACCOUNTS_CASHIER = 'Accounts/Cashier';

    public const ACADEMIC_COORDINATOR = 'Academic Coordinator';

    public const TEACHER = 'Teacher';

    public const ADMISSION_CLERK = 'Admission Clerk';

    public const STORE_MANAGER = 'Store Manager';

    public const PARENT = 'Parent';

    public const STUDENT = 'Student';

    /**
     * Generic constrained staff (Slice 1, OQ-4): the safe landing for internal
     * users whose legacy designation does not map cleanly to a specific role
     * (e.g. clerical titles) and for blank/NULL-designation users who are
     * quarantined with no domain permissions until reviewed.
     */
    public const STAFF = 'Staff';

    /**
     * External users (Slice 1, OQ-3): the role exists and its grant-mapping
     * machinery is built now, but the legacy `externaluser_master` grants and
     * the external identities themselves are loaded with Slice 2.
     */
    public const EXTERNAL_USER = 'External User';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::SUPER_ADMIN,
            self::SCHOOL_ADMIN,
            self::ACCOUNTS_CASHIER,
            self::ACADEMIC_COORDINATOR,
            self::TEACHER,
            self::ADMISSION_CLERK,
            self::STORE_MANAGER,
            self::STAFF,
            self::EXTERNAL_USER,
            self::PARENT,
            self::STUDENT,
        ];
    }
}
