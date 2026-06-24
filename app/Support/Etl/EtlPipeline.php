<?php

declare(strict_types=1);

namespace App\Support\Etl;

use App\Support\Etl\Models\EtlRun;
use App\Support\Etl\Models\QuarantineRecord;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Runs an Extract → Transform → Load pipeline in idempotent batches. Each row is
 * transformed; a {@see RejectRecord} (or any transform error) routes the row to
 * quarantine with a reason code instead of aborting the run. Outcomes are
 * recorded in an {@see EtlRun} for traceability.
 */
final class EtlPipeline
{
    public function __construct(
        private readonly AbstractExtractor $extractor,
        private readonly AbstractTransformer $transformer,
        private readonly AbstractLoader $loader,
    ) {}

    /**
     * @return array{run_key: string, read: int, loaded: int, quarantined: int}
     */
    public function run(string $runKey, int $chunkSize = 1000, ?string $recordKeyField = null): array
    {
        $run = EtlRun::query()->updateOrCreate(
            ['run_key' => $runKey],
            ['kind' => 'migrate', 'source_table' => $this->extractor->sourceTable(), 'status' => 'running', 'started_at' => Carbon::now()],
        );

        // Idempotent re-run: clear prior quarantine for this run key.
        QuarantineRecord::query()->where('run_key', $runKey)->delete();

        $read = $loaded = $quarantined = 0;

        foreach ($this->extractor->extract($chunkSize) as $row) {
            $read++;

            try {
                $transformed = $this->transformer->transform($row);
                $this->loader->load($transformed);
                $loaded++;
            } catch (RejectRecord $e) {
                $this->quarantine($runKey, $row, $e->reasonCode, $e->getMessage(), $recordKeyField);
                $quarantined++;
            } catch (Throwable $e) {
                $this->quarantine($runKey, $row, 'transform_error', $e->getMessage(), $recordKeyField);
                $quarantined++;
            }
        }

        $run->update([
            'status' => 'completed',
            'records_read' => $read,
            'records_loaded' => $loaded,
            'records_quarantined' => $quarantined,
            'finished_at' => Carbon::now(),
        ]);

        return ['run_key' => $runKey, 'read' => $read, 'loaded' => $loaded, 'quarantined' => $quarantined];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function quarantine(string $runKey, array $row, string $code, string $reason, ?string $keyField): void
    {
        QuarantineRecord::create([
            'run_key' => $runKey,
            'source_table' => $this->extractor->sourceTable(),
            'target_table' => $this->loader->targetTable(),
            'record_key' => $keyField !== null ? (string) ($row[$keyField] ?? '') : null,
            'reason_code' => $code,
            'reason' => $reason,
            'payload' => $row,
        ]);
    }
}
