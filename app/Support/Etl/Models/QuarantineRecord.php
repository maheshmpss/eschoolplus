<?php

declare(strict_types=1);

namespace App\Support\Etl\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $source_table
 * @property string $reason_code
 * @property array<string, mixed>|null $payload
 */
class QuarantineRecord extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'etl_quarantine';

    protected $fillable = [
        'run_key',
        'source_table',
        'target_table',
        'record_key',
        'reason_code',
        'reason',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
