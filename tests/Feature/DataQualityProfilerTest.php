<?php

declare(strict_types=1);

use App\Support\Etl\Profiling\DataQualityProfiler;
use App\Support\Etl\Profiling\ProfileConfig;
use Illuminate\Support\Facades\Artisan;

/*
| The profiler reads the throwaway `legacy_fixture` schema here (NOT the real
| `legacy` dump). The fixture is built once via the writable `legacy_fixture`
| connection (no RefreshDatabase — the fixture lives in its own database).
*/

beforeEach(function () {
    Artisan::call('etl:install-legacy-sample');
    $this->report = (new DataQualityProfiler('legacy_fixture'))->profile(ProfileConfig::eschoolplus());
});

it('reports table volumes', function () {
    expect($this->report->count('volume'))->toBeGreaterThanOrEqual(6);
});

it('flags backup and PK-less tables for exclusion', function () {
    $tables = collect($this->report->category('backup_exclusions'))->pluck('table');

    expect($tables)->toContain('student_master_30_06_2023') // dated backup name
        ->and($tables)->toContain('outstanding_data');       // no primary key
});

it('detects latin1 / mojibake-risk columns', function () {
    expect($this->report->count('latin1_mojibake'))->toBeGreaterThan(0);
});

it('detects orphans via implicit foreign keys', function () {
    $orphans = collect($this->report->category('orphans'))
        ->firstWhere('child', 'users.numSchoolCode');

    expect($orphans)->not->toBeNull()
        ->and($orphans['orphan_rows'])->toBe(1);
});

it('detects per-year duplicate identities', function () {
    $dupes = collect($this->report->category('duplicates_per_year'))
        ->firstWhere('table', 'student_master');

    expect($dupes)->not->toBeNull()
        ->and($dupes['duplicated_identities'])->toBe(1);
});

it('detects only genuinely unparseable string dates', function () {
    $dates = collect($this->report->category('string_dates'))
        ->firstWhere('table', 'users_activity');

    expect($dates)->not->toBeNull()
        ->and($dates['parse_failures'])->toBe(2); // 'not a date' and '2021-13-45'
});

it('emits a markdown report', function () {
    $markdown = $this->report->toMarkdown();

    expect($markdown)->toContain('Legacy Data-Quality Profile')
        ->and($markdown)->toContain('Orphans');
});
