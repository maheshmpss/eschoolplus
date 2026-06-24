<?php

declare(strict_types=1);

use App\Support\Sequence\Exceptions\SequenceContextMissing;
use App\Support\Sequence\SequenceService;
use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\Models\School;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = School::factory()->create();
    $this->year = AcademicYear::factory()->current()->create();
    $this->service = app(SequenceService::class);
});

it('allocates sequential numbers and formats them', function () {
    $first = $this->service->next('fee_receipt', $this->school->id, $this->year->id, ['prefix' => 'REC', 'pad_length' => 6]);
    $second = $this->service->next('fee_receipt', $this->school->id, $this->year->id);

    expect($first->number)->toBe(1)
        ->and($first->formatted)->toBe('REC-000001')
        ->and($second->number)->toBe(2);
});

it('keeps series independent per school and year', function () {
    $otherSchool = School::factory()->create();

    $a = $this->service->next('fee_receipt', $this->school->id, $this->year->id);
    $b = $this->service->next('fee_receipt', $otherSchool->id, $this->year->id);

    expect($a->number)->toBe(1)->and($b->number)->toBe(1);
});

it('participates in the caller transaction so allocation is atomic with the write', function () {
    DB::transaction(function () {
        $allocated = $this->service->next('purchase_order', $this->school->id, $this->year->id);
        expect($allocated->number)->toBe(1);
        expect(DB::transactionLevel())->toBeGreaterThan(0);
    });

    expect(DB::table('sequence_allocations')->where('series', 'purchase_order')->count())->toBe(1);
});

it('enforces the unique (school, year, series, number) ledger constraint', function () {
    $this->service->next('refund', $this->school->id, $this->year->id);

    DB::table('sequence_allocations')->insert([
        'school_id' => $this->school->id,
        'academic_year_id' => $this->year->id,
        'series' => 'refund',
        'number' => 1, // duplicate
        'formatted' => '1',
        'allocated_at' => now(),
    ]);
})->throws(UniqueConstraintViolationException::class);

it('refuses to allocate without a school and year context', function () {
    app(SequenceService::class)->next('fee_receipt');
})->throws(SequenceContextMissing::class);
