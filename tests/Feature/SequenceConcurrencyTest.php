<?php

declare(strict_types=1);

use App\Support\Sequence\SequenceService;
use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
| The Slice 0 DoD concurrency test (Part C.4): many processes allocate from the
| same series in parallel and the result must contain no duplicate and no
| skipped numbers. This proves the D-2 fix — the row lock serialises concurrent
| callers — with REAL OS processes hitting a REAL MySQL row lock, which an
| in-memory SQLite or a single process cannot demonstrate.
|
| It deliberately does NOT use RefreshDatabase: forked children open their own
| connections and COMMIT, so the data must be really committed (not wrapped in a
| rolled-back test transaction). Each test rebuilds the schema instead.
*/

beforeEach(function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('pcntl extension is required for the concurrency test.');
    }

    Artisan::call('migrate:fresh');

    $this->school = School::create(['name' => 'Concurrency School', 'code' => 'CONC1']);
    $this->year = AcademicYear::create(['label' => '2025-26', 'year_start' => 2025, 'is_current' => true]);
});

// This test commits data outside a rolled-back transaction, so it rebuilds the
// schema afterwards to leave a clean database for the RefreshDatabase suite.
afterEach(function () {
    if (function_exists('pcntl_fork')) {
        Artisan::call('migrate:fresh');
    }
});

it('allocates unique, gapless numbers under parallel load', function () {
    $processes = 8;
    $perProcess = 25;
    $expected = $processes * $perProcess; // 200

    $schoolId = $this->school->id;
    $yearId = $this->year->id;

    // Release the parent's DB handle so children do not share its socket.
    DB::disconnect();

    $pids = [];
    for ($p = 0; $p < $processes; $p++) {
        $pid = pcntl_fork();

        if ($pid === -1) {
            $this->fail('Could not fork process.');
        }

        if ($pid === 0) {
            // --- Child process ---
            DB::purge();
            DB::reconnect();

            $service = new SequenceService(DB::connection(), app(TenantContext::class));

            for ($i = 0; $i < $perProcess; $i++) {
                $service->next('fee_receipt', $schoolId, $yearId, ['prefix' => 'REC', 'pad_length' => 6]);
            }

            // Exit hard so the child never re-enters the test runner.
            exit(0);
        }

        $pids[] = $pid;
    }

    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }

    DB::reconnect();

    $numbers = DB::table('sequence_allocations')
        ->where('series', 'fee_receipt')
        ->orderBy('number')
        ->pluck('number');

    // No duplicates, no gaps: exactly 1..N once each.
    expect($numbers)->toHaveCount($expected);
    expect($numbers->unique()->count())->toBe($expected);
    expect($numbers->first())->toBe(1);
    expect($numbers->last())->toBe($expected);
    expect($numbers->all())->toBe(range(1, $expected));

    // The cursor agrees with the ledger.
    $cursor = DB::table('sequences')->where('series', 'fee_receipt')->first();
    expect((int) $cursor->last_number)->toBe($expected);
});
