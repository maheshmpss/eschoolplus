<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff designations (CLASS TEACHER, CO-ORDINATOR, SENIOR ACCOUNTANT, …) with a
 * teaching/non-teaching type. Maps the legacy `designation_master`.
 * `staff_profiles.designation_id` references this; the role-derivation rule also
 * keys off the designation name (Slice 1 §4a).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('designations', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('type', 20)->nullable()->comment('teaching | nonteaching');
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('designations');
    }
};
