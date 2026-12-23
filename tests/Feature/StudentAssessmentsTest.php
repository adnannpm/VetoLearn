<?php

use App\Filament\Resources\Assessments\Pages\ManageAssessments;
use App\Models\Assessment;
use App\Models\LearningClass;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\PublishAssessment;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('creates and publishes a teacher assessment from the Filament panel', function () {
    $teacher = User::factory()->create(['role' => 'teacher']);
    $subject = Subject::factory()->for(LearningClass::factory()->for($teacher, 'teacher'), 'learningClass')->create();
    $question = Question::factory()->for($subject)->create();
    $this->actingAs($teacher);

    Livewire::test(ManageAssessments::class)->callAction('create', data: [
        'subject_id' => $subject->id,
        'title' => 'Kuis Bab Satu',
        'type' => 'quiz',
        'opens_at' => now()->addDay()->format('Y-m-d H:i:s'),
        'closes_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
        'duration_minutes' => 30,
        'max_attempts' => 1,
        'question_ids' => [$question->getKey()],
    ])->assertHasNoActionErrors();

    $record = Assessment::query()->sole();
    Livewire::test(ManageAssessments::class)->callAction(TestAction::make('publish')->table($record))->assertHasNoActionErrors();
    expect($record->fresh()->status)->toBe('published');
});

it('freezes questions on publication and never exposes a key or unpublished assessment to a student', function () {
    $teacher = User::factory()->create(['role' => 'teacher']);
    $student = User::factory()->create(['role' => 'student']);
    $class = LearningClass::factory()->for($teacher, 'teacher')->create();
    $class->students()->attach($student);
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $question = Question::factory()->for($subject)->create(['prompt' => 'Pertanyaan asli']);
    $assessment = Assessment::factory()->for($subject)->create(['question_ids' => [$question->getKey()]]);
    $this->withToken($student->createToken('test', ['student'])->plainTextToken);
    $this->getJson("/api/v1/assessments/{$assessment->id}")->assertNotFound();

    app(PublishAssessment::class)->publish($teacher, $assessment);
    $question->update(['prompt' => 'Pertanyaan diubah']);
    expect($assessment->fresh()->question_snapshot[0]['prompt'])->toBe('Pertanyaan asli');
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/assessments/{$assessment->id}")->assertOk()
        ->assertJsonMissingPath('data.question_snapshot')->assertJsonMissingPath('data.question_ids');
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/classes/{$class->id}/assessments")->assertOk()->assertJsonCount(1, 'data');
});

it('rejects publishing a question from another subject', function () {
    $teacher = User::factory()->create(['role' => 'teacher']);
    $subject = Subject::factory()->for(LearningClass::factory()->for($teacher, 'teacher'), 'learningClass')->create();
    $question = Question::factory()->create();
    $assessment = Assessment::factory()->for($subject)->create(['question_ids' => [$question->getKey()]]);

    expect(fn () => app(PublishAssessment::class)->publish($teacher, $assessment))->toThrow(ValidationException::class);
    expect($assessment->fresh()->status)->toBe('draft');
});
