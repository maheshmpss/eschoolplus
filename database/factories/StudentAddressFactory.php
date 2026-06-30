<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentAddress;
use App\Support\Tenancy\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentAddress>
 */
class StudentAddressFactory extends Factory
{
    protected $model = StudentAddress::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'student_id' => Student::factory(),
            'type' => 'residential',
            'line1' => fake()->buildingNumber().', '.fake()->streetName(),
            'line2' => 'Flat '.fake()->numberBetween(1, 400),
            'city' => fake()->city(),
            'district' => fake()->city(),
            'state' => 'Maharashtra',
            'country' => 'India',
            'pincode' => fake()->numerify('4#####'),
        ];
    }
}
