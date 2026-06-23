<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `academic_years` is the year dimension (invariant B.1#9 — "academic year is a
 * dimension, not duplicated data"). It is the single source of truth for the
 * current year, replacing the scattered `current_year=1` flags and `txtYear`
 * strings stamped on 59 legacy tables. Year-scoped facts carry
 * `academic_year_id`; master identities do not duplicate per year.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_years', function (Blueprint $table): void {
            $table->id();
            $table->string('label', 16)->unique()->comment('Display label, e.g. 2023-24');
            $table->unsignedSmallInteger('year_start')->comment('Starting calendar year, e.g. 2023');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_current')->default(false)->comment('Exactly one row is true');
            $table->boolean('is_visible')->default(true);

            $table->unsignedBigInteger('legacy_id')->nullable()->unique();

            $table->timestamps();

            $table->index(['is_current']);
            $table->index(['year_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_years');
    }
};
