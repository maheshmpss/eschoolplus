<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentGuardian;
use App\Support\Tenancy\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentGuardian>
 */
class StudentGuardianFactory extends Factory
{
    protected $model = StudentGuardian::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $relation = fake()->randomElement(['father', 'mother', 'guardian']);
        $gender = $relation === 'mother' ? 'female' : 'male';

        return [
            'school_id' => School::factory(),
            'student_id' => Student::factory(),
            'relation' => $relation,
            'name' => fake()->name($gender),
            'occupation' => fake()->jobTitle(),
            'education' => fake()->randomElement(['SSC', 'HSC', 'Graduate', 'Post-Graduate']),
            'mobile' => fake()->numerify('9#########'),
            'email' => fake()->safeEmail(),
            'annual_income' => fake()->numberBetween(120000, 2500000),
            'is_primary' => $relation === 'father',
        ];
    }
}
