<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Students\Models\Student;
use App\Support\Tenancy\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    protected $model = Student::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $gender = fake()->randomElement(['male', 'female']);
        $first = fake()->firstName($gender);
        $last = fake()->lastName();

        return [
            'school_id' => School::factory(),
            'gr_number' => (string) fake()->unique()->numberBetween(100000, 999999),
            'admission_number' => (string) fake()->numberBetween(1000, 99999),
            'full_name' => "{$first} {$last}",
            'first_name' => $first,
            'last_name' => $last,
            'gender' => $gender,
            'date_of_birth' => fake()->dateTimeBetween('-18 years', '-4 years')->format('Y-m-d'),
            'nationality' => 'Indian',
            'mother_tongue' => fake()->randomElement(['Marathi', 'Hindi', 'Gujarati', 'English']),
            'religion' => fake()->randomElement(['Hindu', 'Muslim', 'Christian', 'Jain', 'Sikh']),
            'category' => fake()->randomElement(['OPEN', 'OBC', 'SC', 'ST', 'NT']),
            'blood_group' => fake()->randomElement(['A+', 'B+', 'O+', 'AB+', 'A-', 'O-']),
            'status' => 'active',
        ];
    }

    public function left(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'left',
            'left_on' => fake()->dateTimeBetween('-3 years', 'now')->format('Y-m-d'),
            'left_reason' => 'Relocation',
        ]);
    }

    public function withoutGr(): static
    {
        return $this->state(fn (array $attributes) => ['gr_number' => null]);
    }
}
