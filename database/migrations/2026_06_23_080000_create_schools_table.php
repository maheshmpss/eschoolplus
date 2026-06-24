<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The `schools` table is the tenant root. It replaces the legacy `numSchoolCode`
 * string scattered across 100+ tables with a real surrogate key that every
 * tenant-scoped table references by FK (invariant: referential integrity).
 *
 * Slice 0 keeps this lean — just enough identity to drive tenant scoping.
 * Slice 1 extends it (registration numbers, print settings → school_settings).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->unique()->comment('Stable human code, e.g. GIS01');
            $table->string('code_prefix', 20)->nullable()->comment('Used in GR/receipt prefixes');
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);

            // Legacy join-back key; droppable post-cutover (see field-mapping dict).
            $table->unsignedBigInteger('legacy_school_code')->nullable()->unique();

            $table->timestamps();

            $table->index(['is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schools');
    }
};
