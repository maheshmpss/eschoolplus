<?php

declare(strict_types=1);

namespace App\Support\Etl\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $run_key
 * @property string $kind
 * @property array<string, mixed>|null $summary
 */
class EtlRun extends Model
{
    protected $table = 'etl_runs';

    protected $fillable = [
        'run_key',
        'kind',
        'source_table',
        'status',
        'records_read',
        'records_loaded',
        'records_quarantined',
        'summary',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
