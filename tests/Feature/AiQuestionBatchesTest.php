<?php

use App\Filament\Resources\AiQuestionBatches\Pages\ManageAiQuestionBatches;
use App\Jobs\GenerateAiQuestions;
use App\Models\AiQuestionBatch;
use App\Models\AiSetting;
use App\Models\LearningClass;
use App\Models\Subject;
use App\Models\User;
use App\Services\AiLearningEngine;
use App\Services\AiQuestionBatches;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('queues a teacher request from Filament and does not save invalid model output', function () {
    Queue::fake();
    $class = LearningClass::factory()->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $this->actingAs($class->teacher);
    Livewire::test(ManageAiQuestionBatches::class)->callAction('create', data: [
        'subject_id' => $subject->id, 'topic' => 'Pecahan', 'type' => 'multiple_choice',
        'difficulty' => 'easy', 'language' => 'id', 'bloom' => 'C2', 'quantity' => 1,
    ])->assertHasNoActionErrors();
    $batch = AiQuestionBatch::query()->sole();
    Queue::assertPushed(GenerateAiQuestions::class, fn (GenerateAiQuestions $job): bool => $job->batchId === $batch->id);
    AiSetting::query()->create(['id' => 1, 'model' => 'test', 'api_key' => 'fake', 'is_active' => true]);
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => '{"questions":[]}']]]])]);
    (new GenerateAiQuestions($batch->id))->handle(app(AiLearningEngine::class));
    expect($batch->fresh()->status)->toBe('failed')->and($batch->fresh()->questions)->toBeNull();
    $this->assertDatabaseCount('questions', 0);
});

it('validates model questions and saves only the teacher’s edited selection once', function () {
    $class = LearningClass::factory()->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $batch = AiQuestionBatch::query()->create(['teacher_id' => $class->teacher_id, 'subject_id' => $subject->id,
        'topic' => 'Pecahan', 'language' => 'id', 'type' => 'multiple_choice', 'difficulty' => 'easy', 'bloom' => 'C2', 'quantity' => 1]);
    AiSetting::query()->create(['id' => 1, 'model' => 'test', 'api_key' => 'fake', 'is_active' => true]);
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode([
        'questions' => [['prompt' => 'Pecahan mana yang senilai?', 'weight' => 2, 'options' => ['1/2', '1/3'], 'answer_key' => '1/2', 'explanation' => 'Senilai.']],
    ], JSON_THROW_ON_ERROR)]]]])]);

    dispatch_sync(new GenerateAiQuestions($batch->id));
    $batch->refresh();
    expect($batch->status)->toBe('ready');
    $this->assertDatabaseCount('questions', 0);
    $selected = [[...$batch->questions[0], 'prompt' => 'Versi guru']];
    $service = app(AiQuestionBatches::class);
    $other = User::factory()->create(['role' => 'teacher']);
    expect(fn () => $service->save($other, $batch, $selected))->toThrow(AuthorizationException::class);
    expect($service->save($class->teacher, $batch, $selected))->toBe(1);
    expect($service->save($class->teacher, $batch, $selected))->toBe(0);
    $this->assertDatabaseHas('questions', ['prompt' => 'Versi guru', 'answer_key' => '1/2', 'subject_id' => $subject->id]);
    $this->assertDatabaseCount('questions', 1);
});
