<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 1 extends the lean Slice 0 `schools` table with its examination board
 * FK (resolved from the de-duplicated `boards`). Nullable — a school's board may
 * be unknown/unset in the legacy data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->foreignId('board_id')->nullable()->after('code_prefix')->constrained('boards')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->dropForeign(['board_id']);
            $table->dropColumn('board_id');
        });
    }
};
