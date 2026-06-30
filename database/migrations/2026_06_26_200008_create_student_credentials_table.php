<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Student / parent portal credentials (Slice 2). This is the target for the
 * Slice-1 deferred load (`username_password_student`, dictionary §9): the legacy
 * plaintext password/parent_password are HASHED on load and `must_reset` forced
 * true (invariant B.1#1, S-1). No plaintext column ever exists here.
 *
 * Separate from `users` because students/parents authenticate against a distinct
 * portal surface; the hash discipline is identical.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_credentials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('student_id')->unique()->constrained('students')->cascadeOnDelete();

            $table->string('username', 150);
            $table->string('password');             // hash only (bcrypt/argon2id)
            $table->string('parent_password')->nullable(); // hash only
            $table->boolean('must_reset')->default(true)->comment('Force first-login reset after migration (S-1)');

            $table->unsignedBigInteger('legacy_student_id')->nullable();
            $table->string('legacy_year', 12)->nullable();

            $table->timestamps();

            $table->unique(['school_id', 'username'], 'credentials_school_username_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_credentials');
    }
};
