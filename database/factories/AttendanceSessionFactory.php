<?php

namespace Database\Factories;

use App\Models\AttendanceSession;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AttendanceSession> */
class AttendanceSessionFactory extends Factory
{
    /** @return array<string,mixed> */
    public function definition(): array
    {
        return ['subject_id' => Subject::factory(), 'title' => fake()->sentence(), 'session_date' => today(), 'meeting_number' => 1];
    }
}
