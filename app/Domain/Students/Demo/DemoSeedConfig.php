<?php

declare(strict_types=1);

namespace App\Domain\Students\Demo;

/**
 * Parameters for the production-scale demo-seed harness (ADR-012).
 *
 * The demo dataset is a first-class product asset under Path B (ADR-009): it is
 * simultaneously the sales-demo corpus, the performance test bed against which
 * the PRODUCT_PRINCIPLES speed targets are asserted, and the import-feature's
 * synthetic counterpart. Defaults produce a realistic single-school cohort; scale
 * up via the constructor / `students:seed-demo` options.
 */
final class DemoSeedConfig
{
    public function __construct(
        public readonly int $schools = 2,
        public readonly int $studentsPerSchool = 5_000,
        public readonly int $years = 5,
        public readonly int $baseYearStart = 2022,
        public readonly int $chunkSize = 2_000,
        /** Probability (0-100) a student has a transport assignment. */
        public readonly int $transportPercent = 35,
        /** Probability (0-100) a student has a medical record. */
        public readonly int $medicalPercent = 60,
    ) {}

    public function totalStudents(): int
    {
        return $this->schools * $this->studentsPerSchool;
    }
}
