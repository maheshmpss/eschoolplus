<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Field-level edit/view permissions for the student record (Slice 2), ported
 * from the legacy `student_fields_user_validation` (per-user, per-year JSON lists
 * of viewable/editable student fields).
 *
 * This is a REFINEMENT on top of RBAC, not a replacement: a user must first hold
 * the `students.studentmaster.view`/`.update` permission (invariant B.1#2); this
 * table then narrows WHICH fields that user may see/edit. Absence of a row means
 * "no field-level restriction" (full access governed by RBAC alone) — the legacy
 * default. Year-scoped because the legacy feature keyed on txtYear.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_field_permissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            $table->json('fields_allowed_to_view')->nullable();
            $table->json('fields_allowed_to_edit')->nullable();

            $table->timestamps();

            $table->unique(['school_id', 'user_id', 'academic_year_id'], 'field_perms_user_year_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_field_permissions');
    }
};
