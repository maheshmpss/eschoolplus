<?php

declare(strict_types=1);

namespace App\Support\Audit\Concerns;

use App\Support\Audit\Models\AuditLog;
use App\Support\Audit\Observers\AuditObserver;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Opt a model into the structured audit trail. Attach this trait and every
 * create/update/delete is recorded with an old→new diff by {@see AuditObserver}.
 *
 * Exclude sensitive or noisy attributes by declaring:
 *   protected array $auditExclude = ['password', 'remember_token'];
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::observe(AuditObserver::class);
    }

    /**
     * Attributes that must never appear in the diff (always merged with the
     * model timestamps). Override $auditExclude on the model to extend.
     *
     * @return list<string>
     */
    public function auditExcluded(): array
    {
        $modelExclude = property_exists($this, 'auditExclude') ? $this->auditExclude : [];

        return array_values(array_unique(array_merge(
            $modelExclude,
            [$this->getCreatedAtColumn(), $this->getUpdatedAtColumn()],
        )));
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable');
    }
}
