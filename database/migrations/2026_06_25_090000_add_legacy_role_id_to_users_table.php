<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retains the legacy `users.role_id` as a traceable note (Slice 1, OQ-1).
 *
 * Legacy `role_id` is effectively dead — 251/252 rows are NULL and the single
 * populated value (8) has no `roles` table to resolve it. Roles are therefore
 * derived from the flag/type/designation signals, never from `role_id`. We still
 * carry the raw value so the one quarantined mapping is auditable, and droppable
 * post-cutover like the other `legacy_*` join-back columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedInteger('legacy_role_id')
                ->nullable()
                ->after('legacy_user_id')
                ->comment('Legacy users.role_id, retained for trace only (OQ-1); never used to derive a role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('legacy_role_id');
        });
    }
};
