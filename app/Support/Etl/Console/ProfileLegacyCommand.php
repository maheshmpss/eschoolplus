<?php

declare(strict_types=1);

namespace App\Support\Etl\Console;

use App\Support\Etl\Models\EtlRun;
use App\Support\Etl\Profiling\DataQualityProfiler;
use App\Support\Etl\Profiling\ProfileConfig;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Profiles the read-only legacy database and writes a data-quality report
 * (JSON + Markdown) to storage/app/etl. This is the Slice 0 DoD deliverable.
 */
final class ProfileLegacyCommand extends Command
{
    protected $signature = 'etl:profile {--connection=legacy}';

    protected $description = 'Profile the legacy database for data-quality issues and emit a report';

    public function handle(): int
    {
        $profiler = new DataQualityProfiler($this->option('connection'));
        $report = $profiler->profile(ProfileConfig::eschoolplus());

        $stamp = Carbon::now()->format('Ymd_His');
        $jsonPath = "etl/legacy-profile-{$stamp}.json";
        $mdPath = "etl/legacy-profile-{$stamp}.md";

        Storage::disk('local')->put($jsonPath, $report->toJson());
        Storage::disk('local')->put($mdPath, $report->toMarkdown());

        EtlRun::query()->updateOrCreate(
            ['run_key' => "profile:{$stamp}"],
            [
                'kind' => 'profile',
                'status' => 'completed',
                'summary' => $report->toArray()['totals'],
                'started_at' => Carbon::now(),
                'finished_at' => Carbon::now(),
            ],
        );

        $this->info('Legacy data-quality profile written:');
        $this->line('  '.Storage::disk('local')->path($jsonPath));
        $this->line('  '.Storage::disk('local')->path($mdPath));
        $this->newLine();

        $this->table(
            ['Category', 'Findings'],
            collect($report->toArray()['totals'])->map(fn ($n, $k) => [$k, $n])->values()->all(),
        );

        return self::SUCCESS;
    }
}
