<?php

declare(strict_types=1);

namespace App\Support\Notifications\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property string $channel
 * @property string $status
 * @property array<string, mixed>|null $data
 */
class NotificationDispatch extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_READ = 'read';

    protected $fillable = [
        'channel',
        'recipient',
        'template',
        'subject',
        'body',
        'data',
        'status',
        'provider_message_id',
        'error',
        'notifiable_type',
        'notifiable_id',
        'school_id',
        'academic_year_id',
        'queued_at',
        'sent_at',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function notifiable(): MorphTo
    {
        return $this->morphTo();
    }
}
