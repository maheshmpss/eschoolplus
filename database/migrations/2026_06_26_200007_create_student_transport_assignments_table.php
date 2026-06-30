<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transport assignments (Slice 2), normalised out of the god table's
 * blBusFacility/txtBusStop/txtBusNo/mode_of_transport/… columns. Year-scoped
 * because a student's bus stop/route changes per academic year (B.1#9). Bus
 * fee/concession amounts are deliberately excluded here — they belong to Slice 5
 * (Fees); this table is the assignment, not the billing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_transport_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();

            $table->boolean('needs_transport')->default(false);
            $table->string('mode_of_transport', 60)->nullable()->comment('e.g. School Bus, Private, Walk');
            $table->string('route', 120)->nullable();
            $table->string('bus_stop', 150)->nullable();
            $table->string('pickup_point', 150)->nullable();
            $table->string('bus_number', 40)->nullable();
            $table->string('shift', 40)->nullable();
            $table->decimal('distance_km', 6, 2)->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();

            $table->timestamps();

            // One transport assignment per student per year.
            $table->unique(['school_id', 'academic_year_id', 'student_id'], 'transport_year_student_unique');
            $table->index(['school_id', 'academic_year_id'], 'transport_year_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_transport_assignments');
    }
};
