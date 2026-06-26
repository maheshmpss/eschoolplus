<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentDocument;
use App\Support\Tenancy\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentDocument>
 */
class StudentDocumentFactory extends Factory
{
    protected $model = StudentDocument::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement(['birth_certificate', 'caste_certificate', 'leaving_certificate', 'photo']);

        return [
            'school_id' => School::factory(),
            'student_id' => Student::factory(),
            'document_type' => $type,
            'file_path' => 'students/documents/'.fake()->uuid().'.pdf',
            'caption' => ucfirst(str_replace('_', ' ', $type)),
            'is_verified' => fake()->boolean(70),
        ];
    }
}
