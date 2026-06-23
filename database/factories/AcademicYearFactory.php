<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Support\Tenancy\Models\AcademicYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcademicYear>
 */
class AcademicYearFactory extends Factory
{
    protected $model = AcademicYear::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = fake()->numberBetween(2018, 2025);

        return [
            'label' => sprintf('%d-%02d', $start, ($start + 1) % 100),
            'year_start' => $start,
            'starts_on' => "{$start}-06-01",
            'ends_on' => ($start + 1).'-04-30',
            'is_current' => false,
            'is_visible' => true,
        ];
    }

    public function current(): static
    {
        return $this->state(fn (array $attributes) => ['is_current' => true]);
    }
}
