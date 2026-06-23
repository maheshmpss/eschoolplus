<?php

declare(strict_types=1);

namespace App\Support\Audit\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuthEvent extends Model
{
    public const UPDATED_AT = null; // append-only

    public const LOGIN = 'login';

    public const LOGOUT = 'logout';

    public const FAILED = 'failed';

    public const LOCKOUT = 'lockout';

    public const PASSWORD_RESET = 'password_reset';

    protected $fillable = [
        'user_id',
        'email_attempted',
        'event_type',
        'guard',
        'ip_address',
        'user_agent',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
