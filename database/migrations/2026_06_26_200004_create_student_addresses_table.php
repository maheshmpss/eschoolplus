<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Student addresses (residential / permanent / correspondence / native),
 * normalised out of the god table's txtFlatNo/txtBldgName/txtRoadName/txtArea/
 * txtCity/… column family (Slice 2). One-to-many.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_addresses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();

            $table->enum('type', ['residential', 'permanent', 'correspondence', 'native'])->default('residential');
            $table->string('line1', 255)->nullable()->comment('flat/building');
            $table->string('line2', 255)->nullable()->comment('road/area');
            $table->string('city', 120)->nullable();
            $table->string('taluka', 120)->nullable();
            $table->string('district', 120)->nullable();
            $table->string('state', 120)->nullable();
            $table->string('country', 120)->nullable()->default('India');
            $table->string('pincode', 12)->nullable();

            $table->timestamps();

            $table->index(['school_id', 'student_id', 'type'], 'addresses_student_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_addresses');
    }
};
