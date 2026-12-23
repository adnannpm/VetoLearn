<?php

namespace Database\Factories;

use App\Models\Material;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Material> */
class MaterialFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['subject_id' => Subject::factory(), 'title' => fake()->words(3, true), 'status' => 'draft'];
    }
}
