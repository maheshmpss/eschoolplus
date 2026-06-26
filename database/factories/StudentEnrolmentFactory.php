<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentEnrolment;
use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentEnrolment>
 */
class StudentEnrolmentFactory extends Factory
{
    protected $model = StudentEnrolment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'student_id' => Student::factory(),
            'standard_label' => (string) fake()->numberBetween(1, 10),
            'division_label' => fake()->randomElement(['A', 'B', 'C', 'D']),
            'roll_number' => fake()->numberBetween(1, 60),
            'status' => 'enrolled',
            'is_new_admission' => false,
        ];
    }
}
