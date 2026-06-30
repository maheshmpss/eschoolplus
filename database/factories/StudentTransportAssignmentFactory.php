<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentTransportAssignment;
use App\Support\Tenancy\Models\AcademicYear;
use App\Support\Tenancy\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentTransportAssignment>
 */
class StudentTransportAssignmentFactory extends Factory
{
    protected $model = StudentTransportAssignment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'student_id' => Student::factory(),
            'needs_transport' => true,
            'mode_of_transport' => 'School Bus',
            'route' => 'Route '.fake()->numberBetween(1, 12),
            'bus_stop' => fake()->streetName(),
            'bus_number' => 'MH-'.fake()->numerify('##-####'),
            'shift' => fake()->randomElement(['Morning', 'Afternoon']),
            'distance_km' => fake()->randomFloat(2, 0.5, 20),
        ];
    }
}
