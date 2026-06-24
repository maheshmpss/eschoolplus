<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only structured audit trail (invariant B.1#10 — "structured audit on
 * every write"). Records who/what/when plus an old→new JSON diff for every
 * create/update/delete on an auditable model. Replaces the legacy free-text
 * `users_activity` log (U-2).
 *
 * The actor is stored both as a nullable FK and as a denormalised label so the
 * trail survives even if the user row is later deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_label')->nullable()->comment('Denormalised actor name/email');

            $table->foreignId('school_id')->nullable()->constrained('schools')->nullOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();

            $table->string('auditable_type');
            $table->unsignedBigInteger('auditable_id');

            $table->string('action', 32)->comment('created | updated | deleted | restored');

            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();

            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('url', 512)->nullable();
            $table->string('method', 10)->nullable();

            // Append-only: timestamp of the event, no updated_at.
            $table->timestamp('created_at')->nullable();

            $table->index(['auditable_type', 'auditable_id']);
            $table->index(['actor_id']);
            $table->index(['school_id', 'academic_year_id']);
            $table->index(['action']);
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
