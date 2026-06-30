<?php

declare(strict_types=1);

namespace App\Domain\Students;

use App\Domain\Students\Demo\Console\SeedDemoStudentsCommand;
use App\Domain\Students\Etl\Console\ImportLegacyStudentsCommand;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Policies\StudentPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Slice 2 Students domain: policies and console commands. Consumes the
 * Slice 0 platform (tenancy, RBAC, audit, sequence) and the Slice 1 identity
 * model; it never re-implements them.
 */
final class StudentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Student::class, StudentPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                SeedDemoStudentsCommand::class,
                ImportLegacyStudentsCommand::class,
            ]);
        }
    }
}
