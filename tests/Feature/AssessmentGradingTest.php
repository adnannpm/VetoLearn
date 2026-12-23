<?php

use App\Filament\Resources\AssessmentAttempts\Pages\ManageAssessmentAttempts;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\LearningClass;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\AssessmentAttempts;
use App\Services\GradeAssessmentAttempt;
use App\Services\PublishAssessment;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('supports review and release through authorized Filament actions', function () {
    $class = LearningClass::factory()->create();
    $student = User::factory()->create(['role' => 'student']);
    $class->students()->attach($student);
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $question = Question::factory()->for($subject)->create();
    $assessment = Assessment::factory()->for($subject)->create(['question_ids' => [$question->getKey()]]);
    app(PublishAssessment::class)->publish($class->teacher, $assessment);
    [$attempt] = app(AssessmentAttempts::class)->start($student, $assessment->id);
    app(AssessmentAttempts::class)->submit($student, $attempt->id);
    $this->actingAs($class->teacher);

    Livewire::test(ManageAssessmentAttempts::class)->callAction(TestAction::make('review')->table($attempt), data: [
        'scores' => [$question->getKey() => 1], 'feedback' => 'Diperiksa',
    ])->assertHasNoActionErrors();
    Livewire::test(ManageAssessmentAttempts::class)->callAction(TestAction::make('release')->table($attempt->fresh()))->assertHasNoActionErrors();
    expect($attempt->fresh()->status)->toBe('released');
});

it('keeps reviewed grades private until explicit release and audits corrections', function () {
    $student = User::factory()->create(['role' => 'student']);
    $class = LearningClass::factory()->create();
    $class->students()->attach($student);
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $question = Question::factory()->for($subject)->create(['type' => 'essay', 'rubric' => 'Kejelasan', 'weight' => 5]);
    $assessment = Assessment::factory()->for($subject)->create(['question_ids' => [$question->getKey()]]);
    app(PublishAssessment::class)->publish($class->teacher, $assessment);
    $attempts = app(AssessmentAttempts::class);
    [$attempt] = $attempts->start($student, $assessment->id);
    $attempts->save($student, $attempt->id, [['question_id' => $question->getKey(), 'answer' => 'Penjelasan']]);
    $attempts->submit($student, $attempt->id);
    $grading = app(GradeAssessmentAttempt::class);
    $other = User::factory()->create(['role' => 'teacher']);
    expect(fn () => $grading->review($other, $attempt, [$question->getKey() => 3], 'Bagus'))->toThrow(AuthorizationException::class);
    expect(fn () => $grading->review($class->teacher, $attempt, [$question->getKey() => 6], 'Bagus'))->toThrow(ValidationException::class);
    $grading->review($class->teacher, $attempt, [$question->getKey() => 4], 'Bagus');
    $this->withToken($student->createToken('test', ['student'])->plainTextToken);
    $path = "/api/v1/attempts/{$attempt->id}/result";
    $this->getJson($path)->assertNotFound();
    $this->app['auth']->forgetGuards();
    $grading->release($class->teacher, $attempt);
    $this->assertDatabaseHas('student_notifications', ['student_id' => $student->id, 'kind' => 'grade_released', 'target_id' => $attempt->id]);
    $this->getJson($path)->assertOk()->assertJsonPath('data.score', 4)->assertJsonPath('data.feedback', 'Bagus')->assertJsonMissingPath('data.items');
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/grades')->assertOk()->assertJsonCount(1, 'data');
    $grading->review($class->teacher, $attempt, [$question->getKey() => 5], 'Dikoreksi');
    $this->app['auth']->forgetGuards();
    $this->getJson($path)->assertNotFound();
    $this->assertDatabaseMissing('student_notifications', ['student_id' => $student->id, 'kind' => 'grade_released', 'target_id' => $attempt->id]);
    $this->assertDatabaseCount('assessment_grade_revisions', 3);
    expect(AssessmentAttempt::query()->findOrFail($attempt->id)->score)->toBe(5);
});
