<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The canonical student identity (Slice 2 — ADR-010, ADR-011).
 *
 * One row per real student per school — NOT the legacy per-year god table.
 * The legacy `student_master` carried ~3.6 rows per student per year across 220
 * columns; per-year facts now live in `student_enrolments` (invariant B.1#9:
 * academic year is a dimension, master identity is single).
 *
 * Natural key: (school_id, gr_number) where a GR exists — the clean key the
 * import collapses on (ADR-010). gr_number is nullable so a student created
 * before a GR is allocated still exists; the unique index permits multiple NULLs
 * (MySQL), so GR-less rows never collide. Cross-school students are SEPARATE
 * identities by construction because school_id is part of the key (ADR-011).
 *
 * `legacy_*` columns preserve lineage for the school's confidence in their own
 * import (Path B / ADR-009); they are not a fidelity contract and are droppable
 * post-onboarding.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();

            // Natural key. Nullable; unique within a school where present.
            $table->string('gr_number', 60)->nullable()->comment('General Register no — school-scoped natural key');
            $table->string('admission_number', 60)->nullable();
            $table->string('enrollment_code', 60)->nullable()->comment('Govt/board student code, e.g. PEN/enrollment');

            // Identity / demographics (lean — not the 220-column god table).
            $table->string('full_name', 200);
            $table->string('first_name', 100)->nullable();
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->enum('gender', ['male', 'female', 'other'])->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('birth_place', 120)->nullable();
            $table->string('nationality', 60)->nullable();
            $table->string('mother_tongue', 60)->nullable();
            $table->string('religion', 60)->nullable();
            $table->string('category', 60)->nullable()->comment('Reservation category, e.g. OPEN/OBC/SC/ST');
            $table->string('caste', 80)->nullable();
            $table->string('blood_group', 8)->nullable();
            $table->string('aadhaar_number', 16)->nullable()->comment('PII — encrypt-at-rest pending Open-Q7');

            // School-left lifecycle (B.1 business rule: blSchoolLeft/dtSchoolLeft).
            $table->enum('status', ['active', 'left', 'transferred', 'alumni'])->default('active');
            $table->date('left_on')->nullable();
            $table->string('left_reason', 255)->nullable();

            $table->string('photo_path', 255)->nullable();

            // Lineage (ADR-009). Not unique on their own — legacy keys are dirty.
            $table->unsignedBigInteger('legacy_student_id')->nullable()->comment('legacy numStudentID');
            $table->unsignedBigInteger('legacy_gr_number')->nullable()->comment('legacy numGRNO');
            $table->unsignedBigInteger('legacy_school_code')->nullable()->comment('legacy numSchoolCode');
            $table->unsignedBigInteger('legacy_row_id')->nullable()->comment('legacy numAutStudentID (source row)');

            $table->timestamps();
            $table->softDeletes();

            // GR uniqueness enforced by constraint (acceptance gate). Nullable GRs
            // never collide because MySQL treats NULLs as distinct in unique keys.
            $table->unique(['school_id', 'gr_number'], 'students_school_gr_unique');

            // Hot read shapes: tenant + status; lineage join-back during import.
            $table->index(['school_id', 'status']);
            $table->index(['school_id', 'legacy_student_id'], 'students_school_legacy_sid_idx');
            $table->index('legacy_row_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
