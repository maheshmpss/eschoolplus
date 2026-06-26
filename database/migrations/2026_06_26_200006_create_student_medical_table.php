<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Student medical extension (1:1), normalised out of the god table's
 * numWeight/numHeight/blDisabled/txtDisability/txtMedicalAttention/uniform-size
 * columns (Slice 2). One-to-one because every field is per-student and singular.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_medical', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('student_id')->unique()->constrained('students')->cascadeOnDelete();

            $table->decimal('height_cm', 5, 2)->nullable();
            $table->decimal('weight_kg', 5, 2)->nullable();
            $table->string('blood_group', 8)->nullable();
            $table->boolean('is_disabled')->default(false);
            $table->string('disability', 200)->nullable();
            $table->text('medical_history')->nullable();
            $table->string('family_doctor', 150)->nullable();
            $table->string('doctor_phone', 30)->nullable();
            $table->string('uniform_shirt_size', 20)->nullable();
            $table->string('uniform_pant_size', 20)->nullable();

            $table->timestamps();

            $table->index('school_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_medical');
    }
};
