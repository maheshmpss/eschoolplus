<?php

declare(strict_types=1);

use App\Support\Etl\AbstractExtractor;
use App\Support\Etl\AbstractLoader;
use App\Support\Etl\AbstractTransformer;
use App\Support\Etl\EtlPipeline;
use App\Support\Etl\Models\QuarantineRecord;
use App\Support\Etl\Reconciliation\ReconciliationReporter;
use App\Support\Etl\RejectRecord;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    Artisan::call('etl:install-legacy-sample');

    Schema::create('staging_users', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('legacy_user_id')->unique();
        $table->string('email')->nullable();
        $table->string('full_name')->nullable();
        $table->unsignedBigInteger('school_code')->nullable();
    });

    $this->extractor = new class extends AbstractExtractor
    {
        public function sourceTable(): string
        {
            return 'users';
        }

        public function connectionName(): string
        {
            return 'legacy_fixture';
        }

        protected function orderColumn(): ?string
        {
            return 'user_id';
        }
    };

    $this->transformer = new class extends AbstractTransformer
    {
        public function transform(array $row): array
        {
            // Resolve the implicit FK at transform time; quarantine orphans.
            if (! in_array((int) $row['numSchoolCode'], [101, 102], true)) {
                throw RejectRecord::make('unresolved_fk', "School code {$row['numSchoolCode']} not found");
            }

            return [
                'legacy_user_id' => (int) $row['user_id'],
                'email' => $this->cleanText($row['email']),
                'full_name' => $this->cleanText($row['fullname']),
                'school_code' => (int) $row['numSchoolCode'],
            ];
        }
    };

    $this->loader = new class extends AbstractLoader
    {
        public function targetTable(): string
        {
            return 'staging_users';
        }

        public function uniqueBy(): array
        {
            return ['legacy_user_id'];
        }
    };
});

afterEach(function () {
    Schema::dropIfExists('staging_users');
});

it('extracts, transforms, loads, and quarantines rejects', function () {
    $pipeline = new EtlPipeline($this->extractor, $this->transformer, $this->loader);

    $summary = $pipeline->run('test-run', recordKeyField: 'user_id');

    expect($summary['read'])->toBe(3)
        ->and($summary['loaded'])->toBe(2)
        ->and($summary['quarantined'])->toBe(1);

    $quarantined = QuarantineRecord::where('run_key', 'test-run')->first();
    expect($quarantined->reason_code)->toBe('unresolved_fk')
        ->and($quarantined->source_table)->toBe('users');
});

it('is idempotent and re-runnable without duplicating rows', function () {
    $pipeline = new EtlPipeline($this->extractor, $this->transformer, $this->loader);

    $pipeline->run('test-run', recordKeyField: 'user_id');
    $pipeline->run('test-run', recordKeyField: 'user_id'); // second pass

    expect(DB::table('staging_users')->count())->toBe(2)
        ->and(QuarantineRecord::where('run_key', 'test-run')->count())->toBe(1);
});

it('reconciles row counts between legacy and target', function () {
    (new EtlPipeline($this->extractor, $this->transformer, $this->loader))->run('test-run', recordKeyField: 'user_id');

    $report = (new ReconciliationReporter('legacy_fixture'))->rowCount('users', 'staging_users');

    expect($report['legacy'])->toBe(3)
        ->and($report['target'])->toBe(2)
        ->and($report['delta'])->toBe(-1) // 1 quarantined orphan
        ->and($report['matches'])->toBeFalse();
});
