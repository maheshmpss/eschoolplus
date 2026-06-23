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
            self::PARENT,
            self::STUDENT,
        ];
    }
}
