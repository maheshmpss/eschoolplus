<?php

declare(strict_types=1);

namespace App\Domain\Identity\Etl\Console;

use App\Domain\Identity\Etl\StudentCredentialLoader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Loads the hashed student/parent credentials. Gated to Slice 2: the credential
 * hashing logic ({@see StudentCredentialLoader}) is
 * built and tested in Slice 1, but the `students` identities the credentials
 * attach to are migrated in Slice 2. The command hard-stops until that table
 * exists so no orphaned or plaintext-derived credential can be written early.
 */
final class LoadStudentCredentialsCommand extends Command
{
    protected $signature = 'identity:load-student-credentials {--connection=legacy}';

    protected $description = 'Load hashed student/parent credentials (GATED to Slice 2 until the students table exists)';

    public function handle(): int
    {
        if (! Schema::hasTable('students')) {
            $this->warn('Gated to Slice 2: the `students` table does not exist yet.');
            $this->line('The credential hashing loader (StudentCredentialLoader) is built, reconciled, and unit-tested.');
            $this->line('Execution unlocks once Slice 2 migrates student identities; every credential will be');
            $this->line('hashed with a forced first-login reset (no legacy plaintext is ever trusted).');

            return self::SUCCESS;
        }

        $this->error('students table present, but the Slice 2 credential load routine is not wired in Slice 1.');

        return self::FAILURE;
    }
}
