<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Student contact points (mobile / residence / email / emergency), normalised
 * out of the god table's scattered phone/email columns (Slice 2). One-to-many.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();

            $table->enum('type', ['mobile', 'residence', 'email', 'emergency']);
            $table->string('value', 200);
            $table->string('label', 60)->nullable()->comment('e.g. "Father", "Home"');
            $table->boolean('is_primary')->default(false);

            $table->timestamps();

            $table->index(['school_id', 'student_id', 'type'], 'contacts_student_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_contacts');
    }
};
