<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ETL bookkeeping tables in the TARGET database. The legacy source stays
 * untouched and read-only; rejects and run summaries live here.
 *
 *  - etl_quarantine: rejected records with a reason code and the offending row,
 *    so nothing is silently dropped (A.2 Gate 5).
 *  - etl_runs: one row per pipeline/profile execution for traceability and
 *    idempotent re-runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('etl_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('run_key')->unique()->comment('Stable id for this run (idempotency)');
            $table->string('kind', 32)->comment('profile | migrate | reconcile');
            $table->string('source_table')->nullable();
            $table->string('status', 16)->default('running');
            $table->unsignedBigInteger('records_read')->default(0);
            $table->unsignedBigInteger('records_loaded')->default(0);
            $table->unsignedBigInteger('records_quarantined')->default(0);
            $table->json('summary')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('etl_quarantine', function (Blueprint $table): void {
            $table->id();
            $table->string('run_key')->nullable()->index();
            $table->string('source_table');
            $table->string('target_table')->nullable();
            $table->string('record_key')->nullable()->comment('Legacy PK or composite key');
            $table->string('reason_code', 64);
            $table->text('reason')->nullable();
            $table->json('payload')->nullable()->comment('The offending source row');
            $table->timestamp('created_at')->nullable();

            $table->index(['source_table', 'reason_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('etl_quarantine');
        Schema::dropIfExists('etl_runs');
    }
};
