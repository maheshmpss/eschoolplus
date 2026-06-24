<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Structured authentication events (login / logout / failure / lockout),
 * captured separately from the model audit trail. Replaces the loosely-typed
 * legacy `users_logs` / `login_details` tables (string dates, no structure).
 *
 * Failed logins keep the attempted identifier even though no user row resolves,
 * which is exactly what brute-force monitoring needs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auth_events', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email_attempted')->nullable()->comment('Set on failed logins where the user is unknown');

            $table->string('event_type', 32)->comment('login | logout | failed | lockout | password_reset');
            $table->string('guard', 32)->nullable();

            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();

            $table->timestamp('created_at')->nullable();

            $table->index(['user_id']);
            $table->index(['event_type']);
            $table->index(['ip_address']);
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auth_events');
    }
};
