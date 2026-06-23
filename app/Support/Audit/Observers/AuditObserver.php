<?php

declare(strict_types=1);

namespace App\Support\Audit\Observers;

use App\Models\User;
use App\Support\Audit\Models\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Writes an {@see AuditLog} row for every persisted change on an auditable
 * model, capturing the old→new diff plus actor / tenant / request context.
 *
 * Updates with no meaningful (non-excluded) change are skipped so the trail
 * stays signal, not noise.
 */
class AuditObserver
{
    public function created(Model $model): void
    {
        $new = $this->filter($model, $model->getAttributes());

        $this->record($model, 'created', null, $new);
    }

    public function updated(Model $model): void
    {
        $changed = $this->filter($model, $model->getChanges());

        if ($changed === []) {
            return;
        }

        $old = [];
        foreach (array_keys($changed) as $key) {
            $old[$key] = $model->getOriginal($key);
        }

        $this->record($model, 'updated', $old, $changed);
    }

    public function deleted(Model $model): void
    {
        $old = $this->filter($model, $model->getOriginal());

        $this->record($model, 'deleted', $old, null);
    }

    public function restored(Model $model): void
    {
        $new = $this->filter($model, $model->getAttributes());

        $this->record($model, 'restored', null, $new);
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function record(Model $model, string $action, ?array $old, ?array $new): void
    {
        $context = app(TenantContext::class);
        $actor = Auth::user();
        $actorLabel = $actor instanceof User ? ($actor->name ?? $actor->email) : null;

        AuditLog::create([
            'actor_id' => $actor?->getAuthIdentifier(),
            'actor_label' => $actorLabel,
            'school_id' => $context->schoolId(),
            'academic_year_id' => $context->academicYearId(),
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'action' => $action,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $this->requestValue(fn () => Request::ip()),
            'user_agent' => $this->requestValue(fn () => substr((string) Request::userAgent(), 0, 512)),
            'url' => $this->requestValue(fn () => substr((string) Request::fullUrl(), 0, 512)),
            'method' => $this->requestValue(fn () => Request::method()),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function filter(Model $model, array $attributes): array
    {
        $excluded = method_exists($model, 'auditExcluded') ? $model->auditExcluded() : [];

        return array_diff_key($attributes, array_flip($excluded));
    }

    private function requestValue(callable $resolver): ?string
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return null;
        }

        try {
            $value = $resolver();

            return $value === null ? null : (string) $value;
        } catch (\Throwable) {
            return null;
        }
    }
}
