<?php

declare(strict_types=1);

namespace App\Support\Sequence\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $school_id
 * @property int $academic_year_id
 * @property string $series
 * @property int $last_number
 */
class Sequence extends Model
{
    protected $fillable = [
        'school_id',
        'academic_year_id',
        'series',
        'last_number',
        'prefix',
        'pad_length',
    ];

    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
            'pad_length' => 'integer',
        ];
    }
}
