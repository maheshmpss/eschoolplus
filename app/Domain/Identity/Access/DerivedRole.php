<?php

declare(strict_types=1);

namespace App\Domain\Identity\Access;

/**
 * The outcome of deriving a target RBAC role from a single legacy `users` row.
 *
 * Carries enough provenance for the privilege-drift reconciliation to enumerate
 * — never silently drop — every user: the assigned role (or null), a status, the
 * human reason, and the legacy `role_id` value when one was present but unmapped
 * (OQ-1 trace).
 */
final class DerivedRole
{
    /** Clean, confident mapping. */
    public const STATUS_ASSIGNED = 'assigned';

    /** A role was assigned but the mapping is uncertain and needs review. */
    public const STATUS_FLAGGED = 'flagged';

    /** No confident role; landed on a constrained/no-permission role pending a decision. */
    public const STATUS_QUARANTINED = 'quarantined';

    /**
     * @param  string|null  $role  the target role name, or null for "no role"
     * @param  string  $status  one of the STATUS_* constants
     * @param  string  $reason  human-readable derivation explanation
     * @param  int|null  $legacyRoleId  the legacy users.role_id, retained for trace (OQ-1)
     */
    public function __construct(
        public readonly ?string $role,
        public readonly string $status,
        public readonly string $reason,
        public readonly ?int $legacyRoleId = null,
    ) {}

    public function isAssigned(): bool
    {
        return $this->status === self::STATUS_ASSIGNED;
    }

    public function needsReview(): bool
    {
        return $this->status === self::STATUS_FLAGGED || $this->status === self::STATUS_QUARANTINED;
    }
}
