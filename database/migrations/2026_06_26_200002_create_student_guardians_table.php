<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guardians (father / mother / guardian) — normalised out of the god table's
 * txtFather / txtMother / txtCrech column families (Slice 2). One-to-many per
 * student; money (annual income) is exact DECIMAL (invariant B.1#5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_guardians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();

            $table->enum('relation', ['father', 'mother', 'guardian', 'other']);
            $table->string('name', 200);
            $table->string('occupation', 120)->nullable();
            $table->string('education', 120)->nullable();
            $table->string('organisation', 200)->nullable();
            $table->string('office_address', 300)->nullable();
            $table->string('office_phone', 30)->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->decimal('annual_income', 12, 2)->nullable()->comment('Exact money (B.1#5)');
            $table->boolean('is_primary')->default(false);

            $table->timestamps();

            $table->index(['school_id', 'student_id']);
            $table->index(['school_id', 'mobile']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_guardians');
    }
};
