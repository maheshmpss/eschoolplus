<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentMedical;
use App\Support\Tenancy\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentMedical>
 */
class StudentMedicalFactory extends Factory
{
    protected $model = StudentMedical::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'student_id' => Student::factory(),
            'height_cm' => fake()->numberBetween(100, 180),
            'weight_kg' => fake()->numberBetween(18, 75),
            'blood_group' => fake()->randomElement(['A+', 'B+', 'O+', 'AB+']),
            'is_disabled' => false,
        ];
    }
}
