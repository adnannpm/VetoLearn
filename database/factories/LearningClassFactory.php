<?php

namespace Database\Factories;

use App\Models\LearningClass;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LearningClass> */
class LearningClassFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'teacher_id' => User::factory()->state(['role' => 'teacher']),
            'name' => fake()->words(2, true),
            'grade_level' => '10',
            'academic_year' => '2026/2027',
            'semester' => 'Ganjil',
        ];
    }
}
