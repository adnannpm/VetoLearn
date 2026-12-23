<?php

use App\Models\Assessment;
use App\Models\LearningClass;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\PublishAssessment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('uses the earlier closing time and refuses answer changes at the deadline', function () {
    $student = User::factory()->create(['role' => 'student']);
    $class = LearningClass::factory()->create();
    $class->students()->attach($student);
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $question = Question::factory()->for($subject)->create(['type' => 'essay', 'rubric' => 'Kejelasan']);
    $record = Assessment::factory()->for($subject)->create(['closes_at' => now()->addMinutes(5), 'question_ids' => [$question->getKey()]]);
    app(PublishAssessment::class)->publish($class->teacher, $record);
    $this->withToken($student->createToken('test', ['student'])->plainTextToken);
    $id = $this->postJson("/api/v1/assessments/{$record->id}/attempts")->assertCreated()
        ->assertJsonPath('data.deadline_at', $record->closes_at->toIso8601String())->json('data.id');
    $this->app['auth']->forgetGuards();
    $this->putJson("/api/v1/attempts/$id/answers", ['answers' => [['question_id' => $question->getKey(), 'answer' => 'Jawaban awal']]])->assertOk();
    $this->travelTo($record->closes_at);
    $this->app['auth']->forgetGuards();
    $this->putJson("/api/v1/attempts/$id/answers", ['answers' => []])->assertConflict();
    $this->app['auth']->forgetGuards();
    $this->postJson("/api/v1/attempts/$id/submit")->assertOk()->assertJsonPath('data.answers.0.answer', 'Jawaban awal');
    $this->assertDatabaseHas('assessment_attempts', ['id' => $id, 'status' => 'submitted', 'score' => null]);
});

it('starts once, keeps keys private, scores server-side and submits idempotently', function () {
    $student = User::factory()->create(['role' => 'student']);
    $class = LearningClass::factory()->create();
    $class->students()->attach($student);
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $question = Question::factory()->for($subject)->create(['weight' => 3]);
    $record = Assessment::factory()->for($subject)->create(['question_ids' => [$question->getKey()]]);
    app(PublishAssessment::class)->publish($class->teacher, $record);
    $this->withToken($student->createToken('test', ['student'])->plainTextToken);
    $start = "/api/v1/assessments/{$record->id}/attempts";
    $id = $this->postJson($start)->assertCreated()->assertJsonMissingPath('data.questions.0.answer_key')->json('data.id');
    $this->app['auth']->forgetGuards();
    $this->postJson($start)->assertOk()->assertJsonPath('data.id', $id);
    $this->app['auth']->forgetGuards();
    $this->putJson("/api/v1/attempts/$id/answers", ['answers' => [['question_id' => $question->getKey(), 'answer' => 'true']]])->assertOk();
    $this->app['auth']->forgetGuards();
    $this->postJson("/api/v1/attempts/$id/submit", ['score' => 900])->assertOk()->assertJsonMissingPath('data.score');
    $this->app['auth']->forgetGuards();
    $this->postJson("/api/v1/attempts/$id/submit")->assertOk();
    $this->app['auth']->forgetGuards();
    $this->putJson("/api/v1/attempts/$id/answers", ['answers' => []])->assertConflict();
    $this->app['auth']->forgetGuards();
    $this->postJson($start)->assertConflict();
    $this->assertDatabaseHas('assessment_attempts', ['id' => $id, 'status' => 'submitted', 'score' => 3]);
    $this->assertDatabaseCount('assessment_attempts', 1);

    $other = User::factory()->create(['role' => 'student']);
    $this->app['auth']->forgetGuards();
    $this->withToken($other->createToken('test', ['student'])->plainTextToken)->getJson("/api/v1/attempts/$id")->assertNotFound();
});
