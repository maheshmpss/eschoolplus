<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-year enrolment facts (Slice 2). This is where the legacy per-year
 * duplication goes: one row per student × academic_year × standard × division ×
 * roll. The student identity stays single in `students`; the year is a dimension
 * (invariant B.1#9, ADR-001).
 *
 * Standard/division are stored as labels here because the standards/divisions
 * masters are a Slice 3 deliverable (slice ordering 2 → 3). Slice 3 adds nullable
 * `standard_id`/`division_id` FK columns and backfills from these labels; the
 * labels remain as the import lineage. Documented in ADR-010 and GLOSSARY.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_enrolments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();

            // Class placement (label-based until Slice 3 masters land).
            $table->string('standard_label', 60)->nullable()->comment('e.g. "5", "X", "Jr.KG" — FK in Slice 3');
            $table->string('division_label', 30)->nullable()->comment('e.g. "A", "B" — FK in Slice 3');
            $table->string('section', 60)->nullable();
            $table->unsignedInteger('roll_number')->nullable()->comment('legacy numRollNo was float (D-4); integer here');

            $table->enum('status', ['enrolled', 'promoted', 'detained', 'left', 'transferred'])->default('enrolled');
            $table->boolean('is_new_admission')->default(false);
            $table->date('admitted_on')->nullable();

            $table->unsignedBigInteger('legacy_row_id')->nullable()->comment('source student_master numAutStudentID');

            $table->timestamps();

            // One enrolment per student per year — the collapse target invariant.
            $table->unique(['school_id', 'academic_year_id', 'student_id'], 'enrolments_year_student_unique');

            // Roll uniqueness within a class/year where assigned (nullable rolls
            // never collide). Business rule: per-year roll assignment.
            $table->unique(
                ['school_id', 'academic_year_id', 'standard_label', 'division_label', 'roll_number'],
                'enrolments_roll_unique',
            );

            // Hot list shape: tenant + year + class (PRODUCT_PRINCIPLES §1 index).
            $table->index(
                ['school_id', 'academic_year_id', 'standard_label', 'division_label'],
                'enrolments_class_list_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_enrolments');
    }
};
