<?php

declare(strict_types=1);

namespace App\Support\Etl\Console;

use App\Support\Etl\Mapping\MappingScaffolder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Scaffolds a field-mapping dictionary entry for a legacy table by introspecting
 * its columns on the read-only connection. The engineer fills in targets and
 * transforms; the result is reviewed as part of a slice's Definition of Ready.
 */
final class FieldMapCommand extends Command
{
    protected $signature = 'etl:field-map {table} {--target=} {--connection=legacy}';

    protected $description = 'Scaffold a field-mapping dictionary entry for a legacy table';

    public function handle(): int
    {
        $table = (string) $this->argument('table');

        $scaffolder = new MappingScaffolder($this->option('connection'));
        $mapping = $scaffolder->scaffold($table, $this->option('target'));

        $markdown = $mapping->toMarkdown();
        $path = "etl/field-map-{$table}.md";
        Storage::disk('local')->put($path, $markdown);

        $this->info("Field-mapping scaffold for `{$table}` written to:");
        $this->line('  '.Storage::disk('local')->path($path));
        $this->newLine();
        $this->line($markdown);

        return self::SUCCESS;
    }
}
