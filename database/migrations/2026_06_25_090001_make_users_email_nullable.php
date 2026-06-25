<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Legacy `users.email` is not a unique identifier — 100 rows share placeholder
 * addresses (one is reused 56 times). The real unique credential is `username`.
 * Make `email` nullable so shared/placeholder emails migrate as NULL (MySQL
 * permits many NULLs under a unique index) while genuine, unique emails are kept.
 * Users authenticate by username regardless.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable(false)->change();
        });
    }
};
