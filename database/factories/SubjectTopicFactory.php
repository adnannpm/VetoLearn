<?php

namespace Database\Factories;

use App\Models\Subject;
use App\Models\SubjectTopic;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SubjectTopic> */
class SubjectTopicFactory extends Factory
{
    /** @return array<string,mixed> */
    public function definition(): array
    {
        return ['subject_id' => Subject::factory(), 'name' => fake()->words(3, true)];
    }
}
