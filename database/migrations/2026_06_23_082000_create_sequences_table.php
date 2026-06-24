<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transaction-safe numbering (the D-2 fix, invariant B.1#6).
 *
 * `sequences` is the cursor: exactly one row per (school, year, series), holding
 * the last allocated number plus formatting. Allocation locks this row with
 * SELECT ... FOR UPDATE inside the caller's transaction, so two concurrent
 * payments can never read the same counter — eliminating the legacy
 * read-increment-write counter tables (GenRecpNo, GenBusRecpNo, …).
 *
 * `sequence_allocations` is an append-only ledger of every issued number, with a
 * UNIQUE(school_id, academic_year_id, series, number) constraint. It is a
 * belt-and-suspenders guarantee — even a logic bug cannot persist a duplicate —
 * and a traceable record of what was allocated when.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('series', 64)->comment('e.g. fee_receipt, bus_receipt, refund, purchase_order');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->string('prefix', 32)->nullable();
            $table->unsignedTinyInteger('pad_length')->default(0);
            $table->timestamps();

            $table->unique(['school_id', 'academic_year_id', 'series']);
        });

        Schema::create('sequence_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('series', 64);
            $table->unsignedBigInteger('number');
            $table->string('formatted', 96);
            $table->timestamp('allocated_at')->nullable();

            // The constraint named in the platform spec — duplicates are impossible.
            $table->unique(['school_id', 'academic_year_id', 'series', 'number'], 'seq_alloc_unique');
            $table->index(['school_id', 'academic_year_id', 'series']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sequence_allocations');
        Schema::dropIfExists('sequences');
    }
};
