<?php

namespace Database\Factories;

use App\Models\LearningClass;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Subject> */
class SubjectFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['learning_class_id' => LearningClass::factory(), 'name' => fake()->words(3, true)];
    }
}
