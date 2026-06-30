<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentContact;
use App\Support\Tenancy\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentContact>
 */
class StudentContactFactory extends Factory
{
    protected $model = StudentContact::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement(['mobile', 'residence', 'email', 'emergency']);

        return [
            'school_id' => School::factory(),
            'student_id' => Student::factory(),
            'type' => $type,
            'value' => $type === 'email' ? fake()->safeEmail() : fake()->numerify('9#########'),
            'label' => fake()->randomElement(['Home', 'Father', 'Mother']),
            'is_primary' => false,
        ];
    }
}
