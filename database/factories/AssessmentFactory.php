<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Assessment> */
class AssessmentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['subject_id' => Subject::factory(), 'title' => fake()->sentence(), 'type' => 'quiz', 'opens_at' => now()->subMinute(), 'closes_at' => now()->addHour(), 'duration_minutes' => 30, 'max_attempts' => 1, 'question_ids' => []];
    }
}
