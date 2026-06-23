<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds tenant scoping + auth identity columns to the unified `users` table.
 * Slice 1 migrates legacy staff/student/parent identities into this table;
 * Slice 0 only needs the columns to exist so the platform can scope and
 * authenticate the seeded super-admin and school admins.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('school_id')
                ->nullable()
                ->after('id')
                ->comment('Null for super-admins, who span all tenants')
                ->constrained('schools')
                ->nullOnDelete();
            $table->string('username')->nullable()->unique()->after('email');
            $table->boolean('is_active')->default(true)->after('password');

            // Legacy join-back key (referenced by user_master, logs, etc.).
            $table->unsignedBigInteger('legacy_user_id')->nullable()->unique()->after('is_active');

            $table->index(['school_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['school_id']);
            $table->dropIndex(['school_id', 'is_active']);
            $table->dropColumn(['school_id', 'username', 'is_active', 'legacy_user_id']);
        });
    }
};
