<?php

use App\Models\AiSetting;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AttendanceSession;
use App\Models\LearningClass;
use App\Models\Material;
use App\Models\Subject;
use App\Models\User;
use App\Services\LearningDashboard;
use App\Services\RecordAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('computes teacher statistics from owned classes without counting unrecorded students as absent', function () {
    $teacher = User::factory()->create(['role' => 'teacher']);
    $class = LearningClass::factory()->for($teacher, 'teacher')->create();
    $students = User::factory()->count(2)->create(['role' => 'student']);
    $class->students()->attach($students);
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    Material::factory()->for($subject)->create();
    Material::factory()->create();
    Assessment::factory()->for($subject)->create();
    $assessment = Assessment::factory()->for($subject)->create(['status' => 'published']);
    $session = AttendanceSession::factory()->for($subject)->create();
    app(RecordAttendance::class)->save($teacher, $session, [$students->first()->id => 'late']);
    $dashboard = app(LearningDashboard::class)->teacher($teacher);
    expect($dashboard['active_classes'])->toBe(1)->and($dashboard['students'])->toBe(2)
        ->and($dashboard['materials'])->toBe(1)->and($dashboard['open_assessments'])->toBe(1)
        ->and($dashboard['attendance_recorded'])->toBe(1)->and($dashboard['attendance_percent'])->toBe(100.0)
        ->and($dashboard['completion_percent'])->toBe(0.0);
    foreach ([1, 2] as $number) {
        (new AssessmentAttempt)->forceFill([
            'assessment_id' => $assessment->id, 'student_id' => $students->first()->id, 'number' => $number,
            'status' => 'released', 'score' => 4, 'released_at' => now(), 'deadline_at' => now()->addHour(),
            'submitted_at' => now(), 'items' => [], 'answers' => [],
        ])->save();
    }
    $dashboard = app(LearningDashboard::class)->teacher($teacher);
    expect($dashboard['completion_percent'])->toBe(50.0)->and($dashboard['average_released_points'])->toBe(4.0);
    $this->actingAs($teacher)->get('/dashboard')->assertOk()->assertSee('Tingkat kehadiran tercatat')->assertDontSee('Status OpenAI');
});

it('shows system-level data and configuration status only to superadmins', function () {
    $admin = User::factory()->create(['role' => 'superadmin']);
    User::factory()->create(['role' => 'teacher']);
    AiSetting::query()->create(['id' => 1, 'model' => 'test', 'api_key' => 'server-secret', 'is_active' => true]);
    $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Status OpenAI')->assertSee('Aktif')->assertDontSee('server-secret');
});
