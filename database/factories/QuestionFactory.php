<?php

namespace Database\Factories;

use App\Models\Question;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Question> */
class QuestionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['subject_id' => Subject::factory(), 'prompt' => fake()->sentence(), 'type' => 'true_false', 'difficulty' => 'easy', 'weight' => 1, 'answer_key' => 'true'];
    }
}
