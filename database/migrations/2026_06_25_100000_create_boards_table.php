<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Examination boards (SSC, ICSE, …). Replaces the dirty legacy `board` table
 * (F2: duplicate ICSE rows, no CBSE row) — de-duplicated on name at load.
 * Schools and users reference a board by FK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boards', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->unsignedBigInteger('legacy_id')->nullable()->comment('Last legacy board_id collapsed into this row');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boards');
    }
};
