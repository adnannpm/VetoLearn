<?php

use App\Filament\Resources\AssessmentAttempts\Pages\ManageAssessmentAttempts;
use App\Jobs\SuggestEssayScores;
use App\Models\AiSetting;
use App\Models\Assessment;
use App\Models\LearningClass;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\AiLearningEngine;
use App\Services\AssessmentAttempts;
use App\Services\PublishAssessment;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('stores only rubric-based suggestions and never changes or releases final grades', function (int $proposed, string $status) {
    $class = LearningClass::factory()->create();
    $student = User::factory()->create(['role' => 'student', 'name' => 'Identitas Tidak Dikirim']);
    $class->students()->attach($student);
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $question = Question::factory()->for($subject)->create(['type' => 'essay', 'rubric' => 'Kejelasan alasan', 'weight' => 4, 'answer_key' => null]);
    $assessment = Assessment::factory()->for($subject)->create(['question_ids' => [$question->getKey()]]);
    app(PublishAssessment::class)->publish($class->teacher, $assessment);
    $attempts = app(AssessmentAttempts::class);
    [$attempt] = $attempts->start($student, $assessment->id);
    $attempts->save($student, $attempt->id, [['question_id' => $question->getKey(), 'answer' => 'Alasan siswa']]);
    $attempt = $attempts->submit($student, $attempt->id);
    Queue::fake();
    $this->actingAs($class->teacher);
    Livewire::test(ManageAssessmentAttempts::class)->callAction(TestAction::make('suggestEssays')->table($attempt))->assertHasNoActionErrors();
    Queue::assertPushed(SuggestEssayScores::class, fn (SuggestEssayScores $job): bool => $job->attemptId === $attempt->id);
    AiSetting::query()->create(['id' => 1, 'model' => 'test', 'api_key' => 'fake', 'is_active' => true]);
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode([
        'suggestions' => [['question_id' => $question->getKey(), 'score' => $proposed, 'reason' => 'Memakai alasan.', 'feedback' => 'Perjelas contoh.']],
    ], JSON_THROW_ON_ERROR)]]]])]);

    (new SuggestEssayScores($attempt->id, $class->teacher_id))->handle(app(AiLearningEngine::class));
    Http::assertSent(function (Request $request) use ($student): bool {
        $context = $request['messages'][1]['content'];

        return str_contains($context, 'Kejelasan alasan') && ! str_contains($context, $student->name) && ! str_contains($context, $student->email);
    });
    $fresh = $attempt->fresh();
    expect($fresh->ai_status)->toBe($status)->and($fresh->score)->toBeNull()
        ->and($fresh->released_at)->toBeNull()->and($fresh->status)->toBe('submitted');
    expect($fresh->ai_suggestions[0]['score'] ?? null)->toBe($status === 'ready' ? $proposed : null);
})->with([[3, 'ready'], [5, 'failed']]);
